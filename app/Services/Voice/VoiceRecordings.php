<?php

declare(strict_types=1);

namespace App\Services\Voice;

/**
 * Les enregistrements faits pendant un appel, chez le fournisseur de voix.
 *
 * Ils n'y restent que le temps de passer chez nous : le fichier est déposé
 * dans le stockage des médias, vérifié par `HeadObject`, et seulement ensuite
 * effacé chez le fournisseur. L'interface ne connaît que ces deux gestes — le
 * reste de l'appel (ce qu'on dit, ce qu'on enregistre) est du TwiML, propre à
 * Twilio, et vit dans les contrôleurs de webhook.
 */
interface VoiceRecordings
{
    /**
     * Écrit le fichier WAV de l'enregistrement dans `$path`.
     *
     * @throws \RuntimeException si le fournisseur ne le rend pas.
     */
    public function download(string $recordingSid, string $path): void;

    /**
     * Efface l'enregistrement chez le fournisseur.
     *
     * Appelé **après** la confirmation du stockage, jamais avant : c'est la
     * seule copie tant que la nôtre n'est pas vérifiée.
     */
    public function delete(string $recordingSid): void;
}
