<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AddressForm;
use App\Enums\GrammaticalGender;
use App\Models\Project;
use App\Models\Question;

/**
 * Ce que dit une question du corpus à une narratrice précise.
 *
 * Deux problèmes, deux réponses. Le tutoiement change toute la phrase — « où
 * êtes-vous née » devient « où es-tu née », les possessifs suivent — et une
 * conversion automatique ferait des fautes : on l'écrit donc à la main, dans
 * `text_tu`. Le genre ne touche qu'un mot ou deux : un marqueur suffit.
 *
 * Le marqueur s'écrit `{masculin|féminin}` ou `{masculin|féminin|neutre}` :
 *
 * - `né{|e}` donne « né », « née », ou « né·e » quand le genre est inconnu ;
 * - `{fier|fière|fier·ère}` a besoin de sa troisième forme, parce que le
 *   féminin ne prolonge pas le masculin et qu'aucune règle ne devine le point
 *   médian qu'un humain écrirait.
 *
 * Le point médian ne survit donc qu'au genre inconnu, et jamais en dur dans
 * un gabarit : `problems()` le refuse. Il ne survit pas non plus à la voix :
 * avec `spoken`, le genre inconnu donne ce qu'on dirait de vive voix — « née »,
 * « heureux ou heureuse » (`SpokenFrench`) — parce qu'une voix de synthèse lit
 * « né·e » comme « né point milieu e ».
 *
 * Les **accolades doubles** parlent de l'acheteur, la personne qui a offert le
 * livre : `{{prénom}}` donne son prénom, `{{|e}}` et `{{il|elle|il ou elle}}`
 * s'accordent à son genre, avec la même règle de forme neutre. Une phrase peut
 * mêler les deux : « ce qui t'a frappé{|e} chez {{lui|elle|lui ou elle}} ».
 * Sans prénom connu, `{{prénom}}` reste tel quel — une telle question ne part
 * pas (`Question::scopeSendableWithoutProfile`).
 */
final class QuestionWording
{
    private const MARKER = '/\{([^{}]*)\}/u';

    private const BUYER_MARKER = '/\{\{([^{}]*)\}\}/u';

    /**
     * Les mêmes, avec les lettres qui collent au marqueur : à l'oral, on dit
     * le mot entier deux fois, « heureux ou heureuse », pas « heureu{x|se} ».
     */
    private const SPOKEN_MARKER = '/(\p{L}*)\{([^{}]*)\}(\p{L}*)/u';

    private const SPOKEN_BUYER_MARKER = '/(\p{L}*)\{\{([^{}]*)\}\}(\p{L}*)/u';

    /** Les variables connues des accolades doubles. */
    private const BUYER_NAME = 'prénom';

    public static function for(
        Question $question,
        AddressForm $form,
        ?GrammaticalGender $gender,
        ?string $buyerName = null,
        ?GrammaticalGender $buyerGender = null,
        bool $spoken = false,
    ): string {
        $template = $form === AddressForm::Tu && $question->text_tu !== null
            ? $question->text_tu
            : $question->text;

        return self::resolve($template, $gender, $buyerName, $buyerGender, $spoken);
    }

    /**
     * La question telle qu'elle partira dans ce projet : son tutoiement, le
     * genre de la narratrice, et l'acheteur quand la famille a demandé qu'on
     * parle de lui.
     */
    public static function forProject(Question $question, Project $project, ?GrammaticalGender $gender, bool $spoken = false): string
    {
        $profile = QuestionProfile::of($project);

        return self::for($question, $project->address_form, $gender, $profile->buyerName(), $profile->buyerGender(), $spoken);
    }

    public static function resolve(
        string $template,
        ?GrammaticalGender $gender,
        ?string $buyerName = null,
        ?GrammaticalGender $buyerGender = null,
        bool $spoken = false,
    ): string {
        // L'acheteur d'abord : `{{|e}}` contient `{|e}`, que la passe de la
        // narratrice prendrait pour le sien.
        $placeholders = [];

        $withBuyer = (string) preg_replace_callback($spoken ? self::SPOKEN_BUYER_MARKER : self::BUYER_MARKER, static function (array $match) use ($buyerName, $buyerGender, $spoken, &$placeholders): string {
            [$stem, $inside, $tail] = self::parts($match, $spoken);

            if ($inside === self::BUYER_NAME) {
                if ($buyerName === null) {
                    // Mis de côté le temps de la seconde passe, qui le
                    // prendrait pour un marqueur de la narratrice.
                    $placeholders[] = '{{'.self::BUYER_NAME.'}}';

                    return $stem."\u{E000}".(count($placeholders) - 1)."\u{E001}".$tail;
                }

                return $stem.$buyerName.$tail;
            }

            return self::word($stem, explode('|', $inside), $tail, $buyerGender, $spoken) ?? $match[0];
        }, $template);

        $resolved = (string) preg_replace_callback(
            $spoken ? self::SPOKEN_MARKER : self::MARKER,
            static function (array $match) use ($gender, $spoken): string {
                [$stem, $inside, $tail] = self::parts($match, $spoken);

                return self::word($stem, explode('|', $inside), $tail, $gender, $spoken) ?? $match[0];
            },
            $withBuyer,
        );

        return (string) preg_replace_callback(
            "/\u{E000}(\d+)\u{E001}/u",
            static fn (array $match): string => $placeholders[(int) $match[1]],
            $resolved,
        );
    }

    /**
     * Les lettres avant le marqueur, son contenu, les lettres après. À
     * l'écrit, le marqueur seul : les lettres autour ne bougent pas.
     *
     * @param  array<int, string>  $match
     * @return array{0: string, 1: string, 2: string}
     */
    private static function parts(array $match, bool $spoken): array
    {
        return $spoken ? [$match[1], $match[2], $match[3]] : ['', $match[1], ''];
    }

    /**
     * Le mot accordé, ou null si ce n'est pas un marqueur.
     *
     * @param  list<string>  $forms
     */
    private static function word(string $stem, array $forms, string $tail, ?GrammaticalGender $gender, bool $spoken): ?string
    {
        $agreed = self::agree($forms, $gender);

        if ($agreed === null) {
            return null;
        }

        // Une forme neutre sans point médian (« grand-parent ») se dit telle
        // quelle ; un point médian se dit comme on parle.
        if ($spoken && $gender === null && str_contains($agreed, '·')) {
            return SpokenFrench::either($stem.$forms[0], $stem.$forms[1], $tail);
        }

        return $stem.$agreed.$tail;
    }

    /** Le gabarit nomme-t-il l'acheteur ? Sans son prénom, il ne peut pas partir. */
    public static function needsBuyerName(string $template): bool
    {
        return str_contains($template, '{{'.self::BUYER_NAME.'}}');
    }

    /**
     * La forme d'un marqueur pour un genre, ou null si ce n'est pas un marqueur.
     *
     * @param  list<string>  $forms
     */
    private static function agree(array $forms, ?GrammaticalGender $gender): ?string
    {
        if (count($forms) < 2) {
            return null;
        }

        return match ($gender) {
            GrammaticalGender::Masculine => $forms[0],
            GrammaticalGender::Feminine => $forms[1],
            null => $forms[2] ?? self::neutral($forms[0], $forms[1]),
        };
    }

    /**
     * Ce qui ne va pas dans un gabarit, en français, pour le rapport de
     * `corpus:sync`. Vide quand tout va bien.
     *
     * @return list<string>
     */
    public static function problems(string $template): array
    {
        $problems = [];

        preg_match_all(self::BUYER_MARKER, $template, $buyer);

        foreach ($buyer[1] as $inside) {
            if (! str_contains($inside, '|')) {
                if ($inside !== self::BUYER_NAME) {
                    $problems[] = "{{{$inside}}} : variable inconnue (seule {{".self::BUYER_NAME.'}} existe), ou marqueur à deux ou trois formes attendu';
                }

                continue;
            }

            $problems = [...$problems, ...self::formProblems($inside, '{{', '}}')];
        }

        $template = (string) preg_replace(self::BUYER_MARKER, '', $template);
        $outside = (string) preg_replace(self::MARKER, '', $template);

        if (str_contains($outside, '{') || str_contains($outside, '}')) {
            $problems[] = 'accolade non appariée';
        }

        if (str_contains($outside, '·')) {
            $problems[] = 'point médian en dur : écrire un marqueur, par exemple né{|e}';
        }

        preg_match_all(self::MARKER, $template, $matches);

        foreach ($matches[1] as $inside) {
            $problems = [...$problems, ...self::formProblems($inside, '{', '}')];
        }

        return $problems;
    }

    /** @return list<string> */
    private static function formProblems(string $inside, string $open, string $close): array
    {
        $forms = explode('|', $inside);
        $marker = $open.$inside.$close;

        if (count($forms) < 2 || count($forms) > 3) {
            return ["marqueur {$marker} : deux ou trois formes attendues"];
        }

        if (count($forms) === 2 && ! str_starts_with($forms[1], $forms[0])) {
            return ["marqueur {$marker} : le féminin ne prolonge pas le masculin, écrire la forme neutre en troisième"];
        }

        return [];
    }

    /** « né » et « née » donnent « né·e » ; « seul » et « seule », « seul·e ». */
    private static function neutral(string $masculine, string $feminine): string
    {
        return $masculine.'·'.mb_substr($feminine, mb_strlen($masculine));
    }
}
