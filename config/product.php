<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Paramètres produit
|--------------------------------------------------------------------------
|
| Toutes les valeurs chiffrées du produit. La source de vérité métier reste le
| référentiel docs/dossier/05_REFERENTIEL_GLOSSAIRE_SOURCES.md ; ce fichier ne
| fait que l'exécuter. Les seuils marqués [À CONFIRMER] attendent une donnée
| réelle (devis imprimeur, décision du comité).
|
*/

return [

    // Enregistrement navigateur (décision T-27, PRD US-01, T-210 pour la vidéo)
    'recording' => [
        'soft_warning_seconds' => 600,
        'hard_stop_seconds' => 1200,
        'max_bytes' => 209_715_200,
        'segment_milliseconds' => 5_000,

        /*
         * Le tour de chauffe du tout premier lien (T-247) : quinze secondes.
         *
         * Assez pour entendre sa propre voix revenir — c'est ce qui lève la
         * peur — et assez court pour qu'on ne le prenne pas pour la réponse.
         * Au-delà d'une demi-minute, quelqu'un raconte vraiment quelque
         * chose, et lui dire ensuite « ça ne part nulle part » devient une
         * mauvaise nouvelle.
         */
        'first_run_seconds' => 15,
        'upload_part_bytes' => 5 * 1024 * 1024,
        'accepted_mimes' => [
            'audio/webm', 'audio/mp4', 'audio/ogg', 'audio/mpeg', 'audio/wav', 'audio/x-m4a',
        ],

        /*
         * La vidéo (T-210), bornée séparément parce qu'elle ne pèse pas le
         * même poids. Vingt minutes à 1,5 Mb/s font environ 225 Mo : la borne
         * à 400 Mo laisse la marge d'un conteneur bavard sans autoriser un
         * envoi qu'aucune 4G ne finira. Le débit est imposé au navigateur —
         * laissé libre, Chrome monte à 5 Mb/s et le même récit devient
         * inenvoyable depuis une maison de campagne.
         */
        'video' => [
            'max_bytes' => 419_430_400,
            'bits_per_second' => 1_500_000,
            'audio_bits_per_second' => 128_000,
            'height' => 720,
            'accepted_mimes' => [
                'video/mp4', 'video/webm', 'video/quicktime', 'video/x-matroska',
            ],
        ],
    ],

    // Durées de vie des jetons (glossaire §4, doc 04 §12)
    /*
     * Enregistrement par téléphone, sans opérateur.
     *
     * Une demi-heure au plus par appel : la narratrice ne voit pas de
     * minuteur, et couper au milieu d'une phrase serait pire qu'un long
     * fichier. Le silence n'arrête rien (`timeout="0"`) ; c'est elle qui
     * raccroche. Sous trois secondes, l'appel n'a rien dit — un « allô ? » ou
     * un raccroché après le bip — et n'en fait pas une histoire.
     */
    'phone' => [
        'max_seconds' => (int) env('PHONE_MAX_SECONDS', 1800),
        'min_answer_seconds' => 3,
    ],

    'tokens' => [
        'record_days' => 30,
        /*
         * Vingt-sept mois : la fenêtre la plus longue que l'offre peut
         * ouvrir (24 mois de collecte au rythme quinzomadaire, plus les trois
         * de finalisation — R-2, v3.0).
         *
         * Douze mois suffisaient tant que la collecte en durait douze. Depuis
         * que la durée suit le rythme, un lien d'écoute délivré au premier
         * mois d'un projet lent expirait en pleine collecte : le proche
         * perdait l'accès aux histoires pendant qu'elles arrivaient encore.
         * Un lien qui survit au projet ne coûte rien — il reste révocable et
         * borné à ce projet ; un lien qui meurt avant lui casse la promesse.
         */
        'listen_project_months' => 27,
        'listen_story_days' => 90,
        'invitation_days' => 30,
        'action_days' => 14,
        'export_days' => 7,
        'narrator_space_days' => 30,
        'sensitive_grant_minutes' => 15,
    ],

    // Codes à usage unique (doc 04 §12)
    'otp' => [
        'length' => 6,
        'ttl_minutes' => 10,
        'max_attempts' => 5,
        'lockout_minutes' => 15,
        'max_challenges_per_hour' => 3,
    ],

    // Moteur de complétion (annexe C de la roadmap, PRD §5.3)
    'engine' => [
        'tick_cron' => '7 * * * *',
        'invitation_reminder_days' => [7, 14],
        'link_not_opened_days' => 3,
        'recording_abandoned_days' => 2,
        'recorded_not_validated_days' => 4,
        'recorded_not_validated_max_reminders' => 2,
        'validated_not_listened_days' => 5,
        'no_reaction_story_count' => 3,
        'react_suggestion_min_interval_days' => 30,
        'silence_light_question_days' => 10,
        // Au-delà, changer de question n'aide plus : la pile de questions
        // sans réponse se lit comme une insistance (T-242).
        'silence_light_question_max_pending' => 1,
        'silence_alert_days' => 21,
        'silence_alert_min_interval_days' => 30,
        'declining_window_weeks' => 4,
        'declining_offer_min_interval_weeks' => 8,
        'initiator_max_requests_per_month' => 4,
        // La question promise, et au plus une relance (T-242).
        'narrator_max_messages_per_week' => 2,
    ],

    // Book-ready : critères de production, jamais un compte d'histoires (R-6)
    'book_ready' => [
        'min_words' => 12_000,
        'min_audio_minutes' => 90,
        'min_pages' => 60,
        'min_themes' => 5,
        'words_per_page' => 280,
    ],

    // Livre imprimé (bloc 13)
    'book' => [
        // 16 × 24 cm, arrêté le 2026-09-06 (T-179). Un format standard, imprimé
        // partout — POD comme traditionnel — et un cran plus grand que le
        // format roman : à pagination égale, le corps de texte respire, ce qui
        // compte pour des lecteurs de quatre-vingts ans. Le placeholder
        // 200 × 250 était non standard et n'aurait été fait par personne.
        'trim_size_mm' => [160, 240],
        'booklet_min_words' => 3_000,
        'booklet_min_audio_minutes' => 25,
    ],

    // Offre et durées (R-2)
    'offer' => [
        'pilot_weeks' => 12,

        /*
         * Ce que l'offre cœur vend : **52 questions**, pas douze mois (R-2,
         * v3.0). Le rythme choisi par le narrateur décide du temps qu'elles
         * prennent — un an à une par semaine, six mois à deux, quatre mois à
         * trois, deux ans tous les quinze jours.
         *
         * « 12 mois de collecte » donnait un contenu différent selon le
         * rythme, au même prix : 26 histoires pour l'un, 104 pour l'autre.
         * Le nombre de questions est ce que la famille achète, et c'est lui
         * qui ne bouge pas.
         */
        'core_questions' => 52,
        'finalization_months' => 3,
    ],

    // Histoires : fenêtre de restauration de la corbeille (R-4)
    'stories' => [
        'trash_retention_days' => 30,
    ],

    // Écoute famille (PRD §7, H2)
    'family' => [
        'listen_threshold_seconds' => 30,
        'comment_max_chars' => 280,
    ],

    // Créneaux d'envoi (décision T-28)
    'schedule' => [
        'gift_hour' => 9,
        'slots' => ['morning' => 9, 'afternoon' => 14, 'evening' => 18],
    ],

    // SMS : pays acceptant un expéditeur alphanumérique (bloc 05)
    'sms' => [
        'alphanumeric_countries' => ['FR', 'BE', 'CH', 'LU'],
    ],

    // Pilote et option téléphone (R-12 D-9)
    /*
     * Repli des réglages du pilote : la base (`PilotSettings`) devient la
     * source de vérité dès le premier enregistrement dans l'administration.
     * Les prix sont en **centimes entiers** — un prix en flottant finit par
     * produire 48,99 € au lieu de 49 €, et on ne s'en aperçoit qu'à la
     * première facture.
     */
    'pilot' => [
        'phone_option_cap' => 10,
        'phone_option_price_cents' => 2_500,
        'pilot_price_cents' => 8_900,
        'prevente_prices_cents' => [9_900, 12_900],
        // `[À CONFIRMER devis 0A]` : tant que l'imprimeur est inconnu, ce
        // prix est un placeholder, et aucune promesse de délai ne l'accompagne.
        'extra_copy_price_cents' => 4_500,
        // Le livre numérique : prix, et prix barré affiché à côté (T-137).
        'ebook_price_cents' => 2_500,
        'ebook_regular_price_cents' => 4_500,
        'gift_send_hour' => 9,
        'target_stories' => [10, 15],
        // La réduction de bienvenue de la page d'accueil (T-141), en pour
        // cent de la commande. Le coupon Stripe `STRIPE_COUPON_WELCOME` porte
        // le même pourcentage : c'est lui qui s'applique au paiement.
        'welcome_offer_discount_percent' => 10,
    ],

    // Binaires média (bloc 04 pour la concaténation, bloc 06 pour la durée)
    'media' => [
        'ffmpeg' => env('FFMPEG_BINARIES', '/usr/bin/ffmpeg'),
        'ffprobe' => env('FFPROBE_BINARIES', '/usr/bin/ffprobe'),
    ],

    // Sécurité : origines autorisées par la politique de contenu à servir
    // des médias. R2 en production, MinIO en local ; complété au bloc 04.
    'security' => [
        /*
         * Le second facteur du panneau d'administration.
         *
         * Exigé partout, et **ignoré en production** : là-bas il est vrai quoi
         * qu'on écrive dans l'environnement. Ce que la clé permet, c'est de
         * l'éteindre sur un décor local dont le mot de passe est le mot
         * « password » — où il ne protège rien et où il a arrêté net deux
         * vérifications humaines (T-189).
         */
        'admin_2fa' => (bool) env('ADMIN_2FA', true),

        /*
         * Bornes des routes à jeton. Celle par **jeton** protège du
         * balayage : c'est elle qui compte, et elle ne bouge pas. Celle par
         * **IP** protège l'infrastructure, mais elle punit le partage de
         * connexion — une maison de retraite, une famille derrière un seul
         * routeur, une suite de tests bout en bout. Elle est donc réglable,
         * et large hors production (décision T-79).
         */
        'rate_limits' => [
            'tokens_per_token' => (int) env('THROTTLE_TOKENS_PER_TOKEN', 20),
            'tokens_per_ip' => (int) env('THROTTLE_TOKENS_PER_IP', 60),
        ],

        // L'origine que le **navigateur** contacte, et non celle que contacte
        // le serveur : c'est vers l'endpoint public que partent les envois
        // présignés, et une politique qui l'ignore les bloque en silence.
        'media_hosts' => array_values(array_unique(array_filter([
            env('R2_PUBLIC_ENDPOINT', env('R2_ENDPOINT')),
            env('R2_ENDPOINT'),
            env('AWS_ENDPOINT'),
        ]))),
    ],

    // Comptes semés en local et en test (jamais en production)
    'seeding' => [
        'admin_email' => env('ADMIN_EMAIL', 'admin@example.test'),
        'admin_password' => env('ADMIN_PASSWORD', 'password'),
    ],

    /*
     * L'extrait écoutable de la page d'accueil (T-149).
     *
     * Le chemin est relatif à `public/`, et l'absence du fichier n'est pas une
     * erreur : la carte du héros retombe alors sur sa frise décorative. C'est
     * ce qui permet de déployer la page avant l'audio, et de retirer l'audio
     * sans toucher au gabarit.
     *
     * La voix de l'extrait est générée. `hero_sample_disclosed` décide si la
     * carte le dit : la mention a été retirée le 5 septembre 2026 sur décision
     * du fondateur. La repasser à `true` la fait réapparaître, et rien d'autre
     * ne bouge.
     */
    'landing' => [
        'hero_sample' => 'audio/landing/hero.mp3',
        'hero_sample_disclosed' => false,

        /*
         * Les preuves de la variante de structure `/lp/histoire` (T-219).
         *
         * Cinq collections, **vides tant que la preuve n'existe pas**. Une
         * collection vide n'affiche pas un emplacement en attente : elle
         * active le repli rédigé de sa section, qui montre le produit au lieu
         * de citer un client. C'est le seul mécanisme qui empêche la page de
         * ressembler au concurrent qu'elle imite : chez lui, ces sections
         * portent une émission de télévision, des logos de presse et des
         * dizaines d'avis ; chez nous, elles ne portent rien de tout cela
         * parce que rien de tout cela n'existe encore.
         *
         * Ce qu'une entrée doit contenir pour être légitime : une source, une
         * autorisation de diffusion et une attribution validée. Une vidéo
         * ajoute une URL de média réelle et son image d'attente. Ne jamais
         * remplir ces listes avec un contenu écrit ici : ce serait un faux
         * témoignage, et la page le présenterait comme un vrai.
         *
         * `press` : ['name' => …, 'quote' => …, 'url' => …]
         * `quotes` : ['text' => …, 'author' => …, 'source' => …]
         * `reviews` : ['text' => …, 'author' => …, 'source' => …, 'date' => …]
         * `videos` : ['title' => …, 'author' => …, 'src' => …, 'poster' => …, 'duration' => …]
         * `stories` : ['title' => …, 'body' => …, 'author' => …, 'photo' => …]
         */
        'structure' => [
            'id' => 'narrae-structure-v1',
            'press' => [],
            'quotes' => [],
            'reviews' => [],
            'videos' => [],
            'stories' => [],
        ],
    ],

    // Photos (bloc 12)
    'photos' => [
        'max_bytes' => 20 * 1024 * 1024,
        'print_ready_min_shortest_side' => 1_200,
        'caption_max_chars' => 200,
    ],
];
