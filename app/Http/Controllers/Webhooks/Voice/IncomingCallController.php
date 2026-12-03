<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks\Voice;

use App\Actions\Phone\ResolvePhoneCaller;
use App\Actions\Phone\StartPhoneRecording;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Twilio\TwiML\VoiceResponse;

/**
 * Quelqu'un appelle la ligne.
 *
 * On reconnaît la narratrice à son numéro, une voix de synthèse — annoncée
 * comme telle — lui lit sa question deux fois, puis l'appel l'écoute **sans
 * jamais l'interrompre** : `timeout="0"` désactive l'arrêt sur silence, parce
 * qu'une personne de 90 ans fait des pauses qu'un répondeur prendrait pour une
 * fin. C'est elle qui raccroche. Aucune touche à retenir ; `#` termine, pour
 * qui en a le réflexe.
 *
 * Le fichier n'est pas « enregistré » à la fin de l'appel : il l'est quand le
 * stockage l'a confirmé, par `ImportPhoneRecording`.
 */
final class IncomingCallController
{
    public function __construct(
        private readonly ResolvePhoneCaller $callers,
        private readonly StartPhoneRecording $start,
    ) {}

    public function __invoke(Request $request): Response
    {
        $twiml = new VoiceResponse;
        $voice = PhoneVoice::attributes();
        $callSid = (string) $request->post('CallSid', '');
        $caller = $this->callers->handle((string) $request->post('From', ''));

        if ($caller === null) {
            // Ni le numéro ni rien qui le révèle dans le journal.
            Log::info('phone.unknown_caller', ['call_sid' => $callSid]);

            $twiml->say(__('phone.unknown_caller', ['brand' => Brand::shortName()]), $voice);
            $twiml->hangup();

            return PhoneVoice::respond($twiml);
        }

        $project = $caller->narrator->project;
        $name = $caller->narrator->first_name;

        if ($caller->story === null) {
            Log::info('phone.nothing_pending', ['project_id' => $project->id, 'call_sid' => $callSid]);

            $twiml->say(__(PhoneVoice::key('nothing_pending', $project), ['name' => $name]), $voice);
            $twiml->hangup();

            return PhoneVoice::respond($twiml);
        }

        $question = (string) $caller->story->spokenQuestionText();
        $recording = $this->start->handle($caller->story, $callSid);

        $twiml->say(__(PhoneVoice::key('greeting', $project), ['name' => $name, 'brand' => Brand::shortName()]), $voice);
        $twiml->pause(['length' => 1]);
        $twiml->say(__(PhoneVoice::key('disclosure', $project)), $voice);
        $twiml->pause(['length' => 1]);
        $twiml->say(__(PhoneVoice::key('question', $project), ['question' => $question]), $voice);
        $twiml->pause(['length' => 2]);
        $twiml->say(__('phone.repeat', ['question' => $question]), $voice);
        $twiml->pause(['length' => 1]);
        $twiml->say(__(PhoneVoice::key('instructions', $project)), $voice);

        $twiml->record([
            'action' => route('webhooks.twilio.voice.ended', $recording->id),
            'method' => 'POST',
            'timeout' => '0',
            'finishOnKey' => '#',
            'maxLength' => (string) (int) config('product.phone.max_seconds'),
            'playBeep' => 'true',
            'trim' => 'do-not-trim',
            'recordingStatusCallback' => route('webhooks.twilio.voice.recording', $recording->id),
            'recordingStatusCallbackMethod' => 'POST',
            'recordingStatusCallbackEvent' => 'completed absent',
        ]);

        Log::info('phone.recording_started', [
            'recording_id' => $recording->id,
            'story_id' => $caller->story->id,
            'call_sid' => $callSid,
        ]);

        return PhoneVoice::respond($twiml);
    }
}
