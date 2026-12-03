<?php

declare(strict_types=1);

use App\Enums\AddressForm;
use App\Enums\RecordingKind;
use App\Enums\RecordingSource;
use App\Enums\TokenType;
use App\Models\Narrator;
use App\Models\PhoneOption;
use App\Models\Project;
use App\Models\Question;
use App\Models\Recording;
use App\Models\Story;
use App\Services\Tokens\TokenService;
use Illuminate\Testing\TestResponse;
use Twilio\Security\RequestValidator;

/**
 * Le numéro qu'on appelle pour raconter (enregistrement par téléphone).
 *
 * La narratrice compose le 09, on la reconnaît à son numéro, une voix de
 * synthèse annoncée comme telle lui lit sa question, puis elle parle sans être
 * interrompue et raccroche quand elle a fini. Un appel, un enregistrement.
 *
 * Ce qui se vérifie ici est ce que Twilio reçoit en réponse : le TwiML. Le
 * dépôt du fichier dans le stockage est dans `PhoneRecordingImportTest`.
 */
const VOICE_TEST_TOKEN = 'jeton-de-test-voix';
const VOICE_TEST_CALLER = '+33610922048';

beforeEach(function (): void {
    config()->set('services.twilio.token', VOICE_TEST_TOKEN);
    config()->set('services.twilio.voice_number', '+33939206016');
});

/** Signe la requête comme le ferait Twilio. */
function voicePost(string $url, array $payload): TestResponse
{
    $signature = (new RequestValidator(VOICE_TEST_TOKEN))->computeSignature($url, $payload);

    return test()->post($url, $payload, ['X-Twilio-Signature' => $signature]);
}

function incomingCall(string $from = VOICE_TEST_CALLER, string $callSid = 'CA00000000000000000000000000000001'): TestResponse
{
    return voicePost(route('webhooks.twilio.voice'), [
        'CallSid' => $callSid,
        'From' => $from,
        'To' => '+33939206016',
        'CallStatus' => 'ringing',
    ]);
}

/**
 * Une narratrice qui a l'option téléphone et une question envoyée.
 *
 * @return array{0: Narrator, 1: Story}
 */
function phoneNarratorWithQuestion(array $project = [], string $question = 'Quel était votre jeu préféré, enfant ?'): array
{
    $project = Project::factory()->create($project);
    PhoneOption::factory()->create(['project_id' => $project->id]);

    $narrator = Narrator::factory()->primary()->create([
        'project_id' => $project->id,
        'first_name' => 'Marie Andrée',
        'phone_e164' => VOICE_TEST_CALLER,
    ]);

    $story = Story::factory()->forProject($project)->proposed()->create([
        'custom_question_text' => $question,
        'question_id' => null,
    ]);

    app(TokenService::class)->issue(TokenType::Record, $story);

    return [$narrator, $story];
}

it('refuse un appel que Twilio n’a pas signé', function (): void {
    $this->post(route('webhooks.twilio.voice'), ['From' => VOICE_TEST_CALLER])->assertForbidden();
});

it('lit sa question à la narratrice, puis l’écoute sans l’interrompre', function (): void {
    [, $story] = phoneNarratorWithQuestion();

    $xml = incomingCall()->assertOk()
        ->assertHeader('Content-Type', 'text/xml; charset=UTF-8')
        ->getContent();

    $recording = Recording::query()->where('story_id', $story->id)->sole();

    expect($xml)->toContain('Bonjour Marie Andrée')
        // L'IA toujours signalée : la voix dit ce qu'elle est.
        ->and($xml)->toContain('voix de synthèse')
        // La question, puis une seconde fois : on entend mal au téléphone.
        ->and(substr_count((string) $xml, 'Quel était votre jeu préféré, enfant ?'))->toBe(2)
        ->and($xml)->toContain('raccrochez')
        // Aucun silence ne coupe le récit, aucune touche égarée non plus, et
        // le fichier source n'est pas rogné.
        ->and($xml)->toContain('timeout="0"')
        ->and($xml)->toContain('finishOnKey="#"')
        ->and($xml)->toContain('trim="do-not-trim"')
        ->and($xml)->toContain('maxLength="'.config('product.phone.max_seconds').'"')
        ->and($xml)->toContain(e(route('webhooks.twilio.voice.recording', $recording)))
        ->and($xml)->toContain(e(route('webhooks.twilio.voice.ended', $recording)));

    expect($recording->source)->toBe(RecordingSource::Phone)
        ->and($recording->kind)->toBe(RecordingKind::Audio)
        ->and($recording->original_mime)->toBe('audio/wav')
        ->and($recording->isConfirmed())->toBeFalse()
        ->and($recording->device_info)->toMatchArray(['call_sid' => 'CA00000000000000000000000000000001']);
});

it('ne prononce jamais le point médian quand le genre de la narratrice est inconnu', function (): void {
    // La voix de synthèse lisait « né·e » comme « né point milieu e ».
    [$narrator, $story] = phoneNarratorWithQuestion();
    $narrator->update(['grammatical_gender' => null]);

    $question = Question::factory()->create([
        'text' => 'Où êtes-vous né{|e}, et étiez-vous heureu{x|se|x·se} enfant ?',
        'text_tu' => 'Où es-tu né{|e}, et étais-tu heureu{x|se|x·se} enfant ?',
    ]);
    $story->update(['question_id' => $question->id, 'custom_question_text' => null]);

    $xml = (string) incomingCall()->getContent();

    expect($xml)->toContain('Où êtes-vous née, et étiez-vous heureux ou heureuse enfant ?')
        ->and($xml)->not->toContain('·');
});

it('ne prononce pas le point médian d’une question écrite par un proche', function (): void {
    phoneNarratorWithQuestion(question: 'Étiez-vous surpris·e de le voir ?');

    expect((string) incomingCall()->getContent())->toContain('Étiez-vous surpris ou surprise de le voir ?')
        ->not->toContain('·');
});

it('tutoie quand la famille a choisi le tutoiement', function (): void {
    phoneNarratorWithQuestion(['address_form' => AddressForm::Tu]);

    expect(incomingCall()->getContent())->toContain('ta question');
});

it('ne reconnaît pas un numéro inconnu, et n’enregistre rien', function (): void {
    phoneNarratorWithQuestion();

    $xml = incomingCall(from: '+33600000099')->assertOk()->getContent();

    expect($xml)->toContain('Nous ne reconnaissons pas')
        ->and($xml)->toContain('<Hangup/>')
        ->and($xml)->not->toContain('<Record')
        ->and(Recording::query()->count())->toBe(0);
});

it('ne reconnaît pas un numéro masqué', function (): void {
    phoneNarratorWithQuestion();

    expect(incomingCall(from: 'anonymous')->getContent())->toContain('Nous ne reconnaissons pas');
});

it('réserve la ligne aux familles qui ont l’option téléphone', function (): void {
    [$narrator] = phoneNarratorWithQuestion();
    PhoneOption::query()->where('project_id', $narrator->project_id)->update(['status' => 'cancelled']);

    expect(incomingCall()->getContent())->toContain('Nous ne reconnaissons pas');
});

it('dit qu’aucune question n’attend quand tout a été répondu', function (): void {
    [, $story] = phoneNarratorWithQuestion();
    $story->delete();

    $xml = incomingCall()->assertOk()->getContent();

    expect($xml)->toContain('Bonjour Marie Andrée')
        ->and($xml)->toContain('pas de question en attente')
        ->and($xml)->not->toContain('<Record')
        ->and(Recording::query()->count())->toBe(0);
});

it('ne lit pas une question que la famille a écrite mais qui n’est pas encore partie', function (): void {
    // Une question écrite par un proche naît PROPOSÉE, sans lien : elle
    // attend l'envoi hebdomadaire. La lire au téléphone serait la livrer
    // avant l'heure, en court-circuitant l'ordre de la file.
    [$narrator, $story] = phoneNarratorWithQuestion();
    $story->delete();

    Story::factory()->forProject($narrator->project)->proposed()->create([
        'custom_question_text' => 'Une question écrite, pas encore envoyée',
        'question_id' => null,
    ]);

    expect(incomingCall()->getContent())->toContain('pas de question en attente');
});

it('ne lit pas une question dont le lien a été révoqué', function (): void {
    [, $story] = phoneNarratorWithQuestion();
    app(TokenService::class)->revokeAllFor($story, TokenType::Record, 'test');

    expect(incomingCall()->getContent())->toContain('pas de question en attente');
});

it('lit la question envoyée en dernier quand plusieurs attendent', function (): void {
    [$narrator, $older] = phoneNarratorWithQuestion(question: 'La question de la semaine dernière');
    $older->update(['proposed_at' => now()->subWeek()]);

    $newer = Story::factory()->forProject($narrator->project)->proposed()->create([
        'custom_question_text' => 'La question de cette semaine',
        'question_id' => null,
    ]);
    app(TokenService::class)->issue(TokenType::Record, $newer);

    $xml = incomingCall()->getContent();

    expect($xml)->toContain('La question de cette semaine')
        ->and($xml)->not->toContain('La question de la semaine dernière')
        ->and(Recording::query()->sole()->story_id)->toBe($newer->id);
});

it('remercie et raccroche quand l’enregistrement se termine', function (): void {
    [, $story] = phoneNarratorWithQuestion();
    incomingCall();
    $recording = Recording::query()->where('story_id', $story->id)->sole();

    $xml = voicePost(route('webhooks.twilio.voice.ended', $recording), [
        'CallSid' => 'CA00000000000000000000000000000001',
        'Digits' => '#',
    ])->assertOk()->getContent();

    expect($xml)->toContain('Merci Marie Andrée')
        ->and($xml)->toContain('<Hangup/>')
        // Rien n'est encore vérifié dans le stockage à cet instant : l'appel
        // ne peut pas dire que l'histoire est enregistrée (bloc 04).
        ->and($xml)->not->toContain('enregistrée');
});
