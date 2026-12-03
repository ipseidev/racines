<?php

declare(strict_types=1);

use App\Enums\RecordingSource;
use App\Support\Database\EnumCheck;
use Illuminate\Database\Migrations\Migration;

/**
 * L'enregistrement par téléphone sans opérateur (`phone`).
 *
 * La narratrice appelle le numéro de la marque, une voix de synthèse lui lit
 * sa question, et l'appel enregistre sa réponse. La contrainte est réémise
 * depuis l'énumération dans la même migration que le cas qu'elle ajoute :
 * une valeur que l'application écrit et que la base refuse, c'est ce qui a
 * fait perdre une commande payée le 28 novembre 2026.
 */
return new class extends Migration
{
    public function up(): void
    {
        EnumCheck::drop('recordings', 'source');
        EnumCheck::add('recordings', 'source', EnumCheck::of(RecordingSource::class));
    }

    public function down(): void
    {
        EnumCheck::drop('recordings', 'source');
        EnumCheck::add('recordings', 'source', array_values(array_diff(
            EnumCheck::of(RecordingSource::class),
            [RecordingSource::Phone->value],
        )));
    }
};
