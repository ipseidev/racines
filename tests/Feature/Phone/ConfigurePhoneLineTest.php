<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Brancher le numéro sur la ligne : à blanc d'abord, puis pour de vrai.
 */
beforeEach(function (): void {
    config()->set('services.twilio.sid', 'AC00000000000000000000000000000000');
    config()->set('services.twilio.token', 'jeton');
    config()->set('services.twilio.voice_number', '+33939206016');
});

function fakeTwilioNumber(?string $voiceUrl = null): void
{
    Http::fake([
        'api.twilio.com/*/IncomingPhoneNumbers.json*' => Http::response(['incoming_phone_numbers' => [[
            'sid' => 'PN00000000000000000000000000000000',
            'phone_number' => '+33939206016',
            'voice_url' => $voiceUrl,
            'voice_method' => 'POST',
        ]]]),
        'api.twilio.com/*/IncomingPhoneNumbers/*' => Http::response(['sid' => 'PN00000000000000000000000000000000']),
    ]);
}

it('ne touche à rien sans --apply', function (): void {
    fakeTwilioNumber();

    $this->artisan('phone:configure-line')
        ->expectsOutputToContain('À blanc')
        ->assertSuccessful();

    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
});

it('écrit l’adresse d’appel avec --apply, et rien d’autre', function (): void {
    fakeTwilioNumber();

    $this->artisan('phone:configure-line --apply')->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_ends_with($request->url(), '/IncomingPhoneNumbers/PN00000000000000000000000000000000.json')
        && $request->data() === ['VoiceUrl' => route('webhooks.twilio.voice'), 'VoiceMethod' => 'POST']);
});

it('ne réécrit pas un numéro déjà branché', function (): void {
    fakeTwilioNumber(route('webhooks.twilio.voice'));

    $this->artisan('phone:configure-line --apply')
        ->expectsOutputToContain('Déjà branché')
        ->assertSuccessful();

    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
});
