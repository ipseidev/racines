<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\PhoneLine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Branche le numéro de la ligne sur nos webhooks d'appel.
 *
 * À blanc par défaut : la commande lit la configuration actuelle du numéro
 * chez Twilio et dit ce qu'elle changerait. Avec `--apply`, elle écrit
 * l'adresse d'appel entrant. Seule la partie « voix » du numéro est touchée :
 * les SMS qui en partent ne dépendent pas de cette configuration.
 */
final class ConfigurePhoneLine extends Command
{
    /** @var string */
    protected $signature = 'phone:configure-line
        {--apply : Écrire chez Twilio (sans cette option, rien n’est écrit)}';

    /** @var string */
    protected $description = 'Branche le numéro de la ligne téléphonique sur les webhooks d’appel';

    private const API = 'https://api.twilio.com/2010-04-01';

    public function handle(): int
    {
        $number = PhoneLine::number();
        $sid = (string) config('services.twilio.sid');
        $token = (string) config('services.twilio.token');

        if ($number === null || $sid === '' || $token === '') {
            $this->components->error('Numéro ou identifiants Twilio absents (TWILIO_VOICE_NUMBER / TWILIO_FROM, TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN).');

            return self::FAILURE;
        }

        $found = Http::withBasicAuth($sid, $token)
            ->get(self::API."/Accounts/{$sid}/IncomingPhoneNumbers.json", ['PhoneNumber' => $number])
            ->throw()
            ->json('incoming_phone_numbers.0');

        if (! is_array($found) || ! is_string($found['sid'] ?? null)) {
            $this->components->error("Le numéro {$number} n’appartient pas à ce compte Twilio.");

            return self::FAILURE;
        }

        $target = route('webhooks.twilio.voice');

        $this->components->twoColumnDetail('Numéro', $number);
        $this->components->twoColumnDetail('Adresse d’appel actuelle', (string) ($found['voice_url'] ?? '') ?: '—');
        $this->components->twoColumnDetail('Adresse d’appel visée', $target);

        if (($found['voice_url'] ?? null) === $target && ($found['voice_method'] ?? null) === 'POST') {
            $this->components->info('Déjà branché : rien à faire.');

            return self::SUCCESS;
        }

        if (! (bool) $this->option('apply')) {
            $this->components->info('À blanc : rien n’est écrit. Relancer avec --apply pour appliquer.');

            return self::SUCCESS;
        }

        Http::withBasicAuth($sid, $token)
            ->asForm()
            ->post(self::API."/Accounts/{$sid}/IncomingPhoneNumbers/{$found['sid']}.json", [
                'VoiceUrl' => $target,
                'VoiceMethod' => 'POST',
            ])
            ->throw();

        $this->components->info('Branché : les appels vers ce numéro arrivent maintenant sur la ligne.');

        return self::SUCCESS;
    }
}
