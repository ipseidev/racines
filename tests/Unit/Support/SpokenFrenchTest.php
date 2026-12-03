<?php

declare(strict_types=1);

use App\Support\SpokenFrench;

/**
 * L'écriture inclusive à voix haute.
 *
 * Une voix de synthèse lit « né·e » comme « né point milieu e ». À l'oral, on
 * ne garde qu'un mot quand le masculin et le féminin sonnent pareil, et on dit
 * les deux quand on les entend différemment — comme on le ferait de vive voix.
 */
it('ne dit qu’un mot quand masculin et féminin sonnent pareil', function (string $masculine, string $feminine): void {
    // Le féminin, parce qu'il se lit sans hésitation : « fier » est aussi
    // un verbe (« se fier »), « fière » ne l'est pas.
    expect(SpokenFrench::either($masculine, $feminine))->toBe($feminine);
})->with([
    ['né', 'née'],
    ['arrivé', 'arrivée'],
    ['sorti', 'sortie'],
    ['devenu', 'devenue'],
    ['seul', 'seule'],
    ['dur', 'dure'],
    ['fier', 'fière'],
]);

it('dit les deux mots quand on les entend différemment', function (string $masculine, string $feminine): void {
    expect(SpokenFrench::either($masculine, $feminine))->toBe("{$masculine} ou {$feminine}");
})->with([
    ['surpris', 'surprise'],
    ['différent', 'différente'],
    ['heureux', 'heureuse'],
    ['léger', 'légère'],
]);

it('ne laisse aucun point médian dans un texte libre', function (string $written, string $spoken): void {
    // Une question écrite par un proche n'a pas de marqueur : le point médian
    // y est en dur, et c'est le dernier filet avant la voix.
    expect(SpokenFrench::withoutMiddleDots($written))->toBe($spoken);
})->with([
    ['Où es-tu né·e ?', 'Où es-tu née ?'],
    ['Étais-tu surpris·e ?', 'Étais-tu surpris ou surprise ?'],
    ['De quoi es-tu le plus fier·ère ?', 'De quoi es-tu le plus fier ?'],
    ['Quel est ton plus beau souvenir ?', 'Quel est ton plus beau souvenir ?'],
]);
