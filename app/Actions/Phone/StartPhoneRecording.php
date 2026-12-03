<?php

declare(strict_types=1);

namespace App\Actions\Phone;

use App\Enums\RecordingKind;
use App\Enums\RecordingSource;
use App\Models\Recording;
use App\Models\Story;
use Illuminate\Support\Facades\DB;

/**
 * Ouvre l'enregistrement d'un appel.
 *
 * Un appel, un enregistrement, un fichier : le silence n'arrête pas la prise
 * et la narratrice raccroche quand elle a fini. Le fichier arrive plus tard,
 * par le rappel de statut de Twilio ; jusque-là l'enregistrement est ouvert et
 * l'histoire reste PROPOSÉE.
 *
 * Comme au navigateur, une prise précédente cesse d'être courante sans être
 * effacée (`InitiateRecording`).
 */
final class StartPhoneRecording
{
    public function handle(Story $story, string $callSid): Recording
    {
        return DB::transaction(function () use ($story, $callSid): Recording {
            $story->recordings()->current()->update(['is_current' => false]);

            $recording = new Recording([
                'source' => RecordingSource::Phone,
                'kind' => RecordingKind::Audio,
                // Le WAV de Twilio : 8 kHz, 16 bits, mono. On le garde tel
                // quel comme source ; le MP3 d'écoute en dérive.
                'original_mime' => 'audio/wav',
                'segments' => [],
                'device_info' => ['channel' => 'phone', 'call_sid' => $callSid],
            ]);

            $recording->story()->associate($story);
            $recording->save();

            return $recording;
        });
    }
}
