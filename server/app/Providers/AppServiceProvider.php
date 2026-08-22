<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\BlogPost;
use App\Models\Metafield;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Observers\BlogPostObserver;
use App\Observers\MediaObserver;
use App\Observers\MetafieldObserver;
use App\Services\PushNotificationService;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passkeys\Passkeys;
use Laravel\Sanctum\Sanctum;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Push notifications — registered here as it is a cross-cutting concern
        // used by both ecommerce and newsletter modules.
        $this->app->singleton(PushNotificationService::class, fn (): PushNotificationService => new PushNotificationService(
            publicKey: config('services.vapid.public_key', ''),
            privateKey: config('services.vapid.private_key', ''),
        ));

        // ── Domain module providers ─────────────────────────────────────────
        // Each provider self-registers its routes, observers, and bindings.
        // Disable modules via MODULE_* env variables (see config/modules.php).

        if (config('modules.ecommerce')) {
            $this->app->register(EcommerceServiceProvider::class);
        }

        if (config('modules.newsletter')) {
            $this->app->register(NewsletterServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->configureScramble();
        $this->registerObservers();

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        Passkeys::useUserModel(User::class);
    }

    protected function registerObservers(): void
    {
        // Core CMS observers only — ecommerce and newsletter observers
        // are registered by their respective ServiceProviders.
        Media::observe(MediaObserver::class);
        BlogPost::observe(BlogPostObserver::class);
        Metafield::observe(MetafieldObserver::class);
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api.strict', fn (Request $r) => Limit::perMinute(10)->by($r->ip())
            ->response(fn () => response()->json(['message' => 'Too many attempts. Please wait.'], 429))
        );

        RateLimiter::for('api.public', fn (Request $r) => Limit::perMinute(60)->by($r->ip()));

        RateLimiter::for('api.analytics', fn (Request $r) => Limit::perMinute(300)->by($r->ip()));

        RateLimiter::for('api.auth', fn (Request $r) => Limit::perMinute(300)->by($r->user()?->id ?: $r->ip()));
    }

    protected function configureScramble(): void
    {
        Scramble::configure()
            ->withDocumentTransformers(function (OpenApi $openApi): void {
                $openApi->secure(SecurityScheme::http('bearer'));
            });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        if (App::environment('local')) {
            Model::shouldBeStrict();
        }

        if (App::environment('production', 'staging')) {
            URL::forceScheme('https');
        }

        Vite::prefetch(concurrency: 3);
        JsonResource::withoutWrapping();
        Date::use(CarbonImmutable::class);
        DB::prohibitDestructiveCommands(app()->isProduction());

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null
        );
    }
}
