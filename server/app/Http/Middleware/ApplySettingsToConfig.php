<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Applies settings stored in the `settings` table to the runtime config() array.
 *
 * Under Octane a worker boots the framework once and handles many requests, so
 * doing this in a ServiceProvider::boot() (as this project used to) means the
 * config only ever reflects whatever was in the DB/cache when the worker
 * started — a change saved in the admin panel wouldn't take effect until the
 * worker recycled. Running it here, on every request, keeps the existing
 * `cache()->remember(..., now()->addHour())` per group (still just a Redis
 * read on cache hit) but re-applies it to config() fresh each time, so an
 * explicit `cache()->forget()` after a settings save (SettingsController)
 * is visible on the very next request.
 */
class ApplySettingsToConfig
{
    public function handle(Request $request, Closure $next): Response
    {
        $this->applyMailSettings();
        $this->applyIntegrationsSettings();

        if (config('modules.ecommerce')) {
            $this->applyPaymentsSettings();
            $this->applyShippingSettings();
        }

        return $next($request);
    }

    /**
     * Override mail config with values stored in the admin panel settings.
     */
    private function applyMailSettings(): void
    {
        // phpunit.xml pins MAIL_MAILER=array so tests never open a real SMTP
        // connection. The default seeded settings row (mail_driver=smtp,
        // mail_host=mailpit) is meant for local dev, where that host exists —
        // applying it here too would silently defeat the test-env pin and
        // make unrelated tests try to reach a real mail server.
        if (app()->runningUnitTests()) {
            return;
        }

        try {
            $rows = cache()->remember('settings.mail', now()->addHour(), fn () => DB::table('settings')
                ->where('group', 'mail')
                ->pluck('value', 'key')
                ->toArray());

            if (empty($rows)) {
                return;
            }

            $decode = fn (?string $v): mixed => $v !== null ? json_decode($v, true) : null;

            $driver = $decode($rows['mail_driver'] ?? null);
            $host = $decode($rows['mail_host'] ?? null);
            $port = $decode($rows['mail_port'] ?? null);
            $encryption = $decode($rows['mail_encryption'] ?? null);
            $username = $decode($rows['mail_username'] ?? null);
            $password = $decode($rows['mail_password'] ?? null);
            $fromAddress = $decode($rows['mail_from_address'] ?? null);
            $fromName = $decode($rows['mail_from_name'] ?? null);

            if ($password) {
                try {
                    $password = Crypt::decryptString($password);
                } catch (Throwable) {
                    $password = null;
                }
            }

            if ($driver) {
                config(['mail.default' => $driver]);
            }

            // Only apply SMTP settings when using an SMTP-based driver
            if ($driver && ! in_array($driver, ['log', 'array', 'null'], true)) {
                if ($host) {
                    config(['mail.mailers.smtp.host' => $host]);
                }

                if ($port) {
                    config(['mail.mailers.smtp.port' => $port]);
                }

                if ($encryption !== null) {
                    config(['mail.mailers.smtp.encryption' => $encryption ?: null]);
                }

                if ($username) {
                    config(['mail.mailers.smtp.username' => $username]);
                }

                if ($password) {
                    config(['mail.mailers.smtp.password' => $password]);
                }
            }

            if ($fromAddress) {
                config(['mail.from.address' => $fromAddress]);
            }

            if ($fromName) {
                config(['mail.from.name' => $fromName]);
            }
        } catch (Throwable) {
            // Graceful degradation — DB unavailable during artisan migrate etc.
        }
    }

    /**
     * Override third-party integrations config with values stored in admin panel settings.
     */
    private function applyIntegrationsSettings(): void
    {
        try {
            $rows = cache()->remember('settings.integrations', now()->addHour(), fn () => DB::table('settings')
                ->where('group', 'integrations')
                ->pluck('value', 'key')
                ->toArray());

            if (empty($rows)) {
                return;
            }

            $decode = fn (?string $v): mixed => $v !== null ? json_decode($v, true) : null;
            $decrypt = function (?string $v): ?string {
                if (! $v) {
                    return null;
                }

                try {
                    return Crypt::decryptString($v);
                } catch (Throwable) {
                    return null;
                }
            };

            // Google OAuth (Socialite)
            if ($v = $decode($rows['google_client_id'] ?? null)) {
                config(['services.google.client_id' => $v]);
            }

            if ($v = $decrypt($decode($rows['google_client_secret'] ?? null))) {
                config(['services.google.client_secret' => $v]);
            }

            // GitHub OAuth (Socialite)
            if ($v = $decode($rows['github_client_id'] ?? null)) {
                config(['services.github.client_id' => $v]);
            }

            if ($v = $decrypt($decode($rows['github_client_secret'] ?? null))) {
                config(['services.github.client_secret' => $v]);
            }

            // Cloudflare Turnstile
            if ($v = $decrypt($decode($rows['cloudflare_turnstile_secret_key'] ?? null))) {
                config(['services.cloudflare.turnstile_secret' => $v]);
            }

            if ($v = $decrypt($decode($rows['cloudflare_turnstile_site_key'] ?? null))) {
                config(['services.cloudflare.turnstile_site' => $v]);
            }

            // MailerLite
            if ($v = $decrypt($decode($rows['mailerlite_api_key'] ?? null))) {
                config(['services.mailerlite.api_key' => $v]);
            }

            if ($v = $decode($rows['mailerlite_group_id'] ?? null)) {
                config(['services.mailerlite.group_id' => $v]);
            }

            if ($v = $decrypt($decode($rows['mailerlite_webhook_secret'] ?? null))) {
                config(['services.mailerlite.webhook_secret' => $v]);
            }

            // GA4 Measurement Protocol
            if ($v = $decode($rows['ga4_measurement_id'] ?? null)) {
                config(['services.ga4.measurement_id' => $v]);
            }

            if ($v = $decrypt($decode($rows['ga4_api_secret'] ?? null))) {
                config(['services.ga4.api_secret' => $v]);
            }

            // BaseLinker
            if ($v = $decrypt($decode($rows['baselinker_api_token'] ?? null))) {
                config(['services.baselinker.api_token' => $v]);
            }

            if ($v = $decode($rows['baselinker_webhook_token'] ?? null)) {
                config(['services.baselinker.webhook_token' => $v]);
            }
        } catch (Throwable) {
            // Graceful degradation — DB unavailable during artisan migrate etc.
        }
    }

    /**
     * Override payment gateway config with values stored in admin panel settings.
     */
    private function applyPaymentsSettings(): void
    {
        try {
            $rows = cache()->remember('settings.payments', now()->addHour(), fn () => DB::table('settings')
                ->where('group', 'payments')
                ->pluck('value', 'key')
                ->toArray());

            if (empty($rows)) {
                return;
            }

            $decode = fn (?string $v): mixed => $v !== null ? json_decode($v, true) : null;
            $decrypt = function (?string $v): ?string {
                if (! $v) {
                    return null;
                }

                try {
                    return Crypt::decryptString($v);
                } catch (Throwable) {
                    return null;
                }
            };

            // PayU
            if ($v = $decode($rows['payu_client_id'] ?? null)) {
                config(['services.payu.client_id' => $v]);
            }

            if ($v = $decrypt($decode($rows['payu_client_secret'] ?? null))) {
                config(['services.payu.client_secret' => $v]);
            }

            if ($v = $decode($rows['payu_pos_id'] ?? null)) {
                config(['services.payu.pos_id' => $v]);
            }

            if ($v = $decrypt($decode($rows['payu_md5_key'] ?? null))) {
                config(['services.payu.md5_key' => $v]);
            }

            $payuSandbox = $decode($rows['payu_sandbox'] ?? null) ?? true;
            config([
                'services.payu.base_url' => $payuSandbox ? 'https://sandbox.snd.payu.com' : 'https://secure.payu.com',
                'services.payu.oauth_url' => $payuSandbox ? 'https://secure.snd.payu.com' : 'https://secure.payu.com',
            ]);

            // P24
            if ($v = $decode($rows['p24_merchant_id'] ?? null)) {
                config(['services.p24.merchant_id' => $v]);
            }

            if ($v = $decode($rows['p24_pos_id'] ?? null)) {
                config(['services.p24.pos_id' => $v]);
            }

            if ($v = $decrypt($decode($rows['p24_crc'] ?? null))) {
                config(['services.p24.crc' => $v]);
            }

            if ($v = $decrypt($decode($rows['p24_api_key'] ?? null))) {
                config(['services.p24.api_key' => $v]);
            }

            $p24Sandbox = $decode($rows['p24_sandbox'] ?? null) ?? true;
            config(['services.p24.base_url' => $p24Sandbox ? 'https://sandbox.przelewy24.pl' : 'https://secure.przelewy24.pl']);

            // Paynow
            if ($v = $decode($rows['paynow_api_key'] ?? null)) {
                config(['services.paynow.api_key' => $v]);
            }

            if ($v = $decrypt($decode($rows['paynow_signature_key'] ?? null))) {
                config(['services.paynow.signature_key' => $v]);
            }

            $paynowSandbox = $decode($rows['paynow_sandbox'] ?? null) ?? true;
            config(['services.paynow.base_url' => $paynowSandbox ? 'https://api.sandbox.paynow.pl' : 'https://api.paynow.pl']);

            // Stripe
            if ($v = $decode($rows['stripe_public_key'] ?? null)) {
                config(['services.stripe.key' => $v]);
                config(['cashier.key' => $v]);
            }

            if ($v = $decrypt($decode($rows['stripe_secret_key'] ?? null))) {
                config(['services.stripe.secret' => $v]);
                config(['cashier.secret' => $v]);
            }

            if ($v = $decrypt($decode($rows['stripe_webhook_secret'] ?? null))) {
                config(['services.stripe.webhook_secret' => $v]);
                config(['cashier.webhook.secret' => $v]);
            }

            // Bank Transfer
            foreach (['account_name', 'iban', 'swift', 'bank_name'] as $field) {
                if ($v = $decode($rows['bank_transfer_'.$field] ?? null)) {
                    config(['services.bank_transfer.'.$field => $v]);
                }
            }
        } catch (Throwable) {
            // Graceful degradation — DB unavailable during artisan migrate etc.
        }
    }

    /**
     * Override shipping carrier config with values stored in admin panel settings.
     */
    private function applyShippingSettings(): void
    {
        try {
            $rows = cache()->remember('settings.shipping', now()->addHour(), fn () => DB::table('settings')
                ->where('group', 'shipping')
                ->pluck('value', 'key')
                ->toArray());

            if (empty($rows)) {
                return;
            }

            $decode = fn (?string $v): mixed => $v !== null ? json_decode($v, true) : null;
            $decrypt = function (?string $v): ?string {
                if (! $v) {
                    return null;
                }

                try {
                    return Crypt::decryptString($v);
                } catch (Throwable) {
                    return null;
                }
            };

            // Furgonetka credentials
            if ($v = $decode($rows['furgonetka_client_id'] ?? null)) {
                config(['services.furgonetka.client_id' => $v]);
            }

            if ($v = $decrypt($decode($rows['furgonetka_client_secret'] ?? null))) {
                config(['services.furgonetka.client_secret' => $v]);
            }

            // Furgonetka sender details
            foreach (['name', 'email', 'phone', 'street', 'city', 'postal_code', 'country_code'] as $field) {
                if ($v = $decode($rows['furgonetka_sender_'.$field] ?? null)) {
                    config(['services.furgonetka.sender_'.$field => $v]);
                }
            }

            // InPost
            if ($v = $decrypt($decode($rows['inpost_shipx_token'] ?? null))) {
                config(['services.inpost_shipx.token' => $v]);
            }

            if ($v = $decode($rows['inpost_shipx_organization_id'] ?? null)) {
                config(['services.inpost_shipx.organization_id' => $v]);
            }

            if ($v = $decode($rows['inpost_geowidget_token'] ?? null)) {
                config(['services.inpost_shipx.geowidget_token' => $v]);
            }
        } catch (Throwable) {
            // Graceful degradation — DB unavailable during artisan migrate etc.
        }
    }
}
