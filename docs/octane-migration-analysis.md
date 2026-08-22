# Analiza gotowości na migrację FrankenPHP / Laravel Octane

> Dokument analityczny (faza 1). Stan repo: `master`, sierpień 2026.
> Plan migracji: [`docs/octane-migration-plan.md`](./octane-migration-plan.md).
> **To jest analiza, nie implementacja.** Żaden kod aplikacji nie został zmieniony.

---

## 0. Streszczenie dla niecierpliwych

| Obszar | Ocena gotowości | Komentarz |
|--------|-----------------|-----------|
| `env()` poza `config/` | ✅ Czysto | 0 wystąpień w `app/`, `routes/`, `bootstrap/`, `resources/` |
| Statyczne właściwości / globalny stan w `app/` | ✅ Prawie czysto | tylko `public static string $name` w `app/States/Order/*` (stałe) |
| Singletony w kontenerze | 🟡 Średnio | wszystkie bezstanowe, ale 4 providery **mutują `config()` w `boot()`** |
| Bindowanie stanu request-scoped do kontenera | 🔴 Wysokie | `app()->instance(PageRenderContext::class, …)` |
| CSP nonce | 🔴 Wysokie | `Vite::useCspNonce()` — nonce współdzielony między requestami w workerze |
| Locale per-request | 🟡 Średnie | `SetLocale` + `app()->setLocale()` — zależne od `FlushLocaleState` Octane |
| Pakiety ryzykowne (Telescope/Pulse/Debugbar) | 🔴 Wysokie | Telescope w `require` (nie `require-dev`), bez `config/telescope.php` |
| Infrastruktura (nginx→Caddy) | 🟢 Niskie | routing jest prosty, brak reguł proxy do Next.js w nginx |
| K8s / CI/CD | 🟡 Średnie | probe'y i `preStop` do przepisania, reszta bez zmian |
| Wydajność „dziś" | 🔴 Wysokie | `ProductController::index` i `HandleInertiaRequests::share` to realne wąskie gardła |

---

## 1. Runtime i infrastruktura

### 1.1 Mapa ruchu — dev (docker compose)

```
                    ┌──────────────────────────────────────────┐
   :80/:443 ────────▶ nginx (.docker/nginx/Dockerfile)         │
                    │   root: /var/www/html/public             │
                    │   /storage/*  → alias storage/app/public │
                    │   /*          → try_files → index.php    │
                    │   \.php$      → fastcgi_pass php:9000    │
                    └───────────────┬──────────────────────────┘
                                    │ FastCGI
                    ┌───────────────▼──────────────────────────┐
   :5173 (HMR) ─────▶ php  = supervisord → php-fpm             │
                    │   (docker-compose.yml:2-27)              │
                    │   + Vite dev server (port 5173 exposed)  │
                    └──────────────────────────────────────────┘

   :3000 ───────────▶ node = Next.js dev (docker-compose.yml:77-101)
                        API_URL = http://nginx/api/v1  (SSR → nginx)

   profil `workers`  → horizon (php artisan horizon)
                     → scheduler (php artisan schedule:work)
```

Kluczowe pliki:

- `docker-compose.yml:103-120` — usługa `nginx`, mapuje `80:80` i `443:443`, montuje `.docker/nginx/conf.d/default.conf` i `.docker/nginx/certs`.
- `.docker/nginx/conf.d/default.conf:1-54` — **`listen 80` bez `listen 443 ssl`**. Dyrektywy `ssl_certificate` (linie 5-6) są martwe: serwer nasłuchuje wyłącznie na 80. Certyfikaty `certs/localhost.{crt,key}` i `.docker/nginx/certs/*` są w repo, ale w dev nikt nie terminuje TLS.
- `.docker/nginx/conf.d/default.conf:26-28` — **cały ruch idzie do Laravela**. Nie ma żadnego `proxy_pass` do `node:3000`. Next.js w dev jest dostępny tylko bezpośrednio na `localhost:3000`.
- `docker-compose.yml:94` — `API_URL: http://nginx/api/v1` — SSR Next.js wchodzi do Laravela przez nginx wewnątrz sieci `cms-network`.
- `docker-compose.yml:19-20` — port `5173` jest wystawiany przez kontener **`php`**, nie `node`. Vite dev server admin SPA startuje w kontenerze PHP (supervisord, `.docker/php/supervisord.conf`).
- `server/vite.config.ts:32-56` — `host: 0.0.0.0`, `port: 5173`, `strictPort: true`, HMR przez `ws://localhost:5173`, opcjonalny polling przez `VITE_USE_POLLING`.

### 1.2 Mapa ruchu — produkcja (k3s + Traefik)

```
   Cloudflare (opcjonalnie, cloudflare/cache-rules.json)
        │
        ▼
   Traefik Ingress (k8s/ingress.yaml)
     ├─ laravel-test.shop        → svc {APP}-client  :3000   (Next.js standalone)
     ├─ www.laravel-test.shop    → svc {APP}-client  :3000
     └─ admin.laravel-test.shop  → svc {APP}-server  :80     (Laravel + admin SPA)
        TLS: cert-manager / ClusterIssuer letsencrypt-prod (k8s/ingress.yaml:26-37)
        Middleware: redirect-https + body-size 100 MB (k8s/traefik/middleware.yaml)
        │
        ▼
   Pod {APP}-server (k8s/server/deployment.yaml)
     └─ 1 kontener: supervisord → nginx (:80) + php-fpm (:9000)
        .docker/php/supervisord.prod.conf:7-25
        .docker/nginx/conf.d/prod.conf → /etc/nginx/http.d/default.conf
```

- **TLS terminuje Traefik** (`k8s/ingress.yaml:32-37`), a przed nim potencjalnie Cloudflare. Pod aplikacyjny mówi czystym HTTP (`.docker/nginx/conf.d/prod.conf:3` — `listen 80 default_server`).
- **Produkcja NIE ma jednej domeny.** `/api/v1/*` i `/admin/*` żyją na `admin.laravel-test.shop`, storefront na apex. To sprzeczne z `cloudflare/cache-rules.md:31-160`, które opisuje reguły w konwencji jednodomenowej (`^/admin(/.*)?$`, `^/_next/static/`, `^/api/v1/...` w tej samej strefie). **Ta niespójność to osobny dług, niezależny od Octane** — reguły cache prawdopodobnie nie łapią, bo `_next/*` i `/api/v1/*` są na różnych hostach.
- `k8s/ingress-dev.yaml:30-49` — wariant sslip.io: `app.<IP>.sslip.io` → client, `api.<IP>.sslip.io` → server. Ta sama logika dwudomenowa.
- `k8s/server/deployment.yaml:31-32` — `containerPort: 80`; `:54-71` — liveness `/healthz` (nginx, bez PHP), readiness `/up` (Laravel health route z `bootstrap/app.php:37`); `:72-75` — `preStop: sleep 5`; `:26` — `terminationGracePeriodSeconds: 60`.
- `k8s/server/hpa.yaml:11-25` — HPA 1→10 replik, target CPU 70% / RAM 80%.

### 1.3 Static / media / assety

| Zasób | Dev | Prod |
|-------|-----|------|
| `storage/app/public/*` | `default.conf:18-23` alias + `expires 30d` | `prod.conf:18-23` alias + `expires 30d` |
| Vite build (`public/build/*`) | serwowany przez Vite dev server :5173 | `prod.conf:25-30` `expires 1y, immutable` |
| Next.js `_next/static/*` | `node:3000` bezpośrednio | pod `{APP}-client`, Cloudflare rule 5 (`cloudflare/cache-rules.md:75-84`) |
| Media (docelowo) | MinIO `:9000`, `AWS_URL=http://localhost:9000/cms-local` (`server/.env.example:98-104`) | S3/MinIO — `MEDIA_DISK=s3` (`server/.env.example:51`) |

> Uwaga: `k8s/server/deployment.yaml:38-43` montuje PVC `storage/app` i `storage/logs`, a `k8s/server/deployment-queue.yaml:71-76` współdzieli ten sam PVC (RWO, single-node). Przy Octane z wieloma replikami to nadal RWO — **nie zmienia się względem FPM, ale skalowanie poziome dalej jest zablokowane przez PVC**.

### 1.4 CI/CD

Dwa równoległe pipeline'y (oba obecne w repo, prawdopodobnie GitLab jest legacy):

- `.github/workflows/deploy.yml` — **główny**. 9 równoległych jobów lint/test (`:27-407`), build `server` + `client` do GHCR (`:410-514`), deploy do k3s (`:517-680`).
  - Migracje jako Job (`:612-628`), `kubectl wait --for=condition=complete --timeout=120s`.
  - `:641` — `kubectl rollout restart deployment/{APP}-server` **na każdym deployu** (bo `.env` jest montowany przez `subPath` i nie odświeża się bez recreate poda).
  - Brak `octane:reload` — dziś nie jest potrzebny, bo `start.prod.sh:6-10` robi `config:cache`/`route:cache`/`view:cache`/`event:cache` przy każdym starcie kontenera.
- `.gitlab-ci.yml` — analogiczny (`:173-225`), starszy (php:8.4-cli, brak jobów mobile/blocks-contract).

Build obrazu: `server/Dockerfile` — **3-stage** (`vendor` z `composer:2.8` → `assets` PHP+Node → `production`). To już jest multi-stage; największy koszt to `npm ci` + `npm run build` w stage 2 (bez cache mount, w przeciwieństwie do `client/Dockerfile:8-9,26-27` który używa `--mount=type=cache`).

### 1.5 Pliki, których nie ma / uwagi

- `cloudflare/` — **jest** (`cache-rules.json`, `cache-rules.md`), ale opisuje architekturę jednodomenową sprzeczną z `k8s/ingress.yaml`.
- `certs/` — **jest** (`localhost.crt`, `localhost.key`) + duplikat w `.docker/nginx/certs/`. Nieużywane, bo nginx dev nie nasłuchuje na 443.
- `docker-compose.ops.yml` — **jest**, ale to tylko Rancher + Uptime Kuma na VPS obok k3s. Bez związku z runtime aplikacji.
- Brak `config/octane.php` — Octane nie jest jeszcze zainstalowany (`server/composer.json` nie zawiera `laravel/octane`).

---

## 2. Gotowość aplikacji na long-running worker

### 2.1 `env()` poza `config/` — ✅ CZYSTO (ryzyko: **Niskie**)

Przeszukano `server/app/`, `server/routes/`, `server/bootstrap/`, `server/resources/` regexem `[^a-zA-Z_>$]env\(`:

```
server/app/        → No matches found
server/routes/     → No matches found
server/bootstrap/  → No matches found
server/resources/  → No matches found
```

Wszystkie wywołania `env()` są w `server/config/*.php` (m.in. `config/database.php:19-163`, `config/cache.php:20-117`, `config/session.php:23-106`). To **najczęstszy blocker migracji na Octane i tutaj go nie ma**. Duży plus.

Konfiguracja modułów też jest poprawna: `AppServiceProvider.php:55,59` czyta `config('modules.ecommerce')` / `config('modules.newsletter')`, nie `env()`.

### 2.2 `app()->instance()` ze stanem request-scoped — 🔴 **WYSOKIE**

```php
// server/app/Http/Controllers/Api/V1/PageController.php:106-115
private function bindPageRenderContext(Page $page, array $segments): void
{
    $context = resolve(PageRenderContextResolver::class)->resolve($page, $segments, app()->getLocale());
    app()->instance(PageRenderContext::class, $context);
}
```

Konsument:

```php
// server/app/Http/Resources/Api/V1/PageResource.php:421-423
$context = app()->bound(PageRenderContext::class)
    ? resolve(PageRenderContext::class)
    : new PageRenderContext();
```

**Dlaczego to boli pod Octane:** kontener przeżywa request. Po pierwszym trafieniu w `PageController::show` (`:98`) binding `PageRenderContext` zostaje w kontenerze workera **na zawsze**. Skutki:

1. Gałąź fallbacku `new PageRenderContext()` w `PageResource.php:423` staje się **martwym kodem** — `bound()` zawsze zwróci `true`.
2. Każdy przepływ, który renderuje `PageResource` **bez** przejścia przez `bindPageRenderContext()`, dostanie `currentCategoryId` z **cudzego requestu** → blok `featured_products` (`PageResource.php:454` `resolveFeaturedProductsCategoryId`) pokaże produkty z kategorii innego użytkownika/strony.
3. Cache CDN (`ApiCacheHeaders.php:146-151` daje `s-maxage=300` dla `api/v1/pages`) **utrwali** ten błędny wynik na edge'u na 5 minut.

To jedyne miejsce w `app/` z `app()->instance()` (grep potwierdzony: 1 trafienie produkcyjne + 1 w teście `tests/Feature/Api/PageFeaturedProductsBlockTest.php:200`).

**Rekomendacja:** przekazywać `PageRenderContext` jawnie do `PageResource` (konstruktor / `->additional()`), albo — minimum — dodać `PageRenderContext::class` do `config/octane.php` → `flush`.

### 2.3 CSP nonce trzymany w singletonie `Vite` — 🔴 **WYSOKIE**

```php
// server/app/Http/Middleware/SecurityHeaders.php:19-24
if (! Vite::cspNonce()) {
    $nonce = bin2hex(random_bytes(16));
    Vite::useCspNonce($nonce);
} else {
    $nonce = Vite::cspNonce();
}
```

`Illuminate\Foundation\Vite` jest singletonem kontenera. `useCspNonce()` zapisuje nonce **w instancji**. Pod FPM instancja umiera z requestem, więc `Vite::cspNonce()` na starcie zawsze jest `null` i generuje się świeży nonce.

Pod Octane: **pierwszy request w workerze ustawia nonce, wszystkie kolejne go reużywają**. Konsekwencje:

- Nagłówek `Content-Security-Policy` (`SecurityHeaders.php:53,69`) zawiera ten sam `nonce-…` dla setek/tysięcy odpowiedzi.
- Nonce staje się **przewidywalny w obrębie workera** → CSP `script-src 'nonce-…' 'strict-dynamic'` przestaje chronić przed wstrzyknięciem skryptu (atakujący, który raz zobaczy nonce, może go użyć w kolejnym żądaniu do tego samego workera).
- Dodatkowo: nonce w nagłówku przestanie pasować do nonce w HTML, jeśli Blade/Inertia zrenderuje się w innym cyklu → admin SPA może przestać się ładować.

**Rekomendacja:** bezwarunkowo generować nonce per-request (usunąć gałąź `else`), a `Illuminate\Foundation\Vite::class` dodać do `octane.flush`.

### 2.4 Providery mutujące `config()` w `boot()` — 🟡 **ŚREDNIE (funkcjonalnie), 🔴 WYSOKIE dla UX admina**

Cztery metody nadpisują konfigurację danymi z tabeli `settings`:

| Plik | Metoda | Cache key | Nadpisuje |
|------|--------|-----------|-----------|
| `server/app/Providers/AppServiceProvider.php:115-183` | `configureMailFromSettings()` | `settings.mail` | `mail.default`, `mail.mailers.smtp.*`, `mail.from.*` |
| `server/app/Providers/AppServiceProvider.php:189-274` | `configureIntegrationsFromSettings()` | `settings.integrations` | `services.google.*`, `services.github.*`, `services.cloudflare.*`, `services.mailerlite.*`, `services.ga4.*`, `services.baselinker.*` |
| `server/app/Providers/EcommerceServiceProvider.php:153-258` | `configurePaymentsFromSettings()` | `settings.payments` | `services.payu.*`, `services.p24.*`, `services.paynow.*`, `services.stripe.*`, `cashier.*`, `services.bank_transfer.*` |
| `server/app/Providers/EcommerceServiceProvider.php:264-320` | `configureShippingFromSettings()` | `settings.shipping` | `services.furgonetka.*`, `services.inpost_shipx.*` |

Unieważnienie: `server/app/Http/Controllers/Admin/SettingsController.php:69-72` robi `cache()->forget()` na tych czterech kluczach; podobnie `OnboardingWizardController.php:342-343`.

**Pod FPM:** admin zapisuje ustawienia → cache flush → **następny request** bootuje providery od zera i czyta świeże wartości z DB. Efekt natychmiastowy.

**Pod Octane:** providery bootują się **raz na worker**. `cache()->forget()` czyści Redis, ale worker ma już nadpisane wartości w swoim `Repository` config. Efekt: **zmiana klucza PayU / SMTP / Stripe w panelu nie zadziała, dopóki worker nie zostanie zrestartowany** (`octane:reload`, `--max-requests`, albo redeploy).

Gorzej: część workerów już zrestartowana, część nie → **niedeterministyczne zachowanie płatności** (część transakcji na starym `pos_id`, część na nowym). To klasyczny „działa u mnie, nie działa u klienta".

Dodatkowo Octane przywraca snapshot configu sprzed pierwszego requestu przy każdej iteracji (`Laravel\Octane\Listeners\…`) — to akurat *pomaga* (nie ma wycieku między requestami), ale utrwala stan z momentu bootu.

**Rekomendacja (dwa warianty w planie):** albo przenieść odczyt ustawień z `boot()` do lazy resolvera wywoływanego per-request (np. `SettingsConfigMiddleware` lub gettery w gatewayach), albo — szybciej — dodać webhook `octane:reload` po zapisie ustawień. Wariant A jest jedyny poprawny przy HPA 1→10 replik.

### 2.5 Pozostałe singletony — 🟢 **NISKIE**

`grep` po `app/`:

- `server/app/Providers/EcommerceServiceProvider.php:64-109` — 15 singletonów gatewayów płatności/przewoźników. Wszystkie **bezstanowe** (weryfikacja: `PayUTokenService.php:11-48` trzyma token wyłącznie w `Cache::remember`, nie we właściwości; `PaymentGatewayManager.php:16-18` / `ShippingCarrierManager.php:16-18` mają `private readonly array` map).
- `server/app/Providers/AppServiceProvider.php:46-49` — `PushNotificationService` z kluczami VAPID z `config()`. Bezstanowy, ale **ma ten sam problem co 2.4**, jeśli klucze kiedyś trafią do `settings`.
- `server/app/Providers/EcommerceServiceProvider.php:102-109` — `GA4MeasurementProtocolService` i `BaseLinkerService` dostają wartości `config()` **w momencie rozwiązania**, a te wartości są nadpisywane w `boot()` (2.4). Zamrożone na cały cykl życia workera.
- `server/app/Providers/HookServiceProvider.php:17` — `HookManager` (singleton). `server/app/Services/Hooks/HookManager.php:17` ma **mutowalną tablicę `$listeners`** i publiczne `listen()` (`:28-32`). Dziś nikt nie woła `listen()` w runtime requestu (rejestracja miałaby być w `HookServiceProvider::boot()`, które jest puste — `:23-26`). **Ale to mina:** gdyby ktoś zarejestrował listener z kontrolera/observera, pod Octane hook zostałby zarejestrowany **wielokrotnie** (raz na request) i odpalałby się N razy. Ryzyko: 🟡 **Średnie** (dziś nieaktywne, ale architektonicznie otwarte).
- `server/app/Providers/NewsletterServiceProvider.php:24-46` — singleton `NewsletterProvider` rozstrzygany przez `Setting::get('newsletter', 'newsletter_provider')`. **Zamrożony na worker.** Zmiana dostawcy newslettera w panelu nie zadziała do restartu. Ryzyko: 🟡 **Średnie**.

### 2.6 Statyczne właściwości / globalny stan — ✅ **NISKIE**

Grep `(private|protected|public) static … \$` po `server/app/` zwrócił wyłącznie:

```
server/app/States/Order/{Cancelled,Shipped,Pending,Delivered,Draft,
                         AwaitingPayment,Refunded,Processing,Paid}State.php:9
    public static string $name = '…';
```

To wymagane przez `spatie/laravel-model-states` stałe identyfikatory stanów — niezmienne, brak ryzyka.

Grep `self::\$` / `static::\$` — **0 trafień**. Brak własnych statycznych cache'y w klasach. `BlockDefinition` (`server/app/Services/PageBuilder/BlockDefinition.php:77-88`) jest w pełni statyczny, ale **bezstanowy** — czyta `config('blocks.block_types.'.$type)` przy każdym wywołaniu i waliduje. Zero memoizacji.

### 2.7 `request()` / `auth()` / `session()` w konstruktorach i bootstrapie — ✅ **NISKIE**

- Grep multiline `__construct(…){…(request()|auth()|session()|Auth::|Session::)` po `server/app/` → **0 trafień**.
- Konstruktory serwisów (przegląd `server/app/Services/*`) przyjmują wyłącznie inne serwisy przez DI lub skalary. Jedyny wyjątek: `server/app/Services/SmsService.php:17-19` czyta `config('services.sms.*')` w konstruktorze — ale `SmsService` nie jest singletonem, więc jest instancjonowany per-resolve.
- W providerach `request()`/`session()` pojawia się **tylko wewnątrz closure'ów** wykonywanych per-request:
  - `server/app/Providers/FortifyServiceProvider.php:61,70,74` — `$request->session()->get('status')` w callbackach widoków Fortify.
  - `server/app/Providers/FortifyServiceProvider.php:87` — `RateLimiter::for('two-factor', fn (Request $request) => …)`.
  - `server/app/Providers/AppServiceProvider.php:91-99` — `RateLimiter::for(…)` z `$r->ip()` / `$r->user()`.

  To poprawny wzorzec (closure, nie eager evaluation). Ryzyko niskie.

### 2.8 Pakiety znane z problemów pod Octane

| Pakiet | Wersja (`composer.json`) | Gdzie | Ryzyko | Uzasadnienie |
|--------|--------------------------|-------|--------|--------------|
| **laravel/telescope** | `^5.17` — w **`require`** (`composer.json:25`) | migracja `server/database/migrations/2026_01_31_225900_create_telescope_entries_table.php`; **brak `config/telescope.php`** | 🔴 **Wysokie** | Telescope pod Octane akumuluje wpisy w pamięci workera (znany leak — wymaga `Telescope::stopRecording()` / wyłączenia). Pakiet jest w produkcyjnych zależnościach, `composer.json:133-135` ma `"dont-discover": []` → **auto-discovery włączone**. Bez `config/telescope.php` obowiązuje domyślne `env('TELESCOPE_ENABLED', true)`. Ratuje nas tylko to, że `server/.env.deploy:25` ustawia `TELESCOPE_ENABLED=false` — ale realny prod `.env` pochodzi z GitHub Variable `PROD_ENV` (`.github/workflows/deploy.yml:592`), którego nie widać w repo. **Trzeba zweryfikować.** |
| **laravel/pulse** | `^1.7` (`composer.json:22`), `config/pulse.php` obecny | — | 🟡 **Średnie** | Pulse buforuje wpisy w pamięci i flushuje na końcu requestu; pod Octane wymaga świadomego `PULSE_ENABLED` + ingest przez Redis. `server/.env.deploy:26` → `PULSE_ENABLED=false`. Livewire (14 wystąpień w `composer.lock`) wchodzi tranzytywnie przez Pulse. |
| **fruitcake/laravel-debugbar** | `^4.1` — w `require-dev` (`composer.json:52`) | — | 🟢 **Niskie** | Poprawnie w dev. `server/Dockerfile:11-17` instaluje `--no-dev`. Pod `octane --watch` w dev **będzie** puchł — wyłączać w lokalnym `.env`. |
| **laravel/horizon** | `^5.47` (`composer.json:21`) | `HorizonServiceProvider.php:31` (gate `viewHorizon`) | 🟢 **Niskie** | Horizon działa jako osobny proces, nie w workerze HTTP. W dev kontener `horizon` (`docker-compose.yml:29-51`), w prod **Horizon nie jest używany** — `k8s/server/deployment-queue.yaml:43` uruchamia `php artisan queue:work --max-time=3600`. Niespójność dev/prod, ale nie problem Octane. |
| **sentry/sentry-laravel** | `^4.24` (`composer.json:32`), `config/sentry.php` | `server/bootstrap/app.php:72` `Integration::handles($exceptions)` | 🟡 **Średnie** | Sentry ma oficjalne wsparcie Octane, ale wymaga resetu scope'u między requestami — inaczej breadcrumbs/tags/user z requestu A wyciekają do zdarzenia z requestu B (**wyciek PII**). Wymaga rejestracji listenerów `RequestReceived`/`RequestTerminated`. |
| **dedoc/scramble** | `^0.13.14` (`composer.json:13`) | `AppServiceProvider.php:102-108` `Scramble::configure()` | 🟡 **Średnie** | Generuje OpenAPI przez refleksję i analizę AST — bardzo pamięciożerne. Route `/docs/api` musi być zablokowany w prod lub Scramble przeniesiony do `require-dev`. Pod Octane jedno wejście na `/docs/api` może wysadzić limit pamięci workera na stałe. |
| **spatie/laravel-medialibrary** | `^11.19` (`composer.json:37`) | `AppServiceProvider.php:84` `Media::observe(MediaObserver::class)` | 🟡 **Średnie** | Konwersje obrazów (`IMAGE_DRIVER=imagick`, `server/.env.example:52`) w procesie workera potrafią zjeść setki MB, a Imagick nie zawsze zwalnia pamięć czysto. `MEDIA_QUEUE=media-conversions` (`.env.example:53`) sugeruje kolejkowanie — **do potwierdzenia, że wszystkie konwersje są queued**. Jeśli tak → ryzyko spada do niskiego. |
| **spatie/laravel-permission** | `^8.0` (`composer.json:40`), `config/permission.php` | `RoleMiddleware` w `bootstrap/app.php:62` | 🟡 **Średnie** | `PermissionRegistrar` jest singletonem z **wewnętrznym cache uprawnień w pamięci**. Pod Octane cache przeżywa request → zmiana ról w panelu nie zadziała do reloadu. Pakiet ma na to `PermissionRegistrar::$cacheExpirationTime` + wymaga `forgetCachedPermissions()` / dodania do `octane.flush`. |
| **spatie/laravel-translatable** | `^6.12` (`composer.json:44`) | `HasTranslations` na Product/Category/BlogPost/Page | 🟡 **Średnie** | Sam pakiet jest bezstanowy, ale **zależy od `app()->getLocale()`** — patrz 2.9. Ryzyko dziedziczy z locale. |
| **mews/purifier** | `^3.4` (`composer.json:30`) | `config/purifier.php:25` — `'cachePath' => storage_path('app/purifier')` | 🟡 **Średnie** | HTMLPurifier serializuje definicje na dysk. Pod Octane: (a) katalog musi być zapisywalny przez usera workera, (b) w k8s `storage/app` to PVC RWO (`k8s/server/deployment.yaml:38-40`) — **przy >1 replice zapis konkurencyjny**. Dodatkowo HTMLPurifier trzyma dużą strukturę definicji w pamięci — po Octane zostaje rezydentna (co akurat jest *zyskiem* wydajnościowym, o ile mieści się w limicie 512Mi z `deployment.yaml:52-53`). |
| **maatwebsite/excel** | `^3.1` (`composer.json:29`) | eksporty admin | 🔴 **Wysokie** | PhpSpreadsheet to najgorszy pożeracz pamięci w ekosystemie. Pod FPM proces ginie po requeście; pod Octane **peak memory zostaje w workerze na stałe** (PHP nie oddaje pamięci do OS). Kilka eksportów → worker przy limicie `512Mi` (`k8s/server/deployment.yaml:52-53`) → OOMKill całego poda (a nie jednego requestu, jak przy FPM). `k8s/server/deployment-queue.yaml:38` sugeruje, że część eksportów jest kolejkowana (`storage/framework/cache/laravel-excel`) — **trzeba wymusić, by 100% eksportów szło przez kolejkę**. |
| **laravel/scout** + typesense | `^11.2` / `^6.0` | `config/scout.php` | 🟢 **Niskie** | Klient HTTP, bezstanowy. |
| **spatie/laravel-health** | `^1.39` (`composer.json:36`) | `server/app/Providers/HealthServiceProvider.php:18-28` | 🟢 **Niskie** | `Health::checks([...])` w `boot()` — rejestracja statyczna, idempotentna per worker. |
| **laravel/cashier** | `^16.5` | `EcommerceServiceProvider.php:236,242,247` nadpisuje `cashier.key/secret/webhook.secret` | 🟡 **Średnie** | Dziedziczy problem z 2.4. |

### 2.9 Stan per-locale — 🟡 **ŚREDNIE**

```php
// server/app/Http/Middleware/SetLocale.php:16-40
$active = Cache::remember('active_locale_codes', 3600, fn () => Locale::query()->active()->pluck('code')->all());
$requested = $request->is('admin*') ? ($request->cookie('admin_locale') ?? config('app.locale'))
                                     : ($request->query('locale') ?? $request->getPreferredLanguage($active) ?? config('app.locale'));
app()->setLocale(in_array($requested, $active, true) ? $requested : config('app.locale'));
```

Rejestracja: `server/bootstrap/app.php:46` (web) i `:55` (api). To **jedyne** wywołanie `setLocale()` w `app/` (grep potwierdzony).

Analiza ryzyka:

- ✅ Middleware działa na **każdym** żądaniu web i api, więc zawsze ustawia locale — nie ma ścieżki „request bez `setLocale()`".
- 🟡 **Ale**: trasy poza grupami `web`/`api` (np. `/up` z `bootstrap/app.php:37`, `/healthz` z nginx, webhooki jeśli kiedyś wyjdą poza `api`, komendy artisan w tym samym workerze) **nie przejdą przez `SetLocale`** i odziedziczą locale z ostatniego requestu.
- 🟡 Octane ma listener `FlushLocaleState`, który resetuje locale do `config('app.locale')` między requestami — **to nas ratuje**, ale jest to zależność od wewnętrznego zachowania frameworka, którą trzeba **jawnie zweryfikować testem**, a nie zakładać.
- 🔴 Realne ryzyko biznesowe: modele `HasTranslations` (Product, Category, BlogPost, Page) serializują się według `app()->getLocale()`. Wyciek locale = **polski użytkownik dostaje angielskie nazwy produktów**, dodatkowo utrwalone w cache CDN przez `ApiCacheHeaders.php:127-134` (`s-maxage=300`) — a `Vary` zawiera `Accept-Language` (`ApiCacheHeaders.php:54`), **ale nie `?locale=`**, który jest realnym nośnikiem locale (`SetLocale.php:32`). To **istniejący bug cache'owania, niezależny od Octane**, który Octane tylko zaostrzy.

**Rekomendacja:** dodać test Pest „dwa kolejne requesty w tym samym procesie z różnym `?locale=`" (Octane test harness) + poprawić `Vary` / klucz cache o `locale`.

### 2.10 `config/blocks.php` — 🟢 **NISKIE (a wręcz zysk)**

- Rozmiar: **1578 linii** (`server/config/blocks.php`).
- Ładowanie: standardowy mechanizm Laravela. W prod `.docker/php/start.prod.sh:7` robi `php artisan config:cache` → wszystkie configi lądują w jednym `bootstrap/cache/config.php`.
- Użycie: `server/app/Services/PageBuilder/BlockDefinition.php:79` — `config('blocks.block_types.'.$type)`, wołane z `getSchema()`, `getDataStrategy()`, `getContextDependencies()`, `getAllowedChildren()`. **Brak memoizacji** — przy każdym wywołaniu re-walidacja przez `assertRequiredFields()` (`:93-112`).

**Pod FPM:** parsowanie `config.php` (~1578 linii bloków + reszta configów) przy **każdym** requeście. Z `opcache.validate_timestamps=0` (`.docker/php/php.prod.ini:15`) sam plik jest skompilowany, ale tablica jest **rekonstruowana** w pamięci przy każdym requeście.

**Pod Octane:** tablica configu buduje się **raz na worker**. To jeden z najbardziej wymiernych zysków migracji dla tego konkretnego repo — page builder z ~1600 liniami definicji bloków to realny koszt bootstrapu.

⚠️ Odwrotna strona: `.docker/nginx` i CI mają kontrakt bloków (`scripts/check-blocks-contract.sh`, `Makefile:206-207`, `.github/workflows/deploy.yml:264-316`). Po zmianie `config/blocks.php` w dev pod `octane --watch` trzeba upewnić się, że watcher obejmuje `config/`.

### 2.11 Zbiorcza tabela ryzyk sekcji 2

| # | Znalezisko | Plik:linia | Ryzyko |
|---|-----------|------------|--------|
| 1 | `app()->instance(PageRenderContext::class, …)` | `app/Http/Controllers/Api/V1/PageController.php:114` | 🔴 Wysokie |
| 2 | CSP nonce w singletonie Vite | `app/Http/Middleware/SecurityHeaders.php:19-24` | 🔴 Wysokie |
| 3 | Telescope w `require`, brak `config/telescope.php` | `composer.json:25` | 🔴 Wysokie |
| 4 | `maatwebsite/excel` — peak memory rezydentny | `composer.json:29` | 🔴 Wysokie |
| 5 | 4× nadpisywanie `config()` w `boot()` z DB | `AppServiceProvider.php:115,189`, `EcommerceServiceProvider.php:153,264` | 🟡 Średnie (funkcjonalnie 🔴) |
| 6 | Singleton `NewsletterProvider` z `Setting::get()` | `NewsletterServiceProvider.php:24-46` | 🟡 Średnie |
| 7 | `HookManager` z mutowalnym `$listeners` | `app/Services/Hooks/HookManager.php:17,28` | 🟡 Średnie |
| 8 | `spatie/laravel-permission` — cache w `PermissionRegistrar` | `config/permission.php` | 🟡 Średnie |
| 9 | Sentry — scope między requestami | `bootstrap/app.php:72` | 🟡 Średnie |
| 10 | Scramble — generowanie OpenAPI w workerze | `AppServiceProvider.php:102-108` | 🟡 Średnie |
| 11 | Locale — zależność od `FlushLocaleState` | `app/Http/Middleware/SetLocale.php:37` | 🟡 Średnie |
| 12 | HTMLPurifier cache na PVC RWO | `config/purifier.php:25` | 🟡 Średnie |
| 13 | Medialibrary + Imagick w workerze | `composer.json:37`, `.env.example:52` | 🟡 Średnie |
| 14 | `env()` poza `config/` | — | ✅ brak |
| 15 | Statyczne właściwości ze stanem | — | ✅ brak |
| 16 | `request()`/`auth()` w konstruktorach | — | ✅ brak |
| 17 | `config/blocks.php` (1578 linii) | `config/blocks.php` | 🟢 Niskie / zysk |

---

## 3. Wydajność dziś

### 3.1 Top 10 najgorętszych ścieżek

| # | Endpoint | Plik | Ocena | Problem |
|---|----------|------|-------|---------|
| 1 | `GET /api/v1/products` | `app/Http/Controllers/Api/V1/ProductController.php:45-100` | 🔴 **Krytyczne** | `buildAvailableFilters(clone $query)` (`:75`, impl. `:463-613`) robi **`->get()` na całym niepaginowanym zbiorze** z 5 zagnieżdżonymi eager loadami (`:467-473`), po czym iteruje w PHP i buduje fasety. Przy 5 000 produktów to 5 000 modeli + wszystkie warianty + wszystkie atrybuty w pamięci — **na każde żądanie listingu**. Zero cache'owania. To jest #1 kandydat do optymalizacji, niezależnie od Octane. |
| 2 | `GET /admin/*` (każdy request Inertia) | `app/Http/Middleware/HandleInertiaRequests.php:46-84` | 🔴 **Wysokie** | `share()` dokłada do **każdej** odpowiedzi: (a) `adminTranslations` — `Arr::dot()` ze **wszystkich** `lang/*/admin.php` i `lang/*/blocks.php` dla **wszystkich** locale (`:150-172`), (b) zapytanie o `Theme` z 8 kolumnami JSON (`:50-52`), (c) `Locale::getLocales()` (`:80`), (d) `Gate::allows` (`:61`). Cache Redis 1h ratuje DB, ale **payload i serializacja JSON są płacone za każdym razem**. |
| 3 | `GET /api/v1/products/{slug}` | `ProductController.php:102-198` | 🟡 Średnie | 12 eager loadów (`:110-123`) + `priceRange()` (`:126`) + `averageRating()` (`:154`) + `lowestPriceInLast30Days()` per wariant (`:194`) + `resolveFlashSale()` (`:196`). Ostatnie dwa to **N+1 po wariantach**. |
| 4 | `GET /api/v1/pages/{slug}` | `app/Http/Controllers/Api/V1/PageController.php:39-101` | 🟡 Średnie | 5-poziomowy eager load `sections.blocks.relations` (`:90-96`). Poprawnie eager-loadowane, ale `PageResource` (859+ linii) robi ciężką transformację. Plus problem z 2.2. |
| 5 | `GET /api/v1/products?filter[category]=…` → `byCategory` | `ProductController.php:320-367` | 🟡 Średnie | 6 eager loadów (`:354-362`), tu **bez** `buildAvailableFilters` — czyli listing kategorii jest paradoksalnie szybszy niż globalny listing. Niespójność. |
| 6 | `POST /api/v1/checkout` | `app/Http/Controllers/Api/V1/CheckoutController.php` + `Services/CheckoutService.php:33-37` | 🟡 Średnie | Ścieżka transakcyjna; `IdempotencyMiddleware` (`bootstrap/app.php:66`) dokłada `Cache::lock()->block(5s)` (`IdempotencyMiddleware.php:95-111`) + sha256 znormalizowanego payloadu (`:230-255`). Poprawne, ale `ksortRecursive` (`:260-271`) na dużym koszyku kosztuje. |
| 7 | `GET /api/v1/products/compare` | `ProductController.php:200-285` | 🟡 Średnie | Do 4 produktów z pełnymi wariantami; `priceRange()` per produkt (`:245-246`) → N+1. |
| 8 | `GET /api/v1/products/{slug}/related` | `ProductController.php:287-318` | 🟡 Średnie | **`->inRandomOrder()` (`:313`)** na tabeli produktów — MySQL `ORDER BY RAND()` robi pełny sort tymczasowy. Przy dużym katalogu to killer. |
| 9 | `GET /api/v1/translations/{locale}` | `app/Http/Controllers/Api/V1/TranslationController.php` | 🟢 Niskie | Cache 1h + CDN `s-maxage=3600` (`ApiCacheHeaders.php:137-142`). OK. |
| 10 | `GET /admin/pages/{page}/builder` + autosave | `routes/admin/cms.php:40,42` | 🟡 Średnie | Autosave `throttle:60,1` — 1 zapis/s na użytkownika. Każdy zapis waliduje snapshot przez `PageBuilderSnapshotValidator` + `BlockConfigurationValidator` → HTMLPurifier + CSS sanitizer. **HTMLPurifier bootuje definicje przy pierwszym użyciu** — pod Octane zapłacimy to raz, pod FPM za każdym autosave. **Jeden z największych zysków migracji.** |

### 3.2 Cache'owanie w kontrolerach API

Stan: **kontrolery API praktycznie nie cache'ują**. Cała strategia opiera się na nagłówkach + CDN:

- `app/Http/Middleware/ApiCacheHeaders.php:97-156` — per-path TTL-e (`settings/public` 1h, blog 10 min, products/categories 5 min, locales/translations 1h, pages/menus/faq/stores 5 min, default 60 s).
- `ApiCacheHeaders.php:59-95` — poprawne wykluczanie ścieżek prywatnych (13 prefiksów) i requestów z `Authorization`.
- `ApiCacheHeaders.php:54` — `Vary: Accept-Encoding, Accept-Language, X-Cart-Token`.

**Luka:** `SetLocale.php:32` czyta locale z **`?locale=`** (query param), a `Vary` go nie obejmuje. Query string jest częścią klucza cache w Cloudflare domyślnie, więc *przypadkiem* działa — ale klient (`client/lib/axios.ts` interceptor dokleja `?locale=xx` z cookie) i mobile mogą się rozjeżdżać. Ocena: 🟡 **Średnie**.

Cache aplikacyjny występuje punktowo:
- `SetLocale.php:23` — `active_locale_codes`, 3600 s
- `HandleInertiaRequests.php:152` — `admin_translations_v3`, 3600 s
- `AppServiceProvider.php:118,192`, `EcommerceServiceProvider.php:156,267` — `settings.*`, 1 h
- `PayUTokenService.php:19` / `FurgonetkaTokenService` — tokeny OAuth

Inwalidacja: `Observers/ProductObserver.php:38,43` i `Observers/CategoryObserver.php:14,19` robią `Cache::tags(['products'])->flush()` / `Cache::tags(['categories'])->flush()`.

⚠️ **Znalezisko poboczne:** `server/.env.example:40` ustawia `CACHE_STORE=database`, a sterownik `database` **nie wspiera tagów** — `Cache::tags()` rzuci `BadMethodCallException`. Czyli albo prod używa Redisa (prawdopodobne, ale `PROD_ENV` jest poza repo), albo zapis produktu w admin panelu wywala 500. **Do weryfikacji.** Ryzyko: 🟡 **Średnie**, niezależne od Octane.

### 3.3 Sesje i cookies

- `config/session.php:23` — `SESSION_DRIVER=database` (default). `.env.example:30` potwierdza.
- `config/session.php:37` — `SESSION_LIFETIME=120` min.
- `bootstrap/app.php:43` — `encryptCookies(except: ['appearance', 'sidebar_state', 'admin_locale'])`.
- `bootstrap/app.php:61` — `AdminSessionTimeout` jako alias `admin.timeout`.

**Ocena pod Octane:** sesje w bazie są bezpieczne (brak stanu w procesie). ⚠️ Ale w k8s `deployment-queue.yaml:38-41` tworzy `storage/framework/sessions` — sugestia, że gdzieś w grze był driver `file`. Przy Octane + wiele replik driver `file` na PVC RWO byłby błędem. **Rekomendacja:** wymusić `SESSION_DRIVER=redis` przed migracją (i tak jest lepszy niż `database` przy HPA do 10 replik).

### 3.4 Payload Inertia

`HandleInertiaRequests::share()` (`:46-84`) — 10 kluczy w **każdej** odpowiedzi. Największy: `adminTranslations` = spłaszczone (`Arr::dot`) tłumaczenia admina **i bloków** dla **wszystkich** locale. Przy 2 locale (en, pl) i rozbudowanym `lang/*/blocks.php` to realnie **setki KB JSON per nawigacja Inertia**.

`activeTheme` (`:50-52,68-77`) — `first()` z 8 kolumnami, w tym `tokens`, `dark_tokens`, `typography`, `spacing`, `buttons`, `containers` (JSON). **Bez cache** — zapytanie do DB na każdy request admina.

Ocena: 🔴 **Wysokie** — to jest największy pojedynczy zysk do wyciągnięcia niezależnie od runtime'u. Rekomendacja: `Inertia::optional()` / lazy props + wysyłanie tłumaczeń **tylko dla aktywnego locale** + cache dla `activeTheme`.

Pozytyw: brak `select *` bez ograniczeń — `Theme` ma jawną listę kolumn (`:52`), `ProductController.php:88,309` używa `activeVariants:id,product_id,price,…`, `buildAvailableFilters` używa `get(['products.id', 'products.brand_id'])` (`:474`). To dobra higiena.

---

## 4. Łatwość działania CMS (operator + developer)

### 4.1 `make up` → działający CMS

| Krok | Cel | Ocena |
|------|-----|-------|
| `make build` | `Makefile:114-120` — kopiuje `.env.example` → `.env`, `docker compose build` | ✅ |
| `make up` | `Makefile:73-74` — startuje `php node nginx mysql redis mailpit minio minio-setup` | ✅ (workers/search/pdf w profilach) |
| `make setup` | `Makefile:254-263` — composer + npm (×3) + key:generate + migrate | 🟡 **brak `--seed`** |
| `make fresh-seed` | `Makefile:150-151` | ✅ |

Seedery (kolejność z `DatabaseSeeder`): RolePermission → User → ProductType → EcommerceDemo → Discount → Promotion → Form → PagesDemo → SectionTemplate → Theme → Settings → ShippingMethod → Menu → Blog → Locale → Translation → DashboardWidget.

**Ocena: 🟢 dobra.** Onboarding to `make build && make up && make fresh-seed`. Uwaga: `make setup` (`:254`) nie seeduje, więc świeży developer dostaje pusty CMS — drobna niespójność DX.

Dodatkowo: `.docker/php/start.sh:7-10` auto-instaluje `node_modules` jeśli brak. Miłe.

### 4.2 Health checks

| Warstwa | Endpoint | Definicja | Użycie |
|---------|----------|-----------|--------|
| nginx (bez PHP) | `/healthz` | `.docker/nginx/conf.d/prod.conf:11-15` | k8s **liveness** (`deployment.yaml:55-62`) |
| Laravel framework | `/up` | `bootstrap/app.php:37` | k8s **readiness** (`deployment.yaml:64-71`) |
| Własny | `/health` | `routes/web.php:16` → `app/Http/Controllers/HealthCheckController.php:15-34` | **nigdzie w k8s** |
| spatie/health | (nie zamontowany w `routes/web.php`) | `app/Providers/HealthServiceProvider.php:18-28` — 6 checków | scheduler / komenda |

`HealthCheckController` sprawdza DB (`:36-47`), Redis (`:49-60`), disk (`:62-76`) i zwraca 503 przy degradacji. **Jest lepszym kandydatem na readiness niż `/up`, a nie jest używany.** Ocena: 🟡 **Średnie** — do naprawy przy okazji migracji.

`spatie/laravel-health` checki: Database, Redis, Schedule, Queue (`onQueue(['default'])`), UsedDiskSpace (warn 70% / fail 80%), BackupStatusCheck. Wyniki w `EloquentHealthResultStore`, historia 5 dni (`config/health.php:18-23`).

Kolejka: liveness = `pgrep -f queue:work` (`deployment-queue.yaml:61-66`). Prymitywne, ale działa.

### 4.3 Observability

| Narzędzie | Status | Ocena |
|-----------|--------|-------|
| **Horizon** | w dev (`docker-compose.yml:29-51`), **w prod NIE** (`deployment-queue.yaml:43` = `queue:work`) | 🟡 Niespójność dev/prod — brak wglądu w kolejki na produkcji |
| **Pulse** | `config/pulse.php` obecny, `PULSE_ENABLED=false` w `.env.deploy:26` | 🟡 Zainstalowany, wyłączony — koszt zależności bez korzyści |
| **Telescope** | w `require`, **brak `config/telescope.php`**, migracja obecna | 🔴 Patrz 2.8 |
| **Sentry / GlitchTip** | `bootstrap/app.php:72`, self-hosted GlitchTip w `k8s/glitchtip/` + `.docker/glitchtip/` + `Makefile:310-317` | 🟢 Dobrze zrobione |
| **Uptime Kuma** | `docker-compose.ops.yml:23-30` na VPS | 🟢 |
| **Rancher** | `docker-compose.ops.yml:12-21` | 🟢 |
| **Logi** | `LOG_CHANNEL=stack`, `LOG_STACK=single` (`.env.example:18-19`); supervisord → stdout/stderr (`supervisord.prod.conf:11-14,22-25`) | 🟡 `single` na plik w kontenerze — powinno być `stderr` przy k8s |
| **`X-Response-Time`** | `app/Http/Middleware/LogApiRequests.php:45` | 🟢 Przydatne |

**Luka pod Octane:** brak jakiejkolwiek metryki „ile requestów obsłużył worker" / „ile pamięci zjada worker". To będzie **kluczowe** po migracji (dobór `--max-requests`). Dziś nie ma nawet Prometheusa.

### 4.4 Cache warm-up i inwalidacja po zmianie treści

| Zdarzenie | Mechanizm | Plik | Ocena |
|-----------|-----------|------|-------|
| Zapis ustawień | `cache()->forget()` ×4 | `Admin/SettingsController.php:69-72` | 🟡 działa pod FPM, **łamie się pod Octane** (2.4) |
| Onboarding wizard | `cache()->forget('settings.payments'/'settings.integrations')` | `Admin/OnboardingWizardController.php:342-343` | 🟡 j.w. (pomija `settings.mail`, `settings.shipping`) |
| Zapis produktu | `Cache::tags(['products'])->flush()` | `Observers/ProductObserver.php:38,43` | 🟡 wymaga taggable store (3.2) |
| Zapis kategorii | `Cache::tags(['categories'])->flush()` | `Observers/CategoryObserver.php:14,19` | 🟡 j.w. |
| Tłumaczenia | `Cache::forget('translations.'.$locale)` | `Admin/TranslationController.php:57,66,83`; `Console/Commands/SyncTranslations.php:78` | ✅ |
| Blog post | `Observers/BlogPostObserver.php` | — | 🟡 brak flushu cache (do weryfikacji) |
| **Page builder / menu** | **brak dedykowanego observera** | — | 🔴 **Luka**: publikacja strony nie unieważnia ani cache aplikacyjnego, ani CDN. Zależy wyłącznie na TTL 5 min z `ApiCacheHeaders.php:146-151`. |
| **Cloudflare purge** | **brak implementacji** | `cloudflare/cache-rules.md:179-181` opisuje to jako „recommended", nikt nie wdrożył | 🔴 **Luka** — editor zapisuje stronę, a CDN pokazuje starą wersję do 5-10 min bez możliwości ręcznego purge z panelu |
| `admin_translations_v3` | **brak inwalidacji** | `HandleInertiaRequests.php:152` | 🔴 Klucz z sufiksem `_v3` = **inwalidacja przez ręczny bump wersji w kodzie**. Po `make sync-translations` (`Makefile:281-282`) admin nie zobaczy nowych stringów przez godzinę. |
| `active_locale_codes` | **brak inwalidacji** | `SetLocale.php:23` | 🟡 Dodanie locale w `/admin/locales` działa dopiero po godzinie |

**Podsumowanie: inwalidacja cache to najsłabszy punkt operacyjny CMS-a.** Octane to zaostrzy (dochodzi trzecia warstwa: pamięć workera).

### 4.5 Deploy, migracje, zero-downtime

- **Migracje:** osobny k8s Job przed rolloutem (`.github/workflows/deploy.yml:612-628`, `k8s/server/job-migrate.yaml`), `wait --timeout=120s`. ✅ Poprawnie.
- **Zero-downtime:** `k8s/server/deployment.yaml:15-19` — `maxSurge: 1, maxUnavailable: 0`; `:72-75` `preStop: sleep 5`; `:26` grace 60 s. ✅
- **Rollout:** `deploy.yml:641` — `rollout restart` wymuszone (bo `.env` przez `subPath`). Działa, ale to obejście.
- **Rollback:** brak jawnego kroku. Jest tag `:latest` i `:SHA` w GHCR + `deploy_only` w `workflow_dispatch` (`deploy.yml:14-17`) → rollback to ręczny `kubectl rollout undo` albo redeploy starego SHA. 🟡 **Średnie**.
- **Backupy:** `k8s/mysql/cronjob-backup.yaml` + `app/Health/BackupStatusCheck.php`. ✅
- **Sekrety:** `PROD_ENV` jako GitHub **Variable** (nie Secret!) — `deploy.yml:592`. 🔴 **`.env` produkcyjny z hasłami DB, kluczami PayU/Stripe leży w `vars`, które są widoczne w logach i dla każdego z dostępem do repo settings.** Poza zakresem tego dokumentu, ale warte podniesienia.

### 4.6 DX

| Aspekt | Stan | Ocena |
|--------|------|-------|
| Hot reload admin SPA | Vite 5173 w kontenerze `php` (`docker-compose.yml:19-20`, `vite.config.ts:32-40`), `refresh` na `app/**/*.php` + `routes/**` (`vite.config.ts:12-19`) | 🟢 |
| Hot reload storefront | Next.js dev na `node:3000` | 🟢 |
| Bind mounty | `./server:/var/www/html:cached` (`docker-compose.yml:14`) — na macOS `:cached` pomaga, ale nie eliminuje kosztu FS | 🟡 |
| Testy | Pest 4 + `paratest`, `--parallel --processes=2` (`Makefile:212`), SQLite `:memory:` (`phpunit.xml:26-27`), `CACHE_STORE=array`, `SESSION_DRIVER=array` | 🟢 Szybkie |
| ⚠️ Testy vs prod | `phpunit.xml:26` = **SQLite**, prod = **MySQL 8**. Ale `make test` (`Makefile:163-164`) używa MySQL `laravel_test`. Dwa różne tryby. | 🟡 |
| `make fix` / `make check` | `Makefile:168-213` — 10-krokowy pipeline lustrzany do CI | 🟢 Wzorowe |
| Czas builda obrazu | `server/Dockerfile` — 3-stage, **ale bez `--mount=type=cache` dla npm/composer** (w przeciwieństwie do `client/Dockerfile:8,26`) | 🟡 Można urwać kilka minut |
| Bazowy obraz | `dommin/php-8.5-fpm-alpine:latest` — **prywatny/zewnętrzny obraz z tagiem `latest`** (`server/Dockerfile:22,47`) | 🔴 Niepowtarzalne buildy; przy migracji na FrankenPHP trzeba to i tak przebudować |
| PHP 8.5 vs `composer.json` | `composer.json:12` wymaga `php: ^8.4`, `platform.php: 8.4.99` (`:146`), CI testuje `8.4` i `8.5` (`deploy.yml:358`), obrazy to 8.5 | 🟢 |

---

## 5. Ograniczenia analizy

1. **Produkcyjny `.env` nie jest w repo** — pochodzi z GitHub Variable `PROD_ENV` (`.github/workflows/deploy.yml:592`) / GitLab `$SERVER_ENV`. Nie mogłem zweryfikować realnych wartości `CACHE_STORE`, `SESSION_DRIVER`, `TELESCOPE_ENABLED`, `PULSE_ENABLED`, `QUEUE_CONNECTION`, `MEDIA_QUEUE`. To wpływa na oceny w 2.8, 3.2, 3.3.
2. **Nie uruchamiałem Dockera** (zgodnie z poleceniem), więc nie ma pomiarów: realnego czasu bootstrapu, zużycia pamięci per request, liczby zapytań na `/api/v1/products`. Wszystkie oceny wydajności są z analizy statycznej.
3. **Nie audytowałem `PageResource`** w całości (>850 linii) ani wszystkich 51 kontrolerów API — skupiłem się na ścieżkach wskazanych jako gorące.
4. `dommin/php-8.5-fpm-alpine:latest` jest zewnętrzny — nie wiem, jakie ma rozszerzenia poza wymienionymi w komentarzu `server/Dockerfile:45` (gd, exif, intl, redis).

---

## 6. Wnioski

**Ta aplikacja jest w nietypowo dobrej kondycji jak na kandydata do Octane** — brak `env()` poza `config/`, brak statycznego stanu, czyste konstruktory. To rzadkość.

Ale **cztery znaleziska są blokujące** i muszą zostać naprawione **przed** przełączeniem ruchu:

1. `PageRenderContext` w kontenerze (`PageController.php:114`) — wyciek danych między requestami.
2. CSP nonce w singletonie Vite (`SecurityHeaders.php:19-24`) — degradacja bezpieczeństwa.
3. Telescope w produkcyjnych zależnościach bez configu — leak pamięci.
4. Nadpisywanie `config()` w `boot()` z DB — panel administracyjny przestanie działać zgodnie z oczekiwaniami.

Największy **zysk** z migracji dla tego konkretnego repo to nie „szybszy Laravel" w ogólności, tylko trzy konkretne rzeczy: (a) `config/blocks.php` (1578 linii) parsowany raz zamiast per-request, (b) definicje HTMLPurifier bootowane raz zamiast przy każdym autosave buildera, (c) autoloader + service providery (8 własnych + ~40 pakietowych) raz na worker.

Realny plan działania → [`docs/octane-migration-plan.md`](./octane-migration-plan.md).
