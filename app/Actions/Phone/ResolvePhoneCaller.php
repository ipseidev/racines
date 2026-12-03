<?php

declare(strict_types=1);

namespace App\Actions\Phone;

use App\Enums\TokenType;
use App\Models\AccessToken;
use App\Models\Narrator;
use App\Models\PhoneOption;
use App\Models\Story;
use App\States\Story\Proposed;

/**
 * Reconnaître la narratrice qui appelle, et trouver sa question.
 *
 * **Le numéro appelant est la seule preuve.** C'est proportionné à ce que la
 * ligne permet : déposer une réponse, rien d'autre — comme le lien porteur
 * d'enregistrement (doc 04 §12), qui ne lit ni ne supprime rien. Ce qu'un
 * numéro usurpé pourrait faire, c'est ajouter un enregistrement que la
 * narratrice ne validera pas ; rien n'est visible avant `VALIDÉE`.
 *
 * **La question lue est celle qu'on a envoyée.** Une histoire PROPOSÉE
 * n'est pas forcément partie : une question écrite par un proche naît
 * PROPOSÉE et attend l'envoi hebdomadaire. Ce qui distingue une question
 * envoyée, c'est son lien d'enregistrement encore valable — révoqué ou expiré,
 * il ne s'ouvre plus dans le navigateur, et ne se lit pas non plus au
 * téléphone. La plus récente passe devant : c'est celle dont le SMS vient
 * d'arriver.
 */
final class ResolvePhoneCaller
{
    public function handle(string $from): ?PhoneCaller
    {
        // Un numéro masqué arrive comme « anonymous » ou « +266696687 » :
        // rien qui ressemble à un mobile qu'on aurait enregistré.
        if (preg_match('/^\+[1-9]\d{7,14}$/', $from) !== 1) {
            return null;
        }

        $narrators = Narrator::query()
            ->where('phone_e164', $from)
            ->where('is_primary', true)
            ->whereIn('project_id', PhoneOption::query()->countingTowardsCap()->select('project_id'))
            ->get();

        if ($narrators->isEmpty()) {
            return null;
        }

        foreach ($narrators as $narrator) {
            $story = $this->openStory($narrator);

            if ($story !== null) {
                return new PhoneCaller($narrator, $story);
            }
        }

        return new PhoneCaller($narrators->firstOrFail(), null);
    }

    private function openStory(Narrator $narrator): ?Story
    {
        $proposed = Story::query()
            ->where('narrator_id', $narrator->id)
            ->whereState('state', Proposed::class)
            ->pluck('id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        if ($proposed === []) {
            return null;
        }

        // Deux requêtes plutôt qu'une sous-requête : `subject_id` est une
        // chaîne (le sujet peut être une histoire, un projet, un proche), et
        // Postgres refuse de comparer une chaîne à un uuid.
        $sent = AccessToken::query()
            ->where('type', TokenType::Record->value)
            ->where('subject_type', (new Story)->getMorphClass())
            ->whereIn('subject_id', $proposed)
            ->active()
            ->pluck('subject_id')
            ->all();

        if ($sent === []) {
            return null;
        }

        return Story::query()
            ->whereIn('id', $sent)
            ->orderByDesc('proposed_at')
            ->orderByDesc('sequence')
            ->first();
    }
}
