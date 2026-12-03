<?php

declare(strict_types=1);

use App\Services\Voice\TwilioVoiceRecordings;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * L'accès aux fichiers d'appel chez Twilio.
 *
 * L'adresse est reconstruite depuis l'identifiant, jamais reprise du webhook :
 * un identifiant qui n'a pas la forme d'un enregistrement Twilio n'envoie
 * aucune requête avec nos identifiants.
 */
const VOICE_REC_ACCOUNT = 'AC00000000000000000000000000000000';
const VOICE_REC_SID = 'RE0123456789abcdef0123456789abcdef';

it('télécharge le WAV avec nos identifiants, directement sur le disque', function (): void {
    Http::fake(['api.twilio.com/*' => Http::response('RIFF....WAVE')]);
    $path = (string) tempnam(sys_get_temp_dir(), 'test-');

    (new TwilioVoiceRecordings(VOICE_REC_ACCOUNT, 'jeton'))->download(VOICE_REC_SID, $path);

    expect(file_get_contents($path))->toBe('RIFF....WAVE');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/'.VOICE_REC_ACCOUNT.'/Recordings/'.VOICE_REC_SID.'.wav'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode(VOICE_REC_ACCOUNT.':jeton')));
    unlink($path);
});

it('échoue bruyamment quand Twilio ne rend pas le fichier', function (): void {
    Http::fake(['api.twilio.com/*' => Http::response('', 404)]);

    expect(fn () => (new TwilioVoiceRecordings(VOICE_REC_ACCOUNT, 'jeton'))
        ->download(VOICE_REC_SID, (string) tempnam(sys_get_temp_dir(), 'test-')))
        ->toThrow(RequestException::class);
});

it('efface l’enregistrement chez Twilio', function (): void {
    Http::fake(['api.twilio.com/*' => Http::response('', 204)]);

    (new TwilioVoiceRecordings(VOICE_REC_ACCOUNT, 'jeton'))->delete(VOICE_REC_SID);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE'
        && str_ends_with($request->url(), '/Recordings/'.VOICE_REC_SID.'.json'));
});

it('refuse un identifiant qui n’est pas celui d’un enregistrement', function (): void {
    Http::fake();

    expect(fn () => (new TwilioVoiceRecordings(VOICE_REC_ACCOUNT, 'jeton'))->delete('../../Calls/CA1'))
        ->toThrow(InvalidArgumentException::class);

    Http::assertNothingSent();
});
