<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\StoresDatesWithOffset;
use App\Enums\AnswerType;
use App\Enums\DeletionRequestedBy;
use App\Enums\ShareDecision;
use App\Enums\StoryVisibility;
use App\Enums\ValidatedVia;
use App\States\Story\InBook;
use App\States\Story\Shared;
use App\States\Story\StoryState;
use App\Support\QuestionWording;
use App\Support\SpokenFrench;
use Carbon\CarbonImmutable;
use Database\Factories\StoryFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\ModelStates\HasStates;

/**
 * Une histoire : une question posée, une réponse du narrateur, un état.
 *
 * L'état ne s'écrit jamais directement : il passe par les transitions de
 * `App\States\Story\Transitions` (bloc 02 §8). `state` est volontairement
 * absent de `$fillable`.
 *
 * @property string $id
 * @property string $project_id
 * @property string $narrator_id
 * @property string|null $question_id
 * @property string|null $custom_question_text
 * @property string|null $question_text
 * @property int $sequence
 * @property int|null $queue_order
 * @property StoryState $state
 * @property string|null $previous_state
 * @property CarbonImmutable|null $proposed_at
 * @property string|null $proposed_by_family_member_id
 * @property CarbonImmutable|null $recorded_at
 * @property CarbonImmutable|null $transcribed_at
 * @property CarbonImmutable|null $validated_at
 * @property CarbonImmutable|null $shared_at
 * @property ValidatedVia|null $validated_via
 * @property ShareDecision|null $share_decision
 * @property CarbonImmutable|null $share_decided_at
 * @property StoryVisibility $visibility
 * @property AnswerType|null $answer_type
 * @property string|null $written_answer
 * @property string|null $title
 * @property CarbonImmutable|null $hidden_at
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $trashed_at
 * @property CarbonImmutable|null $deleted_at
 * @property DeletionRequestedBy|null $deletion_requested_by
 * @property bool $printed_in_book
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Project $project
 * @property-read Narrator $narrator
 * @property-read Question|null $question
 */
final class Story extends Model implements HasMedia
{
    /** @use HasFactory<StoryFactory> */
    use HasFactory, HasStates, HasUuids, InteractsWithMedia, StoresDatesWithOffset;

    /** La collection des photos jointes à l'histoire (bloc 12). */
    public const PHOTOS = 'photos';

    /** @var array<string, mixed> */
    protected $attributes = [
        'visibility' => StoryVisibility::AllFamily->value,
        'printed_in_book' => false,
    ];

    /** @var list<string> */
    protected $fillable = [
        'question_id', 'custom_question_text', 'sequence', 'queue_order', 'proposed_at',
        'share_decision', 'share_decided_at', 'visibility', 'answer_type',
        'written_answer', 'title',
    ];

    /**
     * Les photos jointes.
     *
     * Sur le disque **privé** : une photo de famille ne se sert pas par une
     * URL devinable, et les URL passent par `temporaryUrl`, régénérées à
     * chaque chargement.
     *
     * `singleFile()` n'est pas employé : une histoire peut porter plusieurs
     * photos, et c'est même le cas fréquent — on raconte un mariage avec
     * trois photos.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PHOTOS)
            ->useDisk((string) config('media-library.disk_name'))
            // Le JPEG seul, parce que `Sanitizer` convertit tout avant
            // d'arriver ici : accepter d'autres types à ce niveau
            // laisserait passer un fichier non assaini par une autre porte.
            ->acceptsMimeTypes(['image/jpeg']);
    }

    /**
     * Deux conversions, et l'original **conservé**.
     *
     * `thumb` pour la galerie, `web` pour l'affichage plein écran. L'original
     * reste : c'est lui qui partira à l'imprimeur, et une conversion ne
     * remonte jamais en qualité. Même principe que pour l'audio source
     * (bloc 04) — ce que la personne a donné n'est jamais remplacé.
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        // `performOnCollections()` **avant** la taille : les méthodes de
        // dimension délèguent au pilote d'image et n'en rendent plus la
        // conversion, donc tout ce qui suit s'applique au mauvais objet.
        $this->addMediaConversion('thumb')
            ->performOnCollections(self::PHOTOS)
            ->nonQueued()
            ->width(400);

        $this->addMediaConversion('web')
            ->performOnCollections(self::PHOTOS)
            ->width(1600);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Le proche qui a posé cette question, s'il y en a un (R-1, v3.1).
     *
     * Nulle, la relation signifie l'Initiateur·rice : c'est elle qui écrivait
     * seule les questions de famille jusqu'ici, et une colonne par rôle
     * aurait fait deux vérités pour une seule information.
     *
     * @return BelongsTo<FamilyMember, $this>
     */
    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'proposed_by_family_member_id');
    }

    /** @return BelongsTo<Narrator, $this> */
    public function narrator(): BelongsTo
    {
        return $this->belongsTo(Narrator::class);
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    /** @return HasMany<Recording, $this> */
    public function recordings(): HasMany
    {
        return $this->hasMany(Recording::class);
    }

    /** @return HasMany<Transcript, $this> */
    public function transcripts(): HasMany
    {
        return $this->hasMany(Transcript::class);
    }

    /**
     * L'enregistrement courant, s'il y en a un.
     *
     * Un seul par histoire, garanti par un index unique partiel : recommencer
     * n'écrase pas, cela remplace le courant et conserve l'ancien.
     *
     * @return HasOne<Recording, $this>
     */
    public function currentRecording(): HasOne
    {
        return $this->hasOne(Recording::class)->where('is_current', true);
    }

    /**
     * Seule source de vérité de la visibilité côté proches (bloc 02 §8).
     *
     * Une histoire « livre uniquement » est incluse au livre sans jamais être
     * écoutable en ligne : le narrateur a choisi le papier, pas la diffusion.
     */
    public function isVisibleToFamily(): bool
    {
        if (! $this->state instanceof Shared && ! $this->state instanceof InBook) {
            return false;
        }

        return $this->visibility !== StoryVisibility::BookOnly;
    }

    /** @return HasMany<ClientEvent, $this> */
    public function clientEvents(): HasMany
    {
        return $this->hasMany(ClientEvent::class);
    }

    /** @return HasMany<Reaction, $this> */
    public function reactions(): HasMany
    {
        return $this->hasMany(Reaction::class);
    }

    /** @return HasMany<ListenEvent, $this> */
    public function listenEvents(): HasMany
    {
        return $this->hasMany(ListenEvent::class);
    }

    /**
     * Les proches autorisés quand la visibilité est restreinte.
     *
     * @return BelongsToMany<FamilyMember, $this>
     */
    public function allowedFamilyMembers(): BelongsToMany
    {
        return $this->belongsToMany(FamilyMember::class, 'story_visibility_family_members')
            ->withPivot('created_at');
    }

    /**
     * Ce proche-là peut-il écouter cette histoire ?
     *
     * Deux questions distinctes, dans cet ordre : l'état dit *si* l'histoire
     * s'écoute, la liste dit *qui* l'écoute. Une liste blanche ne rend jamais
     * visible une histoire que le narrateur n'a pas partagée.
     */
    public function isVisibleTo(FamilyMember $member): bool
    {
        if (! $this->isVisibleToFamily()) {
            return false;
        }

        if ($member->project_id !== $this->project_id) {
            return false;
        }

        if ($this->visibility !== StoryVisibility::Restricted) {
            return true;
        }

        return $this->allowedFamilyMembers()->whereKey($member->id)->exists();
    }

    /**
     * Classe de l'état d'avant un retrait, pour savoir où l'on peut revenir.
     *
     * @return class-string<StoryState>|null
     */
    public function previousStateClass(): ?string
    {
        if ($this->previous_state === null) {
            return null;
        }

        $resolved = StoryState::resolveStateClass($this->previous_state);

        return $resolved !== null && is_subclass_of($resolved, StoryState::class) ? $resolved : null;
    }

    /**
     * L'intitulé tel que la narratrice l'a lu, ou le lira.
     *
     * Une question de la famille est écrite une fois pour toutes. Une question
     * du corpus est photographiée à l'enregistrement (`RecordStory`) ; avant,
     * elle se calcule : le tutoiement du projet, le genre de la narratrice et
     * le texte courant du corpus, pour qu'un réglage changé avant l'envoi soit
     * suivi et qu'une reformulation après la réponse ne le soit jamais.
     */
    public function questionText(): ?string
    {
        if ($this->custom_question_text !== null) {
            return $this->custom_question_text;
        }

        if ($this->question_text !== null) {
            return $this->question_text;
        }

        $question = $this->question;

        if ($question === null) {
            return null;
        }

        return QuestionWording::forProject($question, $this->project, $this->narrator->grammatical_gender);
    }

    /**
     * La question telle qu'une voix la lit au téléphone : sans point médian,
     * qu'une voix de synthèse prononce « point milieu ». Le corpus se résout en
     * mode oral ; un texte écrit à la main passe par le dernier filet.
     */
    public function spokenQuestionText(): ?string
    {
        $text = $this->custom_question_text ?? $this->question_text;

        if ($text === null && $this->question !== null) {
            $text = QuestionWording::forProject($this->question, $this->project, $this->narrator->grammatical_gender, spoken: true);
        }

        return $text === null ? null : SpokenFrench::withoutMiddleDots($text);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'state' => StoryState::class,
            'sequence' => 'integer',
            'validated_via' => ValidatedVia::class,
            'share_decision' => ShareDecision::class,
            'visibility' => StoryVisibility::class,
            'answer_type' => AnswerType::class,
            'deletion_requested_by' => DeletionRequestedBy::class,
            'printed_in_book' => 'boolean',
            'proposed_at' => 'immutable_datetime',
            'recorded_at' => 'immutable_datetime',
            'transcribed_at' => 'immutable_datetime',
            'validated_at' => 'immutable_datetime',
            'shared_at' => 'immutable_datetime',
            'share_decided_at' => 'immutable_datetime',
            'hidden_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'trashed_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
