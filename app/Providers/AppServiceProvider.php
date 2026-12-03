<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\FamilyMember;
use App\Models\Narrator;
use App\Models\Project;
use App\Models\Story;
use App\Models\User;
use App\Services\Analytics\Analytics;
use App\Services\Analytics\LogAnalytics;
use App\Services\Analytics\PostHogAnalytics;
use App\Services\Antivirus\ClamavScanner;
use App\Services\Antivirus\FakeScanner;
use App\Services\Antivirus\NullScanner;
use App\Services\Antivirus\Scanner;
use App\Services\Llm\AnthropicMessages;
use App\Services\Llm\ClaudeStoryRenderer;
use App\Services\Llm\FakeStoryRenderer;
use App\Services\Llm\SdkAnthropicMessages;
use App\Services\Llm\StoryRenderer;
use App\Services\Payments\CheckoutSessions;
use App\Services\Payments\FakeCheckoutSessions;
use App\Services\Payments\FakeRefunds;
use App\Services\Payments\Refunds;
use App\Services\Payments\StripeCheckoutSessions;
use App\Services\Payments\StripeRefunds;
use App\Services\Pdf\BrowsershotHtmlToPdf;
use App\Services\Pdf\FakeHtmlToPdf;
use App\Services\Pdf\HtmlToPdf;
use App\Services\Print\ManualPrintProvider;
use App\Services\Print\PrintProvider;
use App\Services\Sms\AllowlistSmsSender;
use App\Services\Sms\FakeSmsSender;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use App\Services\Sms\TwilioSmsSender;
use App\Services\Storage\FakeMediaStorage;
use App\Services\Storage\MediaStorage;
use App\Services\Storage\S3MediaStorage;
use App\Services\Transcription\DeepgramProvider;
use App\Services\Transcription\FakeTranscriptionProvider;
use App\Services\Transcription\GladiaProvider;
use App\Services\Transcription\TranscriptionProvider;
use App\Services\Voice\TwilioVoiceRecordings;
use App\Services\Voice\VoiceRecordings;
use App\Support\Brand;
use App\Support\LocalizedRoutes;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use InvalidArgumentException;
use Laravel\Pennant\Feature;
use RuntimeException;
use Twilio\Rest\Client as TwilioClient;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // La vue racine d'Inertia porte la marque : variables CSS, titre,
        // favicon. Éditables dans l'administration, appliquées sans build.
        View::composer('app', function (ViewContract $view): void {
            $view->with([
                'brandCss' => Brand::cssVariables(),
                'brandName' => Brand::nameSafe(),
                'brandShortName' => Brand::shortName(),
                'brandFavicon' => Brand::faviconUrl(),
            ]);
        });

        self::guardWebhookSecret();

        $this->configureDefaults();

        /*
         * Les écouteurs de `app/Listeners` sont découverts par Laravel d'après
         * le type de leur paramètre : les enregistrer ici en plus les faisait
         * tourner **deux fois**, ce qui émettait deux jetons pour une seule
         * demande de nouveau lien.
         *
         * Écouteurs actifs et leur événement :
         *  - RevokeRecordTokensOnValidation      ← Spatie StateChanged
         *  - SendNewLinkRequestedAlerts          ← App\Events\NewLinkRequested
         *  - ApplyShareDecisionOnTranscriptionReady ← App\Events\TranscriptionReady
         *  - FulfillOrderOnStripeWebhook         ← Cashier WebhookReceived
 *  - LogSsrRenderFailure                 ← Inertia SsrRenderFailed
         */

        // Les drapeaux de `app/Features` sont découverts par leur classe :
        // `Feature::for($project)->value(ValidationVariant::class)` suffit,
        // sans définition à recopier ici.
        Feature::discover();

        // Derrière un tunnel ou un proxy (cloudflared en test, l'hébergeur en
        // production), la requête arrive en HTTP alors que la page est servie
        // en HTTPS. Sans cela, les scripts sont écrits en `http://` et le
        // navigateur les refuse : page blanche sur le téléphone (T-139).
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        $this->configureRateLimiters();
        $this->configureSmsSender();
        $this->configureVoiceRecordings();
        $this->configureMediaStorage();
        $this->configureBook();
        $this->configureTranscription();
        $this->configureStoryRenderer();
        $this->configureAnalytics();
        $this->configurePayments();
        $this->configureAntivirus();
        $this->configureSsr();
        $this->configureAssetPriorities();
    }

    /**
     * Le JavaScript passe derrière ce qui s'affiche.
     *
     * Le navigateur télécharge en même temps la feuille de style, les polices,
     * l'image du héros et une vingtaine de modules JavaScript — dont React et
     * Inertia, 104 Ko compressés — que la vue racine lui demande de précharger.
     * Tous partent en priorité haute, et sur un téléphone à 1,6 Mbit/s ils se
     * partagent le débit : l'image d'attente du héros, élément le plus grand de
     * l'écran, arrivait 2 s après le HTML (mesuré le 8 septembre 2026).
     *
     * Le texte de la page est rendu par le serveur ; le JavaScript n'apporte
     * que l'interactivité. Il peut donc attendre que le visible soit là : une
     * priorité basse sur ses balises laisse la bande passante à la feuille de
     * style — dont le préchargement garde sa priorité, elle bloque le rendu —
     * et à l'image.
     */
    private function configureAssetPriorities(): void
    {
        Vite::useScriptTagAttributes(['fetchpriority' => 'low']);
        Vite::usePreloadTagAttributes(
            fn (string $src, string $url): array => str_ends_with($url, '.css') ? [] : ['fetchpriority' => 'low'],
        );
    }

    /**
     * Le rendu serveur ne sert que les pages qu'un robot lit.
     *
     * Le tunnel, les espaces à jeton et l'administration n'ont rien à donner à
     * un moteur, et une divergence d'hydratation y coûterait plus qu'elle ne
     * rapporte : la date du tunnel se calcule à l'heure du serveur,
     * l'enregistreur parle au navigateur. La liste est celle du plan de site,
     * plus le témoin, qui sert la même page que l'accueil.
     */
    private function configureSsr(): void
    {
        // La condition remplace le drapeau de configuration au lieu de s'y
        // ajouter : sans le relire ici, une suite de tests tenterait une
        // connexion vers le renderer à chaque page publique (T-107).
        // La liste est construite **dans** la fermeture : `boot()` s'exécute
        // avant l'enregistrement des routes, et `LocalizedRoutes::paths()`
        // les interroge. Toutes les langues y figurent — une entrée par page
        // et par langue, au format de `Request::is()`.
        Inertia::disableSsr(fn (): bool => ! config('inertia.ssr.enabled')
            || ! request()->is([...LocalizedRoutes::paths(), 'lp/temoin']));
    }

    /**
     * Le paiement passe par un port : le SDK de Stripe a son propre transport,
     * que `Http::preventStrayRequests()` n'atteint pas, et aucun test ne doit
     * pouvoir appeler le réseau (T-105).
     */
    private function configurePayments(): void
    {
        $this->app->singleton(CheckoutSessions::class, fn (): CheckoutSessions => match (
            (string) config('services.stripe.driver')
        ) {
            'fake' => new FakeCheckoutSessions,
            default => new StripeCheckoutSessions,
        });

        // Le remboursement passe par le même portillon, et c'est là que
        // l'enjeu est le plus grand : sans port, un test qui aurait oublié un
        // doublon aurait pu rembourser un vrai paiement.
        $this->app->singleton(Refunds::class, fn (): Refunds => match (
            (string) config('services.stripe.driver')
        ) {
            'fake' => new FakeRefunds,
            default => new StripeRefunds,
        });
    }

    /**
     * Le contrôle antivirus passe par un port (bloc 12).
     *
     * ClamAV parle un protocole de socket que rien dans Laravel
     * n'intercepte : un test qui aurait oublié un doublon aurait attendu une
     * connexion pendant trente secondes avant d'échouer sans dire pourquoi.
     * Et le démon n'existe pas en intégration continue.
     *
     * Un scanner inconnu **lève** plutôt que de rendre « propre » : échouer
     * fort vaut mieux qu'un antivirus qui fait semblant.
     *
     * Trois drivers et non deux depuis D-12 : `off` débranche le contrôle,
     * explicitement et en le journalisant. Il existe parce que `fake` aurait
     * fait le même travail en mentant — il prétend reconnaître l'EICAR — et
     * qu'un écart assumé doit se lire dans le nom qu'on lui donne (T-216).
     */
    private function configureAntivirus(): void
    {
        $this->app->singleton(Scanner::class, function (): Scanner {
            $driver = (string) config('services.antivirus.scanner');

            return match ($driver) {
                'clamav' => new ClamavScanner,
                'fake' => new FakeScanner,
                'off' => new NullScanner,
                default => throw new InvalidArgumentException(
                    "Scanner antivirus inconnu : {$driver}. Attendu `clamav`, `fake` ou `off`.",
                ),
            };
        });
    }

    /**
     * Les mesures partent dans le journal jusqu'au bloc 15, où PostHog prend
     * le relais. L'interface existe dès maintenant pour que les événements de
     * la chaîne H2 soient émis **pendant** qu'on écrit le code qui les
     * produit, et non ajoutés après coup aux mauvais endroits.
     */
    private function configureAnalytics(): void
    {
        $this->app->singleton(Analytics::class, function (): Analytics {
            $driver = (string) config('services.posthog.driver');

            return match ($driver) {
                'posthog' => new PostHogAnalytics,
                'log' => new LogAnalytics,
                default => throw new RuntimeException("Unknown analytics driver [{$driver}]."),
            };
        });
    }

    /**
     * Limiteurs des routes par jeton et des codes à usage unique.
     *
     * Les clés ne contiennent jamais un jeton en clair : un magasin de cache
     * n'est pas un endroit où l'on dépose des liens porteurs. On y met leur
     * empreinte.
     */
    private function configureRateLimiters(): void
    {
        /*
         * Deux bornes, deux rôles. Celle par **jeton** protège du balayage :
         * vingt requêtes par minute suffisent à une personne qui lit, et pas
         * à un script qui essaie des liens. Celle par **IP** protège
         * l'infrastructure, et c'est celle qui punit le partage de connexion
         * — une maison de retraite, une famille derrière un routeur. Elle est
         * donc réglable, et desserrée hors production, où la suite bout en
         * bout concentre trente navigateurs sur une seule adresse (T-79).
         */
        RateLimiter::for('tokens', fn (Request $request): array => [
            Limit::perMinute(self::tokensPerIp())->by('ip:'.$request->ip()),
            Limit::perMinute(
                (int) config('product.security.rate_limits.tokens_per_token'),
            )->by('token:'.self::tokenFingerprint($request)),
        ]);

        RateLimiter::for('otp-request', fn (Request $request): Limit => Limit::perHour(
            (int) config('product.otp.max_challenges_per_hour', 3),
        )->by('otp-request:'.self::tokenFingerprint($request)));

        RateLimiter::for('otp-verify', fn (Request $request): Limit => Limit::perMinute(10)
            ->by('otp-verify:'.self::tokenFingerprint($request)));

        // Une demande de nouveau lien par heure : au-delà, c'est du bruit pour
        // le support et une gêne pour l'Initiateur·rice.
        RateLimiter::for('new-link', fn (Request $request): Limit => Limit::perHour(1)
            ->by('new-link:'.self::tokenFingerprint($request)));

        /*
         * Entrée de l'espace narrateur (bloc 07). Le limiteur des codes ne
         * convient pas ici : sans jeton dans l'URL, il retomberait sur l'IP
         * seule, et trois demandes par heure et par IP enfermeraient dehors
         * toute une maison de retraite dès le deuxième résident.
         *
         * On borne donc d'abord sur la **coordonnée demandée**, qui est le
         * vrai sujet — trois codes par heure pour un même numéro — puis, plus
         * largement, sur l'IP, pour qu'une rotation d'identifiants ne serve
         * pas d'annuaire.
         */
        RateLimiter::for('space-access', fn (Request $request): array => [
            Limit::perHour(3)->by('space-access:'.self::identifierFingerprint($request)),
            Limit::perHour(20)->by('space-access-ip:'.$request->ip()),
        ]);

        RateLimiter::for('space-verify', fn (Request $request): array => [
            Limit::perMinute(10)->by('space-verify:'.self::identifierFingerprint($request)),
            Limit::perMinute(30)->by('space-verify-ip:'.$request->ip()),
        ]);

        // Les événements du navigateur sont nombreux par nature : une séance
        // agitée en produit plusieurs dizaines. Ce limiteur remplace
        // `tokens` sur cette seule route — les 20 requêtes/minute/jeton qui
        // protègent les pages y seraient trop strictes — et reprend une borne
        // par IP pour ne pas ouvrir un dépotoir.
        RateLimiter::for('client-events', fn (Request $request): array => [
            Limit::perMinute(240)->by('ip:'.$request->ip()),
            Limit::perMinute(120)->by('client-events:'.self::tokenFingerprint($request)),
        ]);

        /*
         * La fenêtre de bienvenue (T-141) : trois demandes par heure pour une
         * même adresse, et une borne par IP desserrée hors production, comme
         * pour les jetons. Une liste d'adresses est une cible, et un
         * formulaire public sans borne est un service d'envoi gratuit.
         */
        RateLimiter::for('welcome-offer', fn (Request $request): array => [
            Limit::perHour(3)->by('welcome-offer:'.self::emailFingerprint($request)),
            Limit::perHour(app()->isProduction() ? 10 : 100)->by('welcome-offer-ip:'.$request->ip()),
        ]);

        // Un code à huit signes ne se devine pas à dix essais par minute.
        RateLimiter::for('discount-code', fn (Request $request): Limit => Limit::perMinute(10)
            ->by('discount-code:'.$request->ip()));
    }

    /**
     * Empreinte de l'adresse saisie : on borne sur la personne demandée sans
     * déposer une adresse dans un magasin de cache.
     */
    private static function emailFingerprint(Request $request): string
    {
        $email = $request->input('email');

        return hash('sha256', is_string($email) ? mb_strtolower(trim($email)) : '');
    }

    /**
     * La borne par IP telle qu'elle s'applique ici.
     *
     * Hors production, le facteur dix : l'adresse est partagée par tout ce
     * qui tourne sur la machine, et une borne qui coupe la suite de tests ne
     * mesure rien d'utile. La borne par jeton, elle, reste identique
     * partout : c'est elle qui protège réellement les liens.
     */
    private static function tokensPerIp(): int
    {
        $configured = (int) config('product.security.rate_limits.tokens_per_ip');

        return app()->isProduction() ? $configured : $configured * 10;
    }

    /**
     * Empreinte de la coordonnée saisie : on borne sur le sujet demandé, sans
     * déposer un numéro de téléphone dans un magasin de cache.
     */
    private static function identifierFingerprint(Request $request): string
    {
        $identifier = $request->input('identifier');

        return hash('sha256', is_string($identifier) ? mb_strtolower(trim($identifier)) : '');
    }

    private static function tokenFingerprint(Request $request): string
    {
        $token = $request->route('token');

        return is_string($token) ? hash('sha256', $token) : 'anonymous:'.$request->ip();
    }

    /**
     * En production, un double ne se substitue pas au vrai fournisseur.
     *
     * `ASR_PROVIDER` et `LLM_PROVIDER` retombent sur `fake` quand la variable
     * manque, et rien ne le disait : en production, la chaîne fonctionnait
     * — elle produisait simplement du faux. Un texte dérivé d'un identifiant
     * de base, relu par une famille comme la parole de son parent, validé,
     * imprimé (T-208).
     *
     * La garde vit **ici**, dans la fabrique, et non au démarrage : la leçon
     * de T-206 est qu'une précaution ne doit pas transformer une variable
     * manquante en panne du site. Le conteneur ne résout ces liaisons que
     * lorsqu'un travail de transcription ou de rendu s'exécute. Le travail
     * échoue donc, bruyamment, dans `failed_jobs` — la boutique continue de
     * vendre, l'enregistrement reste intact, et **aucun texte fabriqué n'est
     * écrit**. Le danger est dans le chemin du travail ; la garde y est.
     */
    private static function doubleDeTranscription(): FakeTranscriptionProvider
    {
        self::refuseLeDoubleEnProduction(
            'ASR_PROVIDER',
            'un texte dérivé de l’identifiant de l’enregistrement serait présenté à une famille comme la parole de son parent',
        );

        return new FakeTranscriptionProvider;
    }

    private static function doubleDeMiseAuPropre(): FakeStoryRenderer
    {
        self::refuseLeDoubleEnProduction(
            'LLM_PROVIDER',
            'la mise au propre rendrait une ponctuation naïve au lieu du texte lisible promis',
        );

        return new FakeStoryRenderer;
    }

    private static function refuseLeDoubleEnProduction(string $variable, string $consequence): void
    {
        if (! app()->isProduction()) {
            return;
        }

        throw new RuntimeException(
            "Le fournisseur simulé est interdit en production : posez {$variable}. Sans quoi, {$consequence}."
        );
    }

    /**
     * Transcription : Gladia par défaut (hébergement UE, T-07), Deepgram en
     * second adaptateur et point de comparaison du banc d'essai, `fake` dans
     * la suite de tests. Un fournisseur inconnu lève.
     */
    private function configureTranscription(): void
    {
        $this->app->singleton(TranscriptionProvider::class, function (): TranscriptionProvider {
            $provider = (string) config('services.asr.provider');

            return match ($provider) {
                'fake' => self::doubleDeTranscription(),
                'gladia' => new GladiaProvider($this->app->make(HttpFactory::class), (string) config('services.asr.gladia_key')),
                'deepgram' => new DeepgramProvider($this->app->make(HttpFactory::class), (string) config('services.asr.deepgram_key')),
                default => throw new RuntimeException("Unknown ASR provider [{$provider}]."),
            };
        });
    }

    /**
     * Mise au propre : Claude, ou une version simulée dans les tests.
     */
    private function configureStoryRenderer(): void
    {
        $this->app->singleton(AnthropicMessages::class, SdkAnthropicMessages::class);

        $this->app->singleton(StoryRenderer::class, function (): StoryRenderer {
            $provider = (string) config('services.anthropic.provider');

            return match ($provider) {
                'fake' => self::doubleDeMiseAuPropre(),
                'claude' => new ClaudeStoryRenderer($this->app->make(AnthropicMessages::class)),
                default => throw new RuntimeException("Unknown LLM provider [{$provider}]."),
            };
        });
    }

    /**
     * Stockage des médias : R2 en local comme en production (MinIO émule R2),
     * en mémoire dans la suite de tests, qui n'appelle jamais le réseau.
     *
     * Le pilote est lu dans la configuration et non déduit de
     * l'environnement : en intégration continue, l'application servie au bout
     * en bout tourne avec `APP_ENV=testing`, et une liaison fondée sur
     * `runningUnitTests()` lui donnait un stockage en mémoire.
     */
    /**
     * Le rendu du BAT et l'impression (bloc 13).
     *
     * `HtmlToPdf` se choisit par une clé de configuration et **jamais** par
     * l'environnement (leçon T-61) : un rendu déduit finit par être le faux
     * en production, et une famille recevrait un PDF d'une page blanche.
     *
     * `PrintProvider` n'a qu'une implémentation, manuelle, et c'est la
     * décision §9 du bloc 13 : l'imprimeur n'est pas choisi, le devis n'est
     * pas fait, et une dizaine de familles ne justifie pas une intégration.
     */
    private function configureBook(): void
    {
        $this->app->singleton(HtmlToPdf::class, function (): HtmlToPdf {
            $driver = (string) config('services.browsershot.driver');

            return match ($driver) {
                'fake' => new FakeHtmlToPdf,
                'browsershot' => new BrowsershotHtmlToPdf,
                default => throw new RuntimeException("Unknown pdf driver [{$driver}]."),
            };
        });

        $this->app->bind(PrintProvider::class, ManualPrintProvider::class);
    }

    private function configureMediaStorage(): void
    {
        $this->app->singleton(MediaStorage::class, function (): MediaStorage {
            $driver = (string) config('services.media.driver');

            return match ($driver) {
                'fake' => new FakeMediaStorage,
                's3' => new S3MediaStorage,
                default => throw new RuntimeException("Unknown media storage driver [{$driver}]."),
            };
        });
    }

    /**
     * `fake` en test, `log` en local, Twilio au bloc 05.
     *
     * Un fournisseur inconnu lève : un repli silencieux vers le journal
     * enverrait les codes dans `storage/logs` au lieu de les envoyer aux
     * narrateurs, sans que personne s'en aperçoive.
     */
    /**
     * Les enregistrements d'appel chez Twilio. Les tests y substituent
     * `FakeVoiceRecordings` ; aucun ne doit atteindre le réseau.
     */
    private function configureVoiceRecordings(): void
    {
        $this->app->singleton(VoiceRecordings::class, fn (): VoiceRecordings => new TwilioVoiceRecordings(
            (string) config('services.twilio.sid'),
            (string) config('services.twilio.token'),
        ));
    }

    private function configureSmsSender(): void
    {
        $this->app->singleton(SmsSender::class, function (): SmsSender {
            $provider = (string) config('services.sms.provider');

            $sender = match ($provider) {
                'fake' => new FakeSmsSender,
                'log' => new LogSmsSender,
                'twilio' => new TwilioSmsSender(
                    new TwilioClient(
                        (string) config('services.twilio.sid'),
                        (string) config('services.twilio.token'),
                    ),
                    route('webhooks.twilio.status'),
                ),
                default => throw new RuntimeException("Unknown SMS provider [{$provider}]."),
            };

            // Hors production, un vrai fournisseur passe par la liste blanche.
            // Le décor sème des mobiles français **plausibles** : un
            // `engine:tick` sur un `.env` branché sur Twilio écrirait à des
            // inconnus, et un SMS ne se décommande pas (T-174).
            if ($provider === 'twilio' && ! app()->isProduction()) {
                return new AllowlistSmsSender($sender, self::smsAllowlist());
            }

            return $sender;
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    /**
     * Les numéros autorisés à recevoir un vrai SMS hors production.
     *
     * Vide par défaut, et c'est le point : rien ne part tant qu'on n'a pas
     * nommé les numéros de l'équipe.
     *
     * @return list<string>
     */
    private static function smsAllowlist(): array
    {
        $brut = (string) config('services.sms.allowlist');

        return array_values(array_filter(array_map(
            trim(...),
            explode(',', $brut),
        ), fn (string $numero): bool => $numero !== ''));
    }

    /**
     * En production, l'endpoint de paiement n'est jamais ouvert.
     *
     * Cashier n'installe `VerifyWebhookSignature` **que si un secret est
     * configuré** (`WebhookController::__construct`). Un secret vide ne
     * dégrade donc pas la vérification : il la supprime. N'importe qui
     * connaissant l'adresse pourrait forger un `checkout.session.completed`,
     * faire naître une commande payée et un projet, et déclencher une
     * invitation vers un numéro de son choix.
     *
     * Le runbook le disait en prose. La prose ne défend rien : une variable
     * oubliée dans l'environnement de production passerait inaperçue, puisque
     * tout continuerait de fonctionner. On échoue donc au démarrage, au moment
     * du déploiement, là où la faute se corrige en une ligne (T-171).
     *
     * Hors production, le secret reste facultatif : `stripe listen` en fournit
     * un qui change de session en session, et l'exiger rendrait l'application
     * indémarrable pour qui ne travaille pas sur le paiement.
     */
    public static function guardWebhookSecret(): void
    {
        if (! app()->isProduction()) {
            return;
        }

        if ((string) config('cashier.webhook.secret') !== '') {
            return;
        }

        throw new RuntimeException(
            'STRIPE_WEBHOOK_SECRET est vide : sans lui, Cashier n’installe pas la vérification '
            .'de signature et l’endpoint de paiement accepte n’importe quel appel. Le secret se '
            .'prend dans le tableau de bord Stripe, sur l’endpoint (Développeurs → Webhooks).'
        );
    }

    /**
     * Refuser de **sauvegarder** en production sans mot de passe d'archive.
     *
     * La première version refusait de **démarrer**, par symétrie avec le
     * secret Stripe (T-171). C'était disproportionné, et dangereux sur un
     * site qui vend : sans le secret Stripe, l'endpoint de paiement est
     * forgeable — la boutique doit s'arrêter. Sans mot de passe d'archive,
     * le site fonctionne parfaitement ; c'est la sauvegarde de la nuit qui
     * partirait en clair. Faire tomber une boutique en production pour une
     * variable qui ne concerne qu'un travail nocturne, c'est transformer une
     * précaution en panne (T-206).
     *
     * La garde vit donc dans la commande de sauvegarde : l'archive ne part
     * pas, l'alerte part, et le site continue de vendre.
     *
     * Hors production, l'archive peut rester en clair : le décor ne contient
     * que des récits inventés par un seeder.
     */
    public static function guardBackupPassword(): void
    {
        if (! app()->isProduction()) {
            return;
        }

        if ((string) config('backup.backup.password') !== '') {
            return;
        }

        throw new RuntimeException(
            'BACKUP_ARCHIVE_PASSWORD est vide : la sauvegarde déposerait une archive **en '
            .'clair** contenant la base entière — récits, consentements, journal d’audit — sur '
            .'le stockage objet. Posez une phrase longue et rangez-la dans le gestionnaire de '
            .'secrets : sans elle, aucune archive ne se restaure.'
        );
    }

    protected function configureDefaults(): void
    {
        /*
         * `{project}` est toujours un `Project`, et pas une chaîne.
         *
         * La liaison implicite de Laravel se déclenche sur la **signature**
         * de l'action ; or les contrôleurs de l'espace résolvent leur projet
         * par `InitiatorProject` et n'en type-hintent aucun. Le paramètre
         * restait donc une chaîne, `can:view,project` autorisait contre un
         * nom de classe au lieu d'un modèle, et **toutes** les pages
         * répondaient 403.
         *
         * La liaison explicite vaut mieux que vingt signatures modifiées :
         * elle tient en une ligne, elle vaut pour les routes à venir, et
         * elle ne dépend pas de ce qu'un contrôleur pense demander.
         */
        Route::model('project', Project::class);

        // Les relations polymorphes stockent un alias court et stable plutôt
        // qu'un nom de classe : renommer une classe ne réécrit pas la base.
        Relation::morphMap([
            'user' => User::class,
            'project' => Project::class,
            'narrator' => Narrator::class,
            'family_member' => FamilyMember::class,
            'story' => Story::class,
        ]);

        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
