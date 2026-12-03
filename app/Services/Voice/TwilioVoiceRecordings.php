<?php

declare(strict_types=1);

namespace App\Services\Voice;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Les enregistrements d'appel chez Twilio, par son API REST.
 *
 * Par HTTP et non par le SDK : le téléchargement va directement sur le disque
 * (`sink`), sans charger trente minutes d'audio en mémoire, et les tests
 * peuvent simuler chaque réponse de Twilio.
 *
 * L'adresse est **reconstruite** à partir de l'identifiant, jamais reprise du
 * webhook : une URL venue de l'extérieur, même signée, ne doit pas décider où
 * le serveur va chercher un fichier avec nos identifiants Twilio.
 */
final readonly class TwilioVoiceRecordings implements VoiceRecordings
{
    private const API = 'https://api.twilio.com/2010-04-01';

    public function __construct(
        private string $accountSid,
        private string $authToken,
    ) {}

    public function download(string $recordingSid, string $path): void
    {
        Http::withBasicAuth($this->accountSid, $this->authToken)
            ->timeout(120)
            ->sink($path)
            ->get($this->url($recordingSid, 'wav'))
            ->throw();
    }

    public function delete(string $recordingSid): void
    {
        Http::withBasicAuth($this->accountSid, $this->authToken)
            ->timeout(30)
            ->delete($this->url($recordingSid, 'json'))
            ->throw();
    }

    private function url(string $recordingSid, string $extension): string
    {
        if (preg_match('/^RE[0-9a-f]{32}$/', $recordingSid) !== 1) {
            throw new InvalidArgumentException('Identifiant d’enregistrement Twilio invalide.');
        }

        return self::API."/Accounts/{$this->accountSid}/Recordings/{$recordingSid}.{$extension}";
    }
}
