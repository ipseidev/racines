<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\CompleteRecording;
use App\Enums\UploadStatus;
use App\Models\Recording;
use App\Services\Storage\MediaStorage;
use App\Services\Voice\VoiceRecordings;
use App\Support\ObjectKeys;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Fait passer le fichier d'un appel de chez Twilio à chez nous.
 *
 * L'ordre est tout le travail, et il reprend l'invariant du bloc 04 :
 * télécharger, déposer, vérifier par `HeadObject`, confirmer — et seulement
 * alors effacer la copie Twilio. Tant que la nôtre n'est pas vérifiée, celle
 * de Twilio est la seule ; une erreur à n'importe quelle étape laisse le job
 * se relancer avec la copie Twilio intacte.
 *
 * Unique par enregistrement : Twilio rejoue ses rappels, et deux imports en
 * parallèle confirmeraient deux fois la même histoire.
 */
final class ImportPhoneRecording implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public int $uniqueFor = 3600;

    public function __construct(
        public readonly string $recordingId,
        public readonly string $recordingSid,
        public readonly int $durationSeconds,
    ) {
        $this->onQueue('media');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 600, 1800, 3600];
    }

    public function uniqueId(): string
    {
        return $this->recordingId;
    }

    public function handle(VoiceRecordings $voice, MediaStorage $storage, CompleteRecording $complete): void
    {
        $recording = Recording::query()->find($this->recordingId);

        if (! $recording instanceof Recording || $recording->isConfirmed()) {
            return;
        }

        /*
         * Quelques secondes ne sont pas une réponse : un « allô ? », ou un
         * raccroché juste après le bip. En faire une histoire ENREGISTRÉE
         * retirerait la question à la narratrice sans qu'elle y ait répondu ;
         * elle reste PROPOSÉE, et l'appel suivant la lui relira.
         */
        if ($this->durationSeconds < (int) config('product.phone.min_answer_seconds')) {
            $recording->upload_status = UploadStatus::Failed;
            $recording->save();
            $voice->delete($this->recordingSid);

            Log::info('phone.answer_too_short', [
                'recording_id' => $recording->id,
                'duration_seconds' => $this->durationSeconds,
            ]);

            return;
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'phone-');

        try {
            $voice->download($this->recordingSid, $path);
            self::assertWav($path);

            $key = ObjectKeys::recordingSegment($recording, 1, 'wav');
            $storage->putFile($key, $path, 'audio/wav');

            // La seule preuve qui compte : le stockage dit détenir l'objet,
            // et de la bonne taille. Une exception ici relance le job.
            $object = $storage->head($key);
            $bytes = (int) filesize($path);

            if ($object->bytes !== $bytes) {
                throw new RuntimeException("Stored size [{$object->bytes}] differs from the downloaded file [{$bytes}].");
            }

            $recording->checksum_sha256 = (string) hash_file('sha256', $path);
            $recording->device_info = [
                ...($recording->device_info ?? []),
                'provider_recording_sid' => $this->recordingSid,
                'provider_duration_seconds' => $this->durationSeconds,
            ];
            $recording->save();

            $confirmed = $complete->confirm($recording, [[
                'number' => 1,
                'key' => $key,
                'bytes' => $object->bytes,
                'etag' => $object->etag,
                'provider_sid' => $this->recordingSid,
            ]]);
        } finally {
            @unlink($path);
        }

        // Refusé pour une raison qui ne changera pas (trop long) : on garde
        // la copie Twilio pour que le support décide, et on ne relance pas.
        if (! $confirmed) {
            return;
        }

        try {
            $voice->delete($this->recordingSid);
        } catch (Throwable $exception) {
            // Notre copie est vérifiée : une copie de trop chez Twilio n'est
            // pas une perte, seulement un séjour à écourter à la main.
            Log::warning('phone.provider_copy_kept', [
                'recording_id' => $recording->id,
                'reason' => $exception->getMessage(),
            ]);
        }
    }

    public function failed(Throwable $exception): void
    {
        // La copie Twilio est intacte : rien n'est perdu, mais rien n'avance
        // non plus, et la narratrice croit avoir répondu.
        Log::error('phone.import_failed', [
            'recording_id' => $this->recordingId,
            'reason' => $exception->getMessage(),
        ]);
    }

    private static function assertWav(string $path): void
    {
        $handle = fopen($path, 'rb');
        $header = $handle === false ? '' : (string) fread($handle, 12);

        if ($handle !== false) {
            fclose($handle);
        }

        if (strlen($header) < 12 || ! str_starts_with($header, 'RIFF') || substr($header, 8, 4) !== 'WAVE') {
            throw new RuntimeException('The provider did not return a WAV file.');
        }
    }
}
