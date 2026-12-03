<?php

declare(strict_types=1);

use App\Actions\FulfillOrder;
use App\Enums\Channel;
use App\Models\CheckoutDraft;
use App\Models\Narrator;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/**
 * Un paiement ne doit jamais échouer sur un champ du brouillon.
 *
 * Le 28 novembre 2026, une commande payée n'a rien créé : le tunnel avait
 * laissé choisir « Par un opérateur au téléphone » comme canal, la table
 * `narrators` le refuse, et le webhook répondait 500 à chaque essai de Stripe.
 * La transaction s'annulait, l'acheteuse n'avait ni confirmation ni projet,
 * et personne n'était prévenu.
 *
 * L'étape 2 refuse désormais ce canal. Ce test garde l'autre moitié : un
 * brouillon enregistré **avant** la correction porte encore la valeur, et sa
 * commande doit aboutir quand même.
 */
function draftWithChannel(string $channel, array $contacts): CheckoutDraft
{
    $draft = new CheckoutDraft([
        'step' => 6,
        'payload' => array_merge([
            'for' => 'relative',
            'narrator_first_name' => 'Jeanne',
            'preferred_channel' => $channel,
            'address_form' => 'vous',
            'narrator_tech_comfort' => 'daily',
            'gift_when' => 'date',
            'gift_send_at' => now()->addDays(3)->toDateString(),
            'gift_send_time' => '11:00',
            'gift_message' => 'J’aimerais garder tes histoires.',
            'extra_copies' => 0,
            'accepts_terms' => true,
        ], $contacts),
        'expires_at' => now()->addDays(7),
    ]);
    $draft->save();

    return $draft;
}

function fulfilChannelDraft(CheckoutDraft $draft, string $reference): ?Order
{
    Queue::fake();
    Notification::fake();

    $buyer = User::factory()->create();

    return app(FulfillOrder::class)->handle([
        'id' => "cs_{$reference}",
        'payment_intent' => "pi_{$reference}",
        'amount_total' => 8_900,
        'metadata' => ['draft_id' => $draft->id, 'user_id' => (string) $buyer->id],
    ]);
}

it('honore la commande d’un brouillon qui porte le téléphone opéré', function (): void {
    $order = fulfilChannelDraft(draftWithChannel(Channel::PhoneOperator->value, [
        'narrator_email' => 'jeanne@exemple.test',
        'narrator_phone' => '+33612345678',
    ]), 'operator-both');

    expect($order)->toBeInstanceOf(Order::class);

    // Les deux coordonnées sont là : l'invitation part par les deux, c'est ce
    // qui laisse le plus de chances qu'elle soit vue.
    $narrator = Narrator::query()->where('project_id', $order?->project_id)->firstOrFail();
    expect($narrator->preferred_channel)->toBe(Channel::Both);
});

it('se rabat sur la seule coordonnée connue', function (string $field, string $value, Channel $expected): void {
    $order = fulfilChannelDraft(
        draftWithChannel(Channel::PhoneOperator->value, [$field => $value]),
        "operator-{$expected->value}",
    );

    $narrator = Narrator::query()->where('project_id', $order?->project_id)->firstOrFail();
    expect($narrator->preferred_channel)->toBe($expected);
})->with([
    'courriel seul' => ['narrator_email', 'jeanne@exemple.test', Channel::Email],
    'téléphone seul' => ['narrator_phone', '+33612345678', Channel::Sms],
]);

it('garde le canal choisi quand il est valable', function (): void {
    $order = fulfilChannelDraft(draftWithChannel(Channel::Email->value, [
        'narrator_email' => 'jeanne@exemple.test',
        'narrator_phone' => '+33612345678',
    ]), 'email');

    $narrator = Narrator::query()->where('project_id', $order?->project_id)->firstOrFail();
    expect($narrator->preferred_channel)->toBe(Channel::Email);
});
