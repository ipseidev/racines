<?php

declare(strict_types=1);

use App\Actions\CompleteRecording;
use App\Enums\AnswerType;
use App\Enums\RecordingSource;
use App\Enums\TokenType;
use App\Enums\UploadStatus;
use App\Exceptions\Domain\ObjectNotStored;
use App\Jobs\ImportPhoneRecording;
use App\Jobs\ReplicateRecording;
use App\Jobs\TranscodeRecording;
use App\Models\Narrator;
use App\Models\PhoneOption;
use App\Models\Project;
use App\Models\Recording;
use App\Models\Story;
use App\Services\Storage\MediaStorage;
use App\Services\Tokens\TokenService;
use App\Services\Voice\VoiceRecordings;
use App\States\Story\Proposed;
use App\States\Story\Recorded;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Twilio\Security\RequestValidator;

/**
 * Du fichier chez Twilio à l'histoire ENREGISTRÉE.
 *
 * L'invariant du bloc 04 vaut au téléphone comme au navigateur : rien n'est
 * « enregistré » avant qu'un `HeadObject` confirme que le stockage détient le
 * fichier. Et la copie Twilio, qui est la seule tant que la nôtre n'est pas
 * vérifiée, n'est effacée qu'après.
 */
const IMPORT_TEST_TOKEN = 'jeton-de-test-import';
const IMPORT_TEST_SID = 'RE0123456789abcdef0123456789abcdef';

beforeEach(function (): void {
    config()->set('services.twilio.token', IMPORT_TEST_TOKEN);
});

/** Un WAV minimal mais valable : l'en-tête RIFF/WAVE et une seconde de silence. */
function tinyWav(int $seconds = 1): string
{
    $data = str_repeat("\0\0", 8000 * $seconds);

    return 'RIFF'.pack('V', 36 + strlen($data)).'WAVE'
        .'fmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
        .'data'.pack('V', strlen($data)).$data;
}

function phoneRecording(): Recording
{
    $project = Project::factory()->create();
    PhoneOption::factory()->create(['project_id' => $project->id]);
    Narrator::factory()->primary()->create(['project_id' => $project->id]);

    $story = Story::factory()->forProject($project)->proposed()->create();
    app(TokenService::class)->issue(TokenType::Record, $story);

    $recording = new Recording([
        'source' => RecordingSource::Phone,
        'original_mime' => 'audio/wav',
        'segments' => [],
        'device_info' => ['call_sid' => 'CA00000000000000000000000000000001'],
    ]);
    $recording->story()->associate($story);
    $recording->save();

    return $recording;
}

function recordingStatus(Recording $recording, array $payload): TestResponse
{
    $url = route('webhooks.twilio.voice.recording', $recording);
    $payload = [
        'AccountSid' => 'AC00000000000000000000000000000000',
        'CallSid' => 'CA00000000000000000000000000000001',
        'RecordingSid' => IMPORT_TEST_SID,
        'RecordingSource' => 'RecordVerb',
        ...$payload,
    ];
    $signature = (new RequestValidator(IMPORT_TEST_TOKEN))->computeSignature($url, $payload);

    return test()->post($url, $payload, ['X-Twilio-Signature' => $signature]);
}

it('confie l’import à la file quand Twilio annonce un fichier complet', function (): void {
    Queue::fake();
    $recording = phoneRecording();

    recordingStatus($recording, ['RecordingStatus' => 'completed', 'RecordingDuration' => '312'])->assertNoContent();

    Queue::assertPushed(
        ImportPhoneRecording::class,
        fn (ImportPhoneRecording $job): bool => $job->recordingId === $recording->id
            && $job->recordingSid === IMPORT_TEST_SID
            && $job->durationSeconds === 312,
    );
});

it('refuse un statut que Twilio n’a pas signé', function (): void {
    $recording = phoneRecording();

    $this->post(route('webhooks.twilio.voice.recording', $recording), [
        'RecordingSid' => IMPORT_TEST_SID,
        'RecordingStatus' => 'completed',
    ])->assertForbidden();
});

it('prend acte d’un enregistrement absent sans toucher à l’histoire', function (): void {
    Queue::fake();
    $recording = phoneRecording();

    recordingStatus($recording, ['RecordingStatus' => 'absent'])->assertNoContent();

    expect($recording->refresh()->upload_status)->toBe(UploadStatus::Failed)
        ->and($recording->story->state)->toBeInstanceOf(Proposed::class);
    Queue::assertNothingPushed();
});

it('dépose le fichier, le vérifie, puis passe l’histoire à ENREGISTRÉE', function (): void {
    Queue::fake();
    $storage = fakeMediaStorage();
    $twilio = fakeVoiceRecordings();
    $twilio->add(IMPORT_TEST_SID, tinyWav(4));
    $recording = phoneRecording();

    (new ImportPhoneRecording($recording->id, IMPORT_TEST_SID, 4))->handle(
        app(VoiceRecordings::class),
        app(MediaStorage::class),
        app(CompleteRecording::class),
    );

    $recording->refresh();
    $key = (string) $recording->original_path;

    expect($recording->isConfirmed())->toBeTrue()
        ->and($recording->upload_status)->toBe(UploadStatus::Completed)
        ->and($storage->exists($key))->toBeTrue()
        ->and($key)->toEndWith('.wav')
        ->and($recording->original_bytes)->toBe(strlen(tinyWav(4)))
        ->and($recording->checksum_sha256)->toBe(hash('sha256', tinyWav(4)))
        ->and($recording->story->state)->toBeInstanceOf(Recorded::class)
        ->and($recording->story->answer_type)->toBe(AnswerType::Audio)
        // Effacée chez Twilio, mais seulement maintenant.
        ->and($twilio->deleted())->toBe([IMPORT_TEST_SID]);

    // La suite est celle du navigateur : réplique, puis transcodage.
    Queue::assertPushedWithChain(ReplicateRecording::class, [TranscodeRecording::class]);
});

it('garde la copie Twilio tant que le stockage n’a pas confirmé', function (): void {
    $storage = fakeMediaStorage();
    $storage->loseWrites();
    $twilio = fakeVoiceRecordings();
    $twilio->add(IMPORT_TEST_SID, tinyWav(4));
    $recording = phoneRecording();

    expect(fn () => (new ImportPhoneRecording($recording->id, IMPORT_TEST_SID, 4))->handle(
        app(VoiceRecordings::class),
        app(MediaStorage::class),
        app(CompleteRecording::class),
    ))->toThrow(ObjectNotStored::class);

    expect($twilio->holds(IMPORT_TEST_SID))->toBeTrue()
        ->and($twilio->deleted())->toBe([])
        ->and($recording->refresh()->isConfirmed())->toBeFalse()
        ->and($recording->story->state)->toBeInstanceOf(Proposed::class);
});

it('refuse un fichier qui n’est pas un WAV, et le garde chez Twilio', function (): void {
    fakeMediaStorage();
    $twilio = fakeVoiceRecordings();
    $twilio->add(IMPORT_TEST_SID, '<html>erreur</html>');
    $recording = phoneRecording();

    expect(fn () => (new ImportPhoneRecording($recording->id, IMPORT_TEST_SID, 4))->handle(
        app(VoiceRecordings::class),
        app(MediaStorage::class),
        app(CompleteRecording::class),
    ))->toThrow(RuntimeException::class);

    expect($twilio->deleted())->toBe([])
        ->and($recording->refresh()->isConfirmed())->toBeFalse();
});

it('ne fait pas une histoire d’un appel où l’on n’a rien dit', function (): void {
    // Quelques secondes : un raccroché juste après le bip, ou un « allô ? ».
    // En faire une histoire ENREGISTRÉE retirerait la question à la
    // narratrice sans qu'elle y ait répondu.
    $storage = fakeMediaStorage();
    $twilio = fakeVoiceRecordings();
    $twilio->add(IMPORT_TEST_SID, tinyWav(1));
    $recording = phoneRecording();

    (new ImportPhoneRecording($recording->id, IMPORT_TEST_SID, 1))->handle(
        app(VoiceRecordings::class),
        app(MediaStorage::class),
        app(CompleteRecording::class),
    );

    expect($recording->refresh()->isConfirmed())->toBeFalse()
        ->and($recording->upload_status)->toBe(UploadStatus::Failed)
        ->and($recording->story->state)->toBeInstanceOf(Proposed::class)
        ->and($twilio->deleted())->toBe([IMPORT_TEST_SID]);
});

it('ne réimporte pas un enregistrement déjà confirmé', function (): void {
    // Twilio rejoue ses rappels : le second ne doit ni retélécharger, ni
    // reposer l'objet, ni tenter une transition impossible.
    Queue::fake();
    fakeMediaStorage();
    $twilio = fakeVoiceRecordings();
    $twilio->add(IMPORT_TEST_SID, tinyWav(4));
    $recording = phoneRecording();

    $job = new ImportPhoneRecording($recording->id, IMPORT_TEST_SID, 4);
    $run = fn () => $job->handle(
        app(VoiceRecordings::class),
        app(MediaStorage::class),
        app(CompleteRecording::class),
    );

    $run();
    $run();

    expect($twilio->downloaded())->toBe([IMPORT_TEST_SID]);
});
