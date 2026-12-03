<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Libellés des énumérations de domaine
|--------------------------------------------------------------------------
|
| Une clé par valeur d'énumération, appelée par la méthode `label()`. Le
| vocabulaire suit le référentiel doc 05 et la liste d'expressions proscrites
| de R-11, que `tests/Unit/ForbiddenVocabularyTest.php` vérifie ici même.
|
*/

return [

    'project_status' => [
        'draft' => 'Brouillon',
        'awaiting_acceptance' => 'En attente d’acceptation',
        'active' => 'En cours',
        'paused' => 'En pause',
        'dormant' => 'En sommeil',
        'completed' => 'Terminé',
        'cancelled' => 'Annulé',
        'frozen_bereavement' => 'Gelé (deuil)',
    ],

    'offer' => [
        'pilot' => 'Pilote',
        'core' => 'Offre cœur',
        'prevente' => 'Prévente',
    ],

    'address_form' => [
        'vous' => 'Vouvoiement',
        'tu' => 'Tutoiement',
    ],

    'cadence' => [
        'weekly' => 'Une question par semaine',
        'twice_weekly' => 'Deux questions par semaine',
        'thrice_weekly' => 'Trois questions par semaine',
        'biweekly' => 'Une question tous les quinze jours',
    ],

    'prompt_slot' => [
        'morning' => 'Matin',
        'afternoon' => 'Après-midi',
        'evening' => 'Soir',
    ],

    // À quel point la personne qui racontera est à l'aise avec un téléphone.
    // Posé à l'achat pour un proche, afin d'adapter ce qu'on lui propose
    // (T-136) : l'option téléphone est recommandée aux deux derniers.
    'tech_comfort' => [
        'daily' => 'Très à l’aise : le téléphone fait partie de son quotidien',
        'sometimes' => 'Ça dépend : les SMS oui, ouvrir un lien parfois moins',
        'rarely' => 'Peu à l’aise : il faut souvent l’aider',
        'no_smartphone' => 'Pas de smartphone',
    ],

    'channel' => [
        'sms' => 'SMS',
        'email' => 'Email',
        'both' => 'SMS et email',
        'phone_operator' => 'Téléphone (opérateur)',
    ],

    'outbound_message_status' => [
        'queued' => 'En attente d’envoi',
        'sent' => 'Accepté par l’opérateur',
        'delivered' => 'Reçu',
        'failed' => 'Échec d’envoi',
        'bounced' => 'Adresse refusée',
        'undelivered' => 'Non délivré',
    ],

    'recording_source' => [
        'browser' => 'Navigateur',
        'phone_operator' => 'Appel téléphonique',
        'phone' => 'Appel automatique',
        'upload_admin' => 'Déposé par le support',
    ],

    'upload_status' => [
        'initiated' => 'Ouvert',
        'uploading' => 'Envoi en cours',
        'completed' => 'Envoyé',
        'failed' => 'Échec',
        'aborted' => 'Abandonné',
    ],

    'client_event_name' => [
        'mic_denied' => 'Micro refusé',
        'mic_granted' => 'Micro autorisé',
        'recorder_unsupported' => 'Navigateur incapable d’enregistrer',
        'recording_started' => 'Enregistrement commencé',
        'recording_paused' => 'Enregistrement en pause',
        'recording_resumed' => 'Enregistrement repris',
        'recording_stopped' => 'Enregistrement terminé',
        'page_hidden' => 'Page quittée',
        'interrupted' => 'Enregistrement interrompu',
        'resumed_from_draft' => 'Reprise depuis le brouillon',
        'draft_discarded' => 'Brouillon abandonné',
        'soft_warning_reached' => 'Alerte de durée atteinte',
        'hard_stop_reached' => 'Arrêt à la durée maximale',
        'upload_started' => 'Envoi commencé',
        'upload_retried' => 'Envoi réessayé',
        'upload_failed' => 'Envoi échoué',
        'storage_quota_low' => 'Peu de place sur l’appareil',
        'written_answer_chosen' => 'Réponse écrite choisie',
        // Bloc 10 : quelqu'un a répondu « vous-même » à la première
        // étape du tunnel. C'est une information de marché, pas une
        // erreur de saisie.
        'self_narration_interest' => 'Intérêt pour raconter sa propre histoire',
        // T-210 : la forme choisie, mesurée avant toute autorisation.
        'camera_denied' => 'Caméra refusée',
        'camera_granted' => 'Caméra autorisée',
        'video_chosen' => 'Vidéo choisie',
        'audio_chosen' => 'Voix seule choisie',
        'first_run_started' => 'Tour de chauffe commencé',
        'first_run_done' => 'Tour de chauffe joué',
        'first_run_skipped' => 'Tour de chauffe passé',
    ],

    'share_decision' => [
        'share' => 'Partager avec les proches',
        'keep_private' => 'Garder pour moi',
        'decide_later' => 'Décider plus tard',
    ],

    'validated_via' => [
        'recording_end' => 'À la fin de l’enregistrement',
        'post_transcription' => 'Après relecture du texte',
        'mandate' => 'Par la personne mandatée',
        'phone_operator' => 'Accord oral recueilli par téléphone',
    ],

    'story_visibility' => [
        'all_family' => 'Tous les proches',
        'restricted' => 'Certains proches seulement',
        'book_only' => 'Livre uniquement',
    ],

    'answer_type' => [
        'audio' => 'Voix',
        'text' => 'Texte écrit',
        'phone' => 'Téléphone',
        'video' => 'Vidéo',
    ],

    'recording_kind' => [
        'audio' => 'Voix',
        'video' => 'Vidéo',
    ],

    'order_status' => [
        'pending' => 'En attente de paiement',
        'paid' => 'Payée',
        'refunded' => 'Remboursée',
        'partially_refunded' => 'Partiellement remboursée',
        'cancelled' => 'Annulée',
    ],

    'sku' => [
        'pilot' => 'Offre pilote',
        'core_prevente' => 'Prévente',
        'extra_copy' => 'Exemplaire supplémentaire',
        'phone_option' => 'Enregistrement par téléphone',
        'ebook' => 'Livre numérique',
    ],

    'phone_option_entry' => [
        'checkout' => 'Achetée à la commande',
        'complement' => 'Ajoutée après la commande',
        'rescue' => 'Proposée en rattrapage',
    ],

    'phone_option_status' => [
        'requested' => 'Demandée',
        'active' => 'Active',
        'cancelled' => 'Annulée',
        'refunded' => 'Remboursée',
    ],

    'post_mortem_wish' => [
        'transfer_to_family' => 'Transmettre à ma famille',
        'freeze' => 'Geler, sans rien transmettre',
        'delete' => 'Tout supprimer',
    ],

    'refusal_reason' => [
        'not_the_right_time' => 'Ce n’est pas le bon moment',
        'prefer_not_to' => 'Je préfère ne pas',
        'other' => 'Autre',
    ],

    'support_ticket_kind' => [
        'mic_denied_twice' => 'Micro refusé deux fois',
        'phone_option_requested' => 'Option téléphone demandée',
        'transcription_failed' => 'Transcription échouée',
        'withdrawal_requested' => 'Rétractation demandée',
        'refund_offer' => 'Remboursement à proposer',
        'print_order' => 'Livre à commander',
        'print_defect' => 'Défaut d’impression signalé',
        'erasure_requested' => 'Effacement demandé',
    ],

    'support_ticket_status' => [
        'open' => 'Ouvert',
        'closed' => 'Fermé',
    ],

    'reaction_type' => [
        'heart' => 'J’ai aimé',
        'thanks' => 'Merci',
    ],

    'consent_kind' => [
        'voice_recording' => 'Enregistrement de la voix',
        'transcription' => 'Transcription de l’audio',
        'ai_rendering' => 'Mise en forme du texte par une intelligence artificielle',
        'family_sharing' => 'Partage avec les proches',
        'sensitive_categories' => 'Sujets sensibles (santé, convictions, origines)',
        'phone_call_recording' => 'Enregistrement de l’appel téléphonique',
        'photo_rights' => 'Droits sur les photos déposées',
        'post_mortem_directives' => 'Directives à appliquer après le décès',
        'declared_sharing' => 'Partage de mes histoires dès qu’elles sont prêtes',
        'mandate_delegation' => 'Délégation de la validation à un proche',
        'early_service_start' => 'Démarrage immédiat du service numérique',
        'marketing_email' => 'Réception de nos nouvelles par email',
    ],

    'consent_status' => [
        'granted' => 'Accordé',
        'revoked' => 'Retiré',
    ],

    /*
     * D'où vient une action inscrite au journal d'audit. « Le support a
     * masqué une histoire » et « une commande planifiée a masqué une
     * histoire » sont deux faits différents, et un journal qui les
     * confondrait ne servirait à rien le jour où il faut répondre à une
     * famille.
     */
    'actor_context' => [
        'web' => 'Depuis le site',
        'filament' => 'Depuis l’administration',
        'cli' => 'En ligne de commande',
        'phone_operator' => 'Par un opérateur au téléphone',
        'system' => 'Automatique',
    ],

    /*
     * La forme du livrable selon la matière (PRD §10). « Chapitre fondateur »
     * n'est pas un lot de consolation : c'est un objet relié, court, qui
     * existe — et le libellé doit s'entendre ainsi.
     */
    'book_format' => [
        'book' => 'Livre',
        'booklet' => 'Livret',
        'founding_chapter' => 'Chapitre fondateur',
    ],

    'consent_channel' => [
        'web' => 'Sur le site',
        'phone' => 'Par téléphone',
        'admin' => 'Saisi par le support',
    ],

    'buyer_relation' => [
        'child' => 'Son enfant',
        'grandchild' => 'Son petit-enfant',
        'partner' => 'Son conjoint',
        'other' => 'Un autre lien',
        'self' => 'Soi-même',
    ],

    'buyer_focus' => [
        'buyer' => 'Sur la personne qui offre',
        'everyone' => 'Sur tous ses enfants',
    ],

    'grammatical_gender' => [
        'feminine' => 'Féminin',
        'masculine' => 'Masculin',
    ],

    'question_tone' => [
        'light' => 'Léger',
        'tender' => 'Tendre',
        'grave' => 'Grave',
    ],

    'question_condition' => [
        'partner' => 'A vécu en couple',
        'children' => 'A des enfants',
        'grandchildren' => 'A des petits-enfants',
        'career' => 'A exercé un métier',
        'knew_parents' => 'A connu ses parents',
        'siblings' => 'A des frères et sœurs',
        'migration' => 'A grandi ailleurs',
        'rural' => 'A grandi à la campagne',
        'about_buyer' => 'Parle de la personne qui offre',
        'buyer_is_child' => 'La personne qui offre est son enfant',
        'buyer_is_grandchild' => 'La personne qui offre est son petit-enfant',
    ],

    'sensitive_topic' => [
        'bereavement' => 'Le deuil',
        'child_loss' => 'La perte d’un enfant',
        'separation' => 'Une séparation',
        'war' => 'La guerre',
        'illness' => 'La maladie',
        'religion' => 'La religion',
        'end_of_life' => 'La fin de vie',
    ],

    'question_theme' => [
        'childhood' => 'Enfance',
        'family_origins' => 'Origines familiales',
        'youth' => 'Jeunesse',
        'work' => 'Métier',
        'love' => 'Amour',
        'places' => 'Lieux',
        'joys' => 'Joies',
        'hardships' => 'Épreuves',
        'beliefs_values' => 'Convictions et valeurs',
        'legacy' => 'Ce qui reste',
    ],

    'project_member_role' => [
        'initiator' => 'Initiateur·rice',
        'editor' => 'Éditeur·rice désigné·e',
    ],

    'validation_variant' => [
        'immediate' => 'Validation en fin d’enregistrement',
        'deferred' => 'Validation après relecture',
    ],

    'deletion_requested_by' => [
        'narrator' => 'Le narrateur·rice',
        'mandate' => 'La personne mandatée',
        'admin' => 'Le support, sur demande écrite',
    ],

    'cohort_phase' => [
        '0A' => 'Phase 0A',
        '0B' => 'Phase 0B',
        'launch' => 'Lancement',
    ],

    'token_type' => [
        'record' => 'Lien d’enregistrement',
        'listen_project' => 'Lien d’écoute du projet',
        'listen_story' => 'Lien d’écoute d’une histoire',
        'qr' => 'Page atteinte par un QR imprimé',
        'invitation' => 'Lien d’invitation',
        'action' => 'Action en un tap',
        'export' => 'Téléchargement d’un export',
        'narrator_space' => 'Espace du narrateur·rice',
        'sensitive_grant' => 'Autorisation d’un acte sensible',
    ],

    'token_issued_reason' => [
        'initial' => 'Premier envoi',
        'reissue_support' => 'Réémis par le support',
        'resend_other_channel' => 'Renvoyé par un autre canal',
        'rotation' => 'Remplacé',
    ],

    'otp_purpose' => [
        'narrator_space' => 'Ouverture de l’espace personnel',
        'sensitive_act' => 'Autorisation d’un acte sensible',
    ],

    'story_state' => [
        'proposed' => 'Proposée',
        'recorded' => 'Enregistrée',
        'transcribed' => 'Transcrite',
        'to_review' => 'À relire',
        'validated' => 'Validée',
        'shared' => 'Partagée',
        'in_book' => 'Incluse au livre',
        'hidden' => 'Masquée',
        'archived' => 'Archivée',
        'trashed' => 'Dans la corbeille',
        'deleted' => 'Supprimée',
    ],

    /*
     * Les langues et les marchés que l'interface sait servir (T-238). Une
     * locale est une langue **et** un marché : `it-CH` parle italien et
     * formate ses montants à la suisse. Le sélecteur de langue, lui,
     * n'utilise pas ces libellés : une langue se propose dans sa propre
     * langue (`Locale::nativeName()`), sans quoi personne ne se reconnaît.
     */
    'locale' => [
        'fr' => 'Français',
        'it' => 'Italien',
        'es' => 'Espagnol',
        'fr-CH' => 'Français (Suisse)',
        'it-CH' => 'Italien (Suisse)',
    ],

    'market' => [
        'FR' => 'France',
        'IT' => 'Italie',
        'ES' => 'Espagne',
        'CH' => 'Suisse',
    ],

    'currency' => [
        'EUR' => 'Euro',
        'CHF' => 'Franc suisse',
    ],

    /*
    |--------------------------------------------------------------------------
    | Le tunnel de découverte (T-240)
    |--------------------------------------------------------------------------
    |
    | Les réponses des dix questions. Elles sont à la première personne quand
    | elles sont un choix qu'on tape (« Ma mère »), et à la deuxième quand
    | elles servent de sujet à la phrase d'un écran (« votre mère »).
    |
    | Le possessif français s'accorde avec l'objet, pas avec le possesseur :
    | « ses convictions » convient à un grand-père comme à une grand-mère. On
    | s'appuie sur cette règle partout plutôt que d'écrire deux jeux de textes.
    |
    */

    /*
     * Les six teintes de couverture. Le nom se lit sous la pastille, pour
     * qui ne distingue pas les couleurs — et parce qu'une matière se nomme.
     */
    /*
     * Les libellés courts du choix de titre : ce qu'on tape, pas ce qui
     * s'imprime. La formule complète vit dans `book.title` et se voit sur la
     * couverture, en direct.
     */
    'book_title' => [
        'first_name' => 'Son prénom, seul',
        'story' => 'L’histoire de…',
        'stories' => 'Les histoires de…',
        'life' => 'La vie de…',
        'memories' => 'Les souvenirs de…',
        'custom' => 'Un titre à moi',
    ],

    'book_cover' => [
        'ivory' => 'Ivoire',
        'sand' => 'Sable',
        'forest' => 'Vert forêt',
        'terracotta' => 'Terre cuite',
        'midnight' => 'Bleu nuit',
        'plum' => 'Prune',
    ],

    'quiz_relationship' => [
        'mother' => 'Ma mère',
        'father' => 'Mon père',
        'grandmother' => 'Ma grand-mère',
        'grandfather' => 'Mon grand-père',
        'partner' => 'Mon conjoint, ma conjointe',
        'other' => 'Quelqu’un d’autre',
        'myself' => 'Pour moi — c’est mon histoire',
    ],

    'quiz_subject' => [
        'mother' => 'votre mère',
        'father' => 'votre père',
        'grandmother' => 'votre grand-mère',
        'grandfather' => 'votre grand-père',
        'partner' => 'la personne qui partage votre vie',
        'other' => 'cette personne',
        'myself' => 'vous',
    ],

    'quiz_age_band' => [
        'under_60' => 'Moins de 60 ans',
        'sixties' => 'Entre 60 et 69 ans',
        'seventies' => 'Entre 70 et 79 ans',
        'eighties' => 'Entre 80 et 89 ans',
        'ninety_plus' => '90 ans ou plus',
    ],

    'quiz_distance' => [
        'same_town' => 'Dans la même ville',
        'few_hours' => 'À une heure ou deux',
        'far_away' => 'À l’autre bout du pays',
        'abroad' => 'Dans un autre pays',
    ],

    'quiz_storyteller_style' => [
        'endless' => 'Intarissable : on ne l’arrête plus',
        'needs_nudge' => 'Il faut lancer la conversation, mais après ça vient',
        'nothing_to_tell' => '« Oh, il n’y a rien à raconter »',
        'never_tried' => 'On n’a jamais vraiment essayé',
    ],

    'quiz_occasion' => [
        'birthday' => 'Son anniversaire',
        'christmas' => 'Noël',
        'parents_day' => 'La fête des mères, ou des pères',
        'no_occasion' => 'Non, c’est juste le bon moment',
    ],

    /*
     * Les mêmes thèmes que le corpus, dits à quelqu'un qui hésite à acheter
     * plutôt qu'à quelqu'un qui administre des questions. « Son enfance »
     * plutôt que « Enfance ».
     */
    'quiz_theme' => [
        'childhood' => 'Son enfance',
        'family_origins' => 'D’où vient la famille',
        'youth' => 'Sa jeunesse, ses vingt ans',
        'work' => 'Son métier',
        'love' => 'L’amour, la rencontre, les enfants',
        'places' => 'Les lieux, les maisons, le pays quitté',
        'joys' => 'Ses joies, ses fous rires',
        'hardships' => 'Les épreuves traversées',
        'beliefs_values' => 'Ses convictions, ce qui compte à ses yeux',
        'legacy' => 'Ses conseils, ce qui doit rester',
    ],

];
