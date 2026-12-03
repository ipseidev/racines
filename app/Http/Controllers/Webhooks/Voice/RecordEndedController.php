<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks\Voice;

use App\Models\Recording;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Twilio\TwiML\VoiceResponse;

/**
 * L'enregistrement s'arrête alors que la narratrice est encore en ligne :
 * elle a appuyé sur `#`, ou la durée maximale est atteinte.
 *
 * On remercie et on raccroche. On ne dit **pas** que l'histoire est
 * enregistrée : à cet instant, Twilio n'a même pas fini d'écrire le fichier.
 */
final class RecordEndedController
{
    public function __invoke(Request $request, string $recording): Response
    {
        $twiml = new VoiceResponse;

        // Elle a raccroché : Twilio n'exécutera rien de ce qu'on répondrait.
        if ($request->post('Digits') === 'hangup') {
            return PhoneVoice::respond($twiml);
        }

        $model = Recording::query()->find($recording);
        $narrator = $model?->story->narrator;

        if ($narrator !== null) {
            $twiml->say(
                __(PhoneVoice::key('goodbye', $narrator->project), ['name' => $narrator->first_name]),
                PhoneVoice::attributes(),
            );
        }

        $twiml->hangup();

        return PhoneVoice::respond($twiml);
    }
}
