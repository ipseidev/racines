<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks\Voice;

use App\Enums\AddressForm;
use App\Models\Project;
use Illuminate\Http\Response;
use Twilio\TwiML\VoiceResponse;

/**
 * Ce que les webhooks de la ligne ont en commun : la voix, le tutoiement, la
 * réponse XML.
 */
final class PhoneVoice
{
    /**
     * La voix de synthèse, toujours la même : une voix de catalogue, jamais
     * une voix clonée (doc 04 §1).
     *
     * @return array{voice: string, language: string}
     */
    public static function attributes(): array
    {
        return [
            'voice' => (string) config('services.twilio.voice', 'Polly.Lea-Neural'),
            'language' => 'fr-FR',
        ];
    }

    /** La clé de traduction au tutoiement quand la famille l'a choisi. */
    public static function key(string $key, Project $project): string
    {
        return $project->address_form === AddressForm::Tu ? "phone.{$key}_tu" : "phone.{$key}";
    }

    public static function respond(VoiceResponse $twiml): Response
    {
        return response((string) $twiml->asXML(), 200, ['Content-Type' => 'text/xml; charset=UTF-8']);
    }
}
