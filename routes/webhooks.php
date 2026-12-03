<?php

declare(strict_types=1);

use App\Http\Controllers\Webhooks\AsrWebhookController;
use App\Http\Controllers\Webhooks\ResendWebhookController;
use App\Http\Controllers\Webhooks\TwilioStatusController;
use App\Http\Controllers\Webhooks\Voice\IncomingCallController;
use App\Http\Controllers\Webhooks\Voice\RecordEndedController;
use App\Http\Controllers\Webhooks\Voice\RecordingStatusController;
use App\Http\Middleware\VerifyResendSignature;
use App\Http\Middleware\VerifyTwilioSignature;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Webhooks entrants
|--------------------------------------------------------------------------
|
| Hors du groupe « web » : pas de session, pas de CSRF. Chaque route vérifie la
| signature du fournisseur avant de lire le corps de la requête, et un test
| couvre systématiquement le cas de la signature invalide.
|
|   /webhooks/twilio/status   livraison des SMS        (bloc 05)
|   /webhooks/twilio/voice    la ligne qu'on appelle pour raconter
|   /webhooks/resend          livraison des emails     (bloc 05)
|   /webhooks/asr/{provider}  transcription terminée   (bloc 06)
|   /stripe/webhook           paiements, via Cashier   (bloc 10)
|
*/

Route::post('/webhooks/twilio/status', TwilioStatusController::class)
    ->middleware(VerifyTwilioSignature::class)
    ->name('webhooks.twilio.status');

/*
 * La ligne téléphonique : l'appel entrant, la fin de l'enregistrement, et le
 * sort du fichier. Les deux derniers portent l'identifiant de notre
 * enregistrement dans l'URL, que Twilio signe avec le reste.
 */
Route::middleware(VerifyTwilioSignature::class)->group(function (): void {
    Route::post('/webhooks/twilio/voice', IncomingCallController::class)
        ->name('webhooks.twilio.voice');

    Route::post('/webhooks/twilio/voice/{recording}/fin', RecordEndedController::class)
        ->whereUuid('recording')
        ->name('webhooks.twilio.voice.ended');

    Route::post('/webhooks/twilio/voice/{recording}/fichier', RecordingStatusController::class)
        ->whereUuid('recording')
        ->name('webhooks.twilio.voice.recording');
});

Route::post('/webhooks/resend', ResendWebhookController::class)
    ->middleware(VerifyResendSignature::class)
    ->name('webhooks.resend');

// Rappel de transcription. La signature vit dans l'URL et couvre
// l'identifiant d'enregistrement : sans elle, on pourrait injecter une fausse
// transcription dans l'histoire de quelqu'un.
Route::post('/webhooks/asr/{provider}/{recording}', AsrWebhookController::class)
    ->whereIn('provider', ['gladia', 'deepgram', 'fake'])
    ->name('webhooks.asr');
