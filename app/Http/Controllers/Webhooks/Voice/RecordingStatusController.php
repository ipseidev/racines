<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks\Voice;

use App\Enums\UploadStatus;
use App\Jobs\ImportPhoneRecording;
use App\Models\Recording;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Twilio annonce le sort du fichier d'un appel.
 *
 * `completed` : le fichier existe chez Twilio, on confie l'import à la file —
 * jamais dans la requête, qui doit répondre vite pour que Twilio ne la
 * rejoue pas. `absent` : rien n'a été capté ; l'histoire reste PROPOSÉE.
 */
final class RecordingStatusController
{
    public function __invoke(Request $request, string $recording): Response
    {
        $model = Recording::query()->find($recording);

        // Inconnu : on ne le dit pas, et on ne fait pas réessayer Twilio.
        if (! $model instanceof Recording) {
            Log::info('phone.unknown_recording');

            return response()->noContent();
        }

        $status = (string) $request->post('RecordingStatus', '');
        $sid = (string) $request->post('RecordingSid', '');

        if ($status === 'completed' && $sid !== '') {
            ImportPhoneRecording::dispatch($model->id, $sid, (int) $request->post('RecordingDuration', 0));

            return response()->noContent();
        }

        if (! $model->isConfirmed()) {
            $model->upload_status = UploadStatus::Failed;
            $model->save();
        }

        Log::info('phone.recording_absent', ['recording_id' => $model->id, 'status' => $status]);

        return response()->noContent();
    }
}
