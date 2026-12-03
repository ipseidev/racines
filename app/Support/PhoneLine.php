<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\PhoneOption;
use App\Models\Project;

/**
 * Le numéro qu'on appelle pour raconter.
 *
 * Un seul numéro pour toute la marque, et le même que celui des SMS : la
 * narratrice n'a qu'une ligne à reconnaître. La ligne ne répond qu'aux
 * familles qui ont l'option téléphone, demandée ou active — c'est elle qui est
 * vendue, et une annulation ferme la ligne.
 */
final class PhoneLine
{
    /** Le numéro en E.164, ou `null` si aucun n'est configuré. */
    public static function number(): ?string
    {
        $number = config('services.twilio.voice_number');

        return is_string($number) && $number !== '' ? $number : null;
    }

    /**
     * Le numéro tel qu'on l'écrit en France : « 09 39 20 60 16 ».
     *
     * Une personne de 90 ans recopie un numéro par paires, pas un « +33 ».
     */
    public static function display(): ?string
    {
        $number = self::number();

        if ($number === null) {
            return null;
        }

        if (preg_match('/^\+33(\d{9})$/', $number, $matches) !== 1) {
            return $number;
        }

        return implode(' ', str_split('0'.$matches[1], 2));
    }

    /** Cette famille peut-elle raconter par téléphone ? */
    public static function serves(Project|string $project): bool
    {
        if (self::number() === null) {
            return false;
        }

        return PhoneOption::query()
            ->where('project_id', $project instanceof Project ? $project->getKey() : $project)
            ->countingTowardsCap()
            ->exists();
    }
}
