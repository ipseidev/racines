<?php

declare(strict_types=1);

namespace App\Support;

/**
 * L'écriture inclusive à voix haute.
 *
 * Le point médian s'écrit, il ne se dit pas : une voix de synthèse lit « né·e »
 * comme « né point milieu e ». À l'oral, on dit ce qu'on dirait de vive voix —
 * un seul mot quand le masculin et le féminin sonnent pareil (« née »), les deux
 * quand on les entend différemment (« heureux ou heureuse »).
 *
 * Savoir si deux mots sonnent pareil demanderait leur prononciation ; deux
 * règles couvrent le corpus et l'essentiel des adjectifs qu'on y accorde. Une
 * erreur ne coûte qu'un « ou » de trop ou de moins, jamais un « point milieu ».
 */
final class SpokenFrench
{
    private const VOWELS = 'aeiouyàâäéèêëîïôöùûü';

    /**
     * « né », « née » → « née » ; « heureux », « heureuse » → « heureux ou
     * heureuse ». La terminaison commune (un pluriel) se compare à part : « nés »
     * et « nées » sonnent pareil comme « né » et « née ».
     */
    public static function either(string $masculine, string $feminine, string $ending = ''): string
    {
        if ($masculine === $feminine) {
            return $masculine.$ending;
        }

        // Le féminin quand on n'entend pas la différence : il se lit sans
        // hésitation, quand « fier » est aussi un verbe (« se fier »).
        return self::soundsAlike($masculine, $feminine)
            ? $feminine.$ending
            : "{$masculine}{$ending} ou {$feminine}{$ending}";
    }

    /**
     * Le dernier filet, pour un texte que personne n'a balisé : une question
     * écrite par un proche. « né·e » se reconstruit ; une forme qu'aucune règle
     * ne déplie (« fier·ère ») garde son masculin, qui reste un vrai mot.
     */
    public static function withoutMiddleDots(string $text): string
    {
        return (string) preg_replace_callback(
            '/(\p{L}+)·(\p{L}+)(?:·\p{L}+)*/u',
            static fn (array $match): string => $match[2] === 'e'
                ? self::either($match[1], $match[1].'e')
                : $match[1],
            $text,
        );
    }

    private static function soundsAlike(string $masculine, string $feminine): bool
    {
        // Le e muet ne s'entend pas après une voyelle, un l ou un r : né, née ;
        // seul, seule ; dur, dure. Après une consonne muette, il la fait
        // entendre : surpris, surprise ; différent, différente.
        if ($feminine === $masculine.'e') {
            return preg_match('/['.self::VOWELS.'lr]$/u', $masculine) === 1;
        }

        // -er, -ère : fier et fière sonnent pareil, léger et légère non. Le r
        // ne s'entend au masculin que dans les mots d'une syllabe.
        if (str_ends_with($masculine, 'er') && $feminine === mb_substr($masculine, 0, -2).'ère') {
            return preg_match_all('/['.self::VOWELS.']+/u', $masculine) === 1;
        }

        return false;
    }
}
