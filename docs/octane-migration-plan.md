# Plan migracji: nginx + PHP-FPM → FrankenPHP (Laravel Octane) + Caddy

> **STATUS: PROPOZYCJA DO AKCEPTACJI. Nic nie zostało zaimplementowane.**
> Podstawa: [`docs/octane-migration-analysis.md`](./octane-migration-analysis.md).
> Wszystkie decyzje poniżej są uzasadnione konkretnymi znaleziskami z repo, nie ogólnikami o Octane.

---

## 1. Decyzje architektoniczne

### D1. FrankenPHP jako jeden proces (wbudowany Caddy) vs. Caddy jako osobny reverse proxy

**Stan faktyczny w repo:**

- Dev: `.docker/nginx/conf.d/default.conf:26-28` — **cały ruch idzie do Laravela**. Nie ma ani jednego `proxy_pass` do `node:3000`. Next.js jest dostępny wyłącznie bezpośrednio na `localhost:3000` (`docker-compose.yml:99`).
- Prod: `k8s/ingress.yaml:38-68` — **dwie osobne domeny**, `laravel-test.shop` → pod `client`, `admin.laravel-test.shop` → pod `server`. Routing L7 robi **Traefik**, nie nginx.
- Pod produkcyjny: `.docker/php/supervisord.prod.conf:7-25` — nginx + php-fpm w jednym kontenerze, wyłącznie po to, żeby nginx robił `fastcgi_pass 127.0.0.1:9000` (`prod.conf:37`) i serwował trzy lokalizacje statyczne (`prod.conf:11-30`).

**Kluczowy wniosek: nginx w tym projekcie nie pełni roli reverse proxy. Pełni rolę SAPI-adaptera dla FPM + prostego file servera.** To dokładnie ta rola, którą FrankenPHP eliminuje z definicji.

| | Wariant A: FrankenPHP solo (wbudowany Caddy) | Wariant B: Caddy jako osobny reverse proxy przed FrankenPHP |
|---|---|---|
| **Architektura** | 1 kontener = 1 proces. Caddy wbudowany w binarkę serwuje `public/`, `storage/` i przekazuje resztę do workerów Octane w tym samym procesie. | 2 kontenery/procesy: Caddy (TLS, routing, statyki) → HTTP → FrankenPHP (tylko PHP). |
| **Pros** | • Usuwa supervisord, nginx i cały `.docker/nginx/` z obrazu prod<br>• Zero hopa sieciowego FastCGI<br>• Jedno miejsce konfiguracji (`Caddyfile`)<br>• Prostszy graceful shutdown (jeden PID)<br>• Mniejszy obraz, szybszy start poda | • Rozdzielenie odpowiedzialności<br>• Można skalować warstwę statyczną niezależnie<br>• Łatwiej wstawić WAF/rate-limit na brzegu |
| **Cons** | • Statyki i PHP dzielą ten sam limit zasobów poda<br>• Konfiguracja Caddy „ukryta" w obrazie aplikacji | • **Odtwarza dokładnie tę złożoność, którą usuwamy** (supervisord + 2 procesy)<br>• Duplikuje warstwę, którą już mamy w Traefiku (`k8s/ingress.yaml:31`)<br>• Dodatkowy hop, dodatkowy timeout do strojenia<br>• Więcej YAML-a w `k8s/` |
| **Effort** | **S** | **M** |

**➡️ REKOMENDACJA: Wariant A — FrankenPHP solo z wbudowanym Caddy.**

Uzasadnienie oparte na repo, nie na preferencji:

1. **Terminacja TLS już jest rozwiązana i nie w tej warstwie.** `k8s/ingress.yaml:26-37` — cert-manager + ClusterIssuer `letsencrypt-prod`, Traefik terminuje TLS. `.docker/nginx/conf.d/prod.conf:1` mówi to wprost: *„HTTP only — TLS terminated at K8s Ingress"*. Dodawanie Caddy jako reverse proxy dokłada trzecią warstwę proxy (Cloudflare → Traefik → Caddy → FrankenPHP) bez żadnej nowej funkcji.
2. **Routing Laravel vs Next.js nie odbywa się w nginx.** Robi to Traefik po `Host`. Wariant B nie ma czego przejąć.
3. **Cała konfiguracja nginx prod to 64 linie**, z czego realna logika to 3 bloki `location` (`prod.conf:11-15` healthz, `:18-23` storage, `:25-30` build). Wszystkie trzy to 3-4 linijki w `Caddyfile`.
4. Wariant B wymagałby utrzymania supervisord (`.docker/php/supervisord.prod.conf`) — czyli zysk „mniej ruchomych części" znika.

**Konsekwencja dla domen:** zostawiamy dwudomenowość z `k8s/ingress.yaml`. **Nie** próbujemy przy tej migracji sklejać Laravela i Next.js pod jedną domeną — to osobny projekt (patrz D8).

---

### D2. Horizon i scheduler

**Stan faktyczny:**

- Dev: osobne kontenery `horizon` (`docker-compose.yml:29-51`) i `scheduler` (`:53-75`), profil `workers`.
- Prod: **Horizon NIE jest używany.** `k8s/server/deployment-queue.yaml:34-43` uruchamia `php artisan queue:work --tries=3 --sleep=3 --max-time=3600`. Scheduler to CronJob co minutę (`k8s/server/cronjob-scheduler.yaml:10,22`).

| | Wariant A: workery zostają jako osobne procesy/pody, **bez Octane** | Wariant B: `octane:start --workers=N` obsługuje też kolejki |
|---|---|---|
| **Architektura** | Bez zmian: `deployment-queue.yaml` i `cronjob-scheduler.yaml` dalej uruchamiają zwykłe `php artisan`. Zmienia się tylko obraz bazowy. | Kolejki wewnątrz procesu Octane. |
| **Pros** | • **Zero zmian w kolejkach** — 0 ryzyka<br>• Workery mogą skalować się niezależnie (`replicas: 2`, `deployment-queue.yaml:10`)<br>• `--max-time=3600` już chroni przed leakiem<br>• Ciężkie joby (Excel, konwersje medialibrary — analiza 2.8) izolowane od ruchu HTTP | • Mniej kontenerów |
| **Cons** | • Nadal 3 typy podów | • **Eksport Excel (`maatwebsite/excel`, ryzyko 🔴 w analizie 2.8) zabiłby pod obsługujący ruch HTTP**<br>• Konwersje Imagick (`MEDIA_QUEUE=media-conversions`) w tym samym procesie co API<br>• Utrata niezależnego skalowania<br>• `--max-time` przestaje działać jak dziś |
| **Effort** | **S** | **L** |

**➡️ REKOMENDACJA: Wariant A — workery i scheduler BEZ Octane, jako osobne pody.**

Decydujący argument z analizy: `maatwebsite/excel` + `spatie/laravel-medialibrary` z Imagick to dwa największe pożeracze pamięci w tym repo (analiza 2.8, ryzyko 🔴 i 🟡). Pod FPM peak memory umiera z procesem. W długo żyjącym workerze Octane **peak zostaje rezydentny** (PHP nie oddaje pamięci do OS). Limit poda to `512Mi` (`k8s/server/deployment.yaml:52-53`) — kilka eksportów i mamy OOMKill **poda obsługującego ruch produkcyjny**, a nie pojedynczego workera kolejki.

Dodatkowo: `deployment-queue.yaml:26` ma `terminationGracePeriodSeconds: 120` (dokończenie joba), a `deployment.yaml:26` ma `60`. Te dwa cykle życia mają różne wymagania i powinny zostać rozdzielone.

**Osobna rekomendacja (poza zakresem migracji, ale warto zaadresować):** dev używa Horizona, prod używa `queue:work`. Ta niespójność (analiza 4.3) sprawia, że nikt nie ma wglądu w kolejki na produkcji. Sugeruję ujednolicić na Horizon **po** migracji, nie w jej trakcie.

---

### D3. HTTP/2, HTTP/3, kompresja, TLS

| Warstwa | Dziś | Po migracji | Uwagi |
|---------|------|-------------|-------|
| **TLS prod** | Traefik + cert-manager (`k8s/ingress.yaml:26-37`) | **Bez zmian** | FrankenPHP dostaje HTTP na :80 wewnątrz klastra |
| **TLS dev** | ❌ **Nie działa.** `default.conf:5-6` deklaruje certy, ale `:2` to `listen 80` — brak `listen 443 ssl`. `certs/localhost.{crt,key}` i `.docker/nginx/certs/*` są martwe. | ✅ **Realny zysk.** FrankenPHP/Caddy ma `tls internal` (lokalne CA) albo może użyć istniejących `certs/localhost.*` | Wreszcie da się testować `Secure` cookies, HSTS (`SecurityHeaders.php:39-41`) i Service Workery lokalnie |
| **HTTP/2** | Traefik→browser: tak. Traefik→pod: HTTP/1.1 | Bez zmian (i to OK — h2c wewnątrz klastra nic nie daje) | — |
| **HTTP/3 / QUIC** | ❌ Brak (Traefik w k3s domyślnie bez QUIC) | 🟡 **Nie w tej migracji.** Wymagałby zmiany entrypointów Traefika + UDP/443 na LB. Osobny ticket. | FrankenPHP *potrafi* h3, ale nie jest brzegiem |
| **Kompresja** | nginx: gzip, `comp_level 6`, 7 typów MIME (`prod.conf:52-63`) | Caddy `encode zstd gzip` | **Zysk: zstd** — istotny przy payloadach Inertia (analiza 3.4: `adminTranslations` to setki KB JSON) |
| **`certs/`** | Nieużywane duplikaty w 2 miejscach | Wybrać jedno źródło (`certs/`) i podmontować do FrankenPHP w dev | Usunąć `.docker/nginx/certs/` razem z nginx |

**Uwaga o Cloudflare:** `cloudflare/cache-rules.md` opisuje reguły dla architektury **jednodomenowej**, a `k8s/ingress.yaml` wdraża **dwudomenową**. To istniejąca niespójność (analiza 1.2). **Migracja na FrankenPHP jej nie naprawia i nie pogarsza** — odnotowujemy jako osobny dług.

---

### D4. Static / media / assety

| Zasób | Dziś | Po migracji |
|-------|------|-------------|
| `public/build/*` (Vite) | `prod.conf:25-30` — `expires 1y, immutable` | Caddy `file_server` + `header /build/* Cache-Control "public, max-age=31536000, immutable"` |
| `storage/app/public/*` | `prod.conf:18-23` — alias + `expires 30d` | Caddy `handle_path /storage/*` → `root storage/app/public` + `max-age=2592000` |
| `_next/*` | Pod `client` (`k8s/client/deployment.yaml`) | **Bez zmian** — FrankenPHP tego nie dotyka |
| Media | S3/MinIO (`MEDIA_DISK=s3`) | **Bez zmian** |
| `/healthz` | `prod.conf:11-15` — nginx zwraca 200 bez PHP | Caddy `respond /healthz 200` — **nadal bez PHP**, zachowujemy semantykę liveness |

**Krytyczne:** `.docker/php/www.conf:26-27` zawiera:

```ini
php_admin_value[memory_limit] = 512M
php_admin_value[disable_functions] = "exec,passthru,shell_exec,system"
```

Dyrektywy `php_admin_value` / `php_value` są **specyficzne dla PHP-FPM i zostaną całkowicie zignorowane przez FrankenPHP**. Dotyczy to również `upload_max_filesize`, `post_max_size`, `max_execution_time`, `max_input_time`, `session.gc_maxlifetime` (`www.conf:29-33`).

➡️ **Wszystkie te wartości muszą zostać przeniesione do `php.ini`**, inaczej po migracji cicho stracimy hardening (`disable_functions`) i limity uploadu. To jest najłatwiejsze do przeoczenia miejsce w całej migracji — dlatego jest osobnym kryterium akceptacji w Etapie 3.

Uwaga: `.docker/php/php.prod.ini:8-9` już definiuje `upload_max_filesize = 64M` / `post_max_size = 64M`, więc częściowo się dublują — ale `disable_functions` **nie ma nigdzie indziej**.

---

### D5. Octane `--watch` w dev vs. `--workers`/`--max-requests` w prod

| Środowisko | Konfiguracja | Uzasadnienie |
|-----------|--------------|--------------|
| **Dev** | `octane:start --server=frankenphp --watch --workers=1 --max-requests=1` | `--max-requests=1` = zachowanie „jak FPM" → developer nie musi myśleć o stanie. `--watch` wymaga `chokidar` i musi obejmować **`config/`** (bo `config/blocks.php` ma 1578 linii i zmienia się często — analiza 2.10) oraz `app/`, `routes/`, `lang/`. Bind mount `./server:/var/www/html:cached` (`docker-compose.yml:14`) na macOS może wymagać pollingu — analogicznie do `VITE_USE_POLLING` (`vite.config.ts:55`). |
| **Prod** | `--workers=auto --max-requests=500` | `--max-requests=500` to **dokładnie ta sama wartość co dzisiejsze `pm.max_requests = 500`** (`.docker/php/www.conf:15`) — świadomie zachowujemy istniejący, sprawdzony profil recyklingu. `--workers=auto` = liczba CPU; przy limicie `1000m` (`deployment.yaml:52`) da to sensowną wartość. |
| **Pierwszy tydzień prod** | `--max-requests=100` | Konserwatywnie, dopóki nie mamy metryk pamięci (analiza 4.3 — dziś ich nie ma). Podnosić stopniowo. |

**`--max-requests` jest naszą siatką bezpieczeństwa dla wszystkich ryzyk 🟡 z analizy 2.11** (config z DB, cache uprawnień spatie, scope Sentry). Nie zastępuje poprawek, ale ogranicza promień rażenia.

**Dev — dodatkowo:** `DEBUGBAR_ENABLED=false` i `TELESCOPE_ENABLED=false` w lokalnym `.env`, bo pod `--watch` z `--max-requests=1` i tak nie dają wartości, a puchną.

---

### D6. Migracja `k8s/`

| Element | Dziś | Po migracji | Uzasadnienie |
|---------|------|-------------|--------------|
| **Liveness** | `/healthz` @ :80, nginx (`deployment.yaml:55-62`) | `/healthz` @ :80, Caddy `respond` | Bez zmian semantycznych — nadal nie dotyka PHP, więc restartuje pod tylko przy śmierci procesu |
| **Readiness** | `/up` (`deployment.yaml:64-71`) | **`/health`** → `HealthCheckController` (`routes/web.php:16`) | Analiza 4.2: `HealthCheckController.php:15-34` sprawdza DB + Redis + dysk i zwraca **503** przy degradacji, a **nie jest nigdzie używany**. Pod Octane readiness musi realnie sprawdzać, czy worker ma żywe połączenia — `/up` tego nie robi. |
| **Startup probe** | ❌ brak | ✅ **dodać** — `/up`, `failureThreshold: 30, periodSeconds: 2` | Octane bootuje aplikację przed przyjęciem ruchu (dłuższy start niż FPM). Bez startupProbe liveness może zabić pod w trakcie bootu. |
| **`preStop`** | `sleep 5` (`deployment.yaml:72-75`) | `sleep 10` | Octane musi dokończyć in-flight requesty we wszystkich workerach, nie tylko w jednym procesie FPM |
| **`terminationGracePeriodSeconds`** | `60` (`deployment.yaml:26`) | `60` — bez zmian | Wystarczające |
| **Reload po zmianie configu** | `kubectl rollout restart` (`deploy.yml:641`) | **Zostaje `rollout restart`** | Patrz niżej |
| **Zasoby** | `requests 250m/256Mi`, `limits 1000m/512Mi` (`deployment.yaml:47-53`) | `requests 500m/512Mi`, `limits 1000m/1Gi` | Workery Octane trzymają w pamięci: framework + 8 własnych providerów + ~40 pakietowych + `config/blocks.php` + definicje HTMLPurifier. 512Mi to za mało. |
| **HPA** | CPU 70% / RAM 80% (`hpa.yaml:13-25`) | CPU 70%, **RAM usunąć lub podnieść do 90%** | Pod Octane RAM jest z definicji wysokie i stabilne (rezydentny framework) — skalowanie po RAM dawałoby fałszywe sygnały |
| **`octane:reload` vs `rollout restart`** | — | **`rollout restart`** | `deploy.yml:639-641` już wymusza restart poda, bo `.env` montowany przez `subPath` nie odświeża się inaczej. `octane:reload` przez `kubectl exec` przy HPA 1→10 replik to wyścig (trzeba trafić w każdy pod). `rollout restart` jest idempotentny i już działa. **Nie komplikujemy.** |
| **`start.prod.sh`** | `config:cache` + `route:cache` + `view:cache` + `event:cache`, potem supervisord (`start.prod.sh:6-13`) | To samo, potem `exec php artisan octane:start` | **Kolejność krytyczna:** `config:cache` MUSI być przed startem Octane. Skoro `env()` nie występuje poza `config/` (analiza 2.1), jest to bezpieczne. |

**Jedno wyjątkowe zastosowanie `octane:reload`:** hook po zapisie ustawień w panelu (problem 2.4). Ale rekomendowane rozwiązanie to naprawa kodu (Etap 2), nie reload.

---

### D7. Plan wycofania (rollback jednym przełącznikiem)

**To jest warunek konieczny akceptacji planu.** Rollback musi być możliwy bez rebuilda obrazu i bez rewertu commitów.

**⚠️ AKTUALIZACJA (Etap 3, implementacja):** literalny wariant "jeden obraz, oba runtime'y, przełącznik `APP_RUNTIME`" okazał się niewykonalny bez znaczącego ryzyka. `frankenphp` w `dommin/php-8.5-frankenphp-alpine` jest dynamicznie zlinkowany z `libphp.so` i ~15 innymi bibliotekami specyficznymi dla TEGO builda PHP (`ldd /usr/local/bin/frankenphp` to potwierdza) — nie da się go czysto dołożyć do obrazu `dommin/php-8.5-fpm-alpine` bez przeciągnięcia całego zestawu współdzielonych bibliotek i ryzyka kolizji z istniejącą instalacją PHP dla FPM.

**Zaimplementowany mechanizm: dwa cele budowania (`--target`) w jednym `server/Dockerfile`, nie jeden obraz z przełącznikiem w runtime.**

```
server/Dockerfile
  ├─ stage `production`         (bez zmian) — FROM dommin/php-8.5-fpm-alpine, nginx+FPM+supervisord
  └─ stage `production-octane`  (nowy)      — FROM dommin/php-8.5-frankenphp-alpine
                                               COPY .docker/caddy/Caddyfile
                                               COPY .docker/caddy/start.sh → octane:start --workers=auto --max-requests=N
```

`docker build -f server/Dockerfile .` bez `--target` nadal buduje dzisiejszy obraz FPM — zero zmian dla istniejącego pipeline'u, dopóki CI świadomie nie zacznie budować też `--target production-octane`.

| Warstwa | Przełącznik rollbacku | Czas |
|---------|----------------------|------|
| **Docker Compose (dev)** | `docker-compose.octane.yml` nadpisuje usługę `php` w miejscu (ten sam serwis, inny `build.dockerfile`) zamiast dodawać równoległą usługę — `docker compose exec php ...` w Makefile działa niezmienione niezależnie od trybu. `make up` → FrankenPHP, `make up-fpm` → nginx/FPM. | sekundy |
| **Kubernetes (prod)** | Podmiana taga obrazu w Secrecie `{APP}-server-env` / manifeście deploymentu (osobny obraz zbudowany z `--target production-octane` vs `--target production`) + `kubectl rollout restart` | ~2 min |
| **Ostateczność** | `kubectl rollout undo deployment/{APP}-server` — poprzedni obraz to zawsze osobny, znany tag | ~60 s |

**Koszt:** brak przełącznika w runtime bez rebuildu — rollback wymaga podmiany taga obrazu (CI/CD), nie samej zmiennej środowiskowej. Zaakceptowane świadomie: i tak nie mamy dziś środowiska, na którym dałoby się bezpiecznie przetestować wariant "oba runtime'y w jednym obrazie", więc prostszy, dobrze wspierany wzorzec Dockerowy (multi-target build) jest niższym ryzykiem niż nieprzetestowany hack z linkowaniem bibliotek.

**Zysk uboczny:** oba obrazy budują się niezależnie (zweryfikowane lokalnie: `production` 237 MB, `production-octane` 269 MB, +32 MB — w granicach kryterium akceptacji Etapu 3 poniżej), więc `production-octane` nigdy nie zaśmieca obrazu FPM martwym kodem i odwrotnie.

**Warunki automatycznego rollbacku (definiowane przed Etapem 6):**
- p95 latency `/api/v1/products` > 2× baseline przez 5 min
- błędy 5xx > 1% przez 5 min
- OOMKill któregokolwiek poda `{APP}-server`
- jakikolwiek raport w Sentry/GlitchTip o niezgodności danych między requestami

---

### D8. Rzeczy świadomie POZA zakresem tej migracji

Żeby migracja nie spuchła, jawnie wykluczam:

- ❌ Sklejanie Laravela i Next.js pod jedną domeną (naprawa niespójności `cloudflare/cache-rules.md` ↔ `k8s/ingress.yaml`)
- ❌ HTTP/3 / QUIC na brzegu
- ❌ Ujednolicenie Horizon dev↔prod
- ❌ Optymalizacja `ProductController::buildAvailableFilters` (analiza 3.1 #1) — **poza jednym wyjątkiem:** musi być zmierzona jako baseline
- ❌ Optymalizacja payloadu Inertia (analiza 3.4)
- ❌ Wdrożenie Cloudflare purge API (analiza 4.4)
- ❌ Przeniesienie `PROD_ENV` z GitHub Variables do Secrets (**ale zgłaszam to jako pilne, niezależnie**)

---

## 2. Etapy wdrożenia

> Każdy etap kończy się mergowalnym, samodzielnym PR-em. Etapy 1-4 **nie zmieniają produkcji**.

---

### Etap 0 — Baseline pomiarowy

**Cel:** mieć z czym porównać. Bez tego migracja jest wiarą, nie inżynierią.

**Zakres:**
1. Zmierzyć na obecnym FPM (dev + prod):
   - p50/p95/p99 dla: `GET /api/v1/products`, `GET /api/v1/products/{slug}`, `GET /api/v1/pages/{slug}`, `GET /admin/dashboard`, `PUT /admin/pages/{page}/builder/autosave`
   - liczbę zapytań SQL per endpoint (Telescope/Debugbar lokalnie)
   - RSS poda `{APP}-server` w spoczynku i pod obciążeniem
   - czas `kubectl rollout status` (dzisiejszy deploy)
2. Zapisać w `docs/octane-baseline.md`.
3. **Zweryfikować produkcyjny `PROD_ENV`** (analiza, sekcja 5, ograniczenie #1): jaka jest realna wartość `CACHE_STORE`, `SESSION_DRIVER`, `TELESCOPE_ENABLED`, `PULSE_ENABLED`, `MEDIA_QUEUE`.

**Kryteria akceptacji:**
- [ ] `docs/octane-baseline.md` zawiera liczby dla 5 endpointów
- [ ] Potwierdzone: `TELESCOPE_ENABLED=false` na produkcji (jeśli nie — **STOP, to blocker**)
- [ ] Potwierdzone: `CACHE_STORE` jest taggable (redis), inaczej `ProductObserver.php:38` już dziś rzuca 500

**Testy:** brak zmian w kodzie — nie dotyczy.

**Effort: S** · **Ryzyko: brak**

---

### Etap 1 — Naprawa blokerów stanu (BEZ Octane)

**Cel:** usunąć 4 znaleziska 🔴 z analizy. **Wszystkie te poprawki są poprawne również pod FPM** — dlatego wchodzą przed Octane i mogą być mergowane niezależnie.

**Zakres:**

| # | Problem | Plik | Proponowane rozwiązanie |
|---|---------|------|------------------------|
| 1.1 | `app()->instance(PageRenderContext::class, …)` | `app/Http/Controllers/Api/V1/PageController.php:114` | Przekazać kontekst jawnie do `PageResource` (konstruktor lub `->additional()`), usunąć binding z kontenera. Zaktualizować `PageResource.php:421-423` i test `tests/Feature/Api/PageFeaturedProductsBlockTest.php:200`. |
| 1.2 | CSP nonce współdzielony | `app/Http/Middleware/SecurityHeaders.php:19-24` | Usunąć gałąź `else` — **bezwarunkowo** generować `bin2hex(random_bytes(16))` per request. |
| 1.3 | Telescope w `require` | `server/composer.json:25` | Przenieść `laravel/telescope` do `require-dev`. Jeśli jest potrzebny na stagingu — zostawić w `require`, ale **opublikować `config/telescope.php`** z jawnym `'enabled' => env('TELESCOPE_ENABLED', false)`. |
| 1.4 | Eksporty Excel w procesie HTTP | `maatwebsite/excel` | Audyt: wszystkie eksporty admina muszą iść przez `queue()`, nie `download()` synchronicznie. |

**Kryteria akceptacji:**
- [ ] `grep -rn "app()->instance(" server/app/` → 0 trafień
- [ ] Dwa kolejne requesty do `/admin/dashboard` zwracają **różne** wartości `nonce-` w nagłówku CSP
- [ ] `composer.json` — Telescope w `require-dev` **albo** `config/telescope.php` istnieje z domyślnym `false`
- [ ] Żaden endpoint admina nie generuje pliku Excel synchronicznie
- [ ] `make check` przechodzi w całości

**Testy:**
- Pest: `PageResource` renderuje `featured_products` z poprawną kategorią, gdy kontekst **nie** jest zbindowany globalnie
- Pest: dwa requesty w jednym teście → różne nonce
- Regresja: `tests/Feature/Api/PageFeaturedProductsBlockTest.php` przechodzi po refaktorze
- Ręcznie: publikacja strony → storefront pokazuje właściwe produkty

**Effort: M** · **Ryzyko: Średnie** (dotykamy `PageResource`, 850+ linii)

---

### Etap 2 — Ustawienia z DB: z `boot()` na lazy per-request

**Cel:** usunąć ryzyko 2.4 (4 metody nadpisujące `config()` w `boot()`).

**Zakres:**

Dotyczy: `AppServiceProvider.php:115-183` (mail), `AppServiceProvider.php:189-274` (integracje), `EcommerceServiceProvider.php:153-258` (płatności), `EcommerceServiceProvider.php:264-320` (wysyłka), `NewsletterServiceProvider.php:24-46` (dostawca newslettera).

| | Opcja A: middleware `ApplySettingsToConfig` | Opcja B: lazy gettery w gatewayach |
|---|---|---|
| **Architektura** | Nowe middleware na początku grup `web` i `api` (`bootstrap/app.php:45,52`) aplikuje `settings.*` do `config()` przy każdym requeście. Octane i tak przywraca snapshot configu między requestami. | Gatewaye (`PayUClient`, `P24Client`, …) czytają ustawienia leniwie w momencie użycia, przez dedykowany `SettingsRepository` z cache. |
| **Pros** | • Minimalna zmiana — przenosimy istniejące metody 1:1<br>• Zachowuje `config()` jako jedno źródło prawdy<br>• Działa też dla `cashier.*`, które trudno wstrzyknąć inaczej | • Architektonicznie czystsze<br>• Zero mutacji globalnego configu<br>• Testowalne bez bootowania aplikacji |
| **Cons** | • Nadal mutuje globalny config (tylko w bezpiecznym momencie)<br>• Dodaje ~4 odczyty cache per request | • **Duży refaktor** — 15 singletonów w `EcommerceServiceProvider.php:64-109`<br>• Nie rozwiązuje `cashier.*` bez obejścia<br>• Wysokie ryzyko regresji w płatnościach |
| **Effort** | **S** | **L** |

**➡️ REKOMENDACJA: Opcja A.** Przy migracji infrastrukturalnej nie chcemy jednocześnie refaktorować warstwy płatności — to najbardziej krytyczny biznesowo kod w repo (PayU, P24, Paynow, Stripe, Cashier). Opcja B jako osobny, późniejszy ticket.

Dodatkowo: `NewsletterServiceProvider.php:24-46` — zmienić `singleton()` na **`bind()`** (rozwiązywanie per-resolve zamiast raz na worker).

Dodatkowo: `Admin/OnboardingWizardController.php:342-343` czyści tylko 2 z 4 kluczy — wyrównać do `SettingsController.php:69-72`.

**Kryteria akceptacji:**
- [ ] Zmiana `payu_pos_id` w `/admin/settings` jest widoczna w **następnym** requeście (bez restartu)
- [ ] Zmiana `newsletter_provider` przełącza dostawcę bez restartu
- [ ] `AppServiceProvider::boot()` i `EcommerceServiceProvider::boot()` nie zawierają wywołań `config([...])`
- [ ] Ścieżka bez DB (np. `artisan migrate` na pustej bazie) nadal działa — zachować `try/catch (Throwable)` z `AppServiceProvider.php:180`

**Testy:**
- Pest: zapis ustawienia → drugi request w tym samym teście widzi nową wartość
- Pest: wszystkie istniejące testy płatności (PayU, P24, Paynow, Stripe) przechodzą
- Pest: `SettingsControllerTest` — flush wszystkich 4 kluczy
- Ręcznie: onboarding wizard → płatność testowa

**Effort: M** · **Ryzyko: Wysokie** (dotyka płatności — wymaga pełnej regresji)

---

### Etap 3 — Obraz Docker z FrankenPHP i przełącznikiem `APP_RUNTIME`

**Cel:** zbudować obraz z oboma runtime'ami. **Produkcja nadal na FPM.**

**Zakres:**
1. `server/Dockerfile` (stage `production`, `:47-91`) — dodać binarkę `frankenphp` obok istniejącego nginx+FPM.
2. Nowy `.docker/caddy/Caddyfile`:
   - `respond /healthz 200` (odpowiednik `prod.conf:11-15`)
   - `handle_path /storage/*` → `storage/app/public`, `max-age=2592000` (odpowiednik `prod.conf:18-23`)
   - `/build/*` → `max-age=31536000, immutable` (odpowiednik `prod.conf:25-30`)
   - blokada dot-files poza `.well-known` (odpowiednik `prod.conf:48-50`)
   - `encode zstd gzip`
   - `php_server` / worker mode
3. **`.docker/php/php.prod.ini` — przenieść z `www.conf` (patrz D4):**
   - `disable_functions = "exec,passthru,shell_exec,system"` ← **`www.conf:27`, krytyczne**
   - `memory_limit = 512M` ← `www.conf:26`
   - `max_input_time = 300` ← `www.conf:32`
   - `session.gc_maxlifetime = 1440` ← `www.conf:33`
4. ~~`.docker/php/start.prod.sh` — `case "${APP_RUNTIME:-fpm}"`~~ — **zaimplementowane inaczej, patrz D7 (aktualizacja):** osobny `.docker/caddy/start.sh` w nowym `--target production-octane`, nie case w jednym skrypcie. `config:cache` przed startem w obu ścieżkach, bez zmian.
5. `composer require laravel/octane` + `config/octane.php` z jawnym `flush`:
   ```
   flush => [
       Illuminate\Foundation\Vite::class,
       Spatie\Permission\PermissionRegistrar::class,
       // App\Services\PageBuilder\PageRenderContext::class — niepotrzebne po Etapie 1
   ]
   ```
6. Sentry: zarejestrować listenery `RequestReceived` / `RequestTerminated` resetujące scope (ryzyko 2.8).
7. `.dockerignore` / CI bez zmian.

**Kryteria akceptacji:**
- [x] `docker build -f server/Dockerfile .` przechodzi (target `production`, bez zmian) — zweryfikowane lokalnie
- [x] `docker build -f server/Dockerfile --target production-octane .` przechodzi — zweryfikowane lokalnie
- [ ] Kontener `production` zachowuje się **bit-w-bit** jak dziś (nginx+FPM) — niezmieniony, brak regresji z definicji
- [ ] Kontener `production-octane` startuje i odpowiada na `/up` — **do zweryfikowania w CI, nie lokalnie** (buildy produkcyjne tylko przez GitHub/GitLab Actions)
- [ ] **`php -i | grep disable_functions` w obu obrazach zwraca `exec,passthru,shell_exec,system`** ← weryfikacja D4, do potwierdzenia w CI
- [ ] `php -i | grep memory_limit` → `512M` w obu obrazach
- [ ] `/healthz` zwraca 200 bez uruchamiania PHP w obu obrazach
- [x] Rozmiar obrazu wzrósł o < 80 MB — zmierzone: 237 MB (`production`) → 269 MB (`production-octane`), **+32 MB**

**Testy:**
- Smoke: `curl /healthz`, `/up`, `/health`, `/storage/<plik>`, `/build/<asset>` — w obu trybach identyczne kody i nagłówki `Cache-Control`
- `curl -H "Accept-Encoding: zstd"` → `Content-Encoding: zstd` w trybie octane
- Upload pliku 60 MB przechodzi, 70 MB odrzucony (limit 64M) — w obu trybach

**Effort: M** · **Ryzyko: Średnie**

---

### Etap 4 — Dev na FrankenPHP (profile compose)

**Cel:** developerzy pracują na docelowym runtime. Produkcja bez zmian.

**Zakres (zaimplementowane — patrz D7 aktualizacja dla uzasadnienia):**
1. ~~`docker-compose.yml` — usługa `nginx` dostaje `profiles: [fpm]`~~ — zamiast tego: `docker-compose.octane.yml`, plik nakładkowy nadpisujący usługę `php` w miejscu (`build.dockerfile`, porty 80/443, `OCTANE_SERVER=frankenphp`), a nie osobna równoległa usługa. `nginx` w bazowym `docker-compose.yml` zostaje bez zmian — po prostu nie jest uruchamiana w trybie octane.
2. Caddyfile dev (`.docker/frankenphp/Caddyfile`) z `--watch --workers=1 --max-requests=1` w `.docker/frankenphp/supervisord.conf`.
3. TLS w dev: `certs/localhost.{crt,key}` → FrankenPHP (**pierwszy raz HTTPS lokalnie działa** — patrz D3). ✅ zweryfikowane: `https://localhost/up` zwraca 200, TLS 1.3, HTTP/2.
4. Vite (`:5173`) i HMR — bez zmian.
5. `docker-compose.octane.yml` nadpisuje `API_URL` usługi `node` na `http://php/api/v1` (ta sama nazwa usługi w obu trybach — nie trzeba aliasu).
6. `Makefile`:
   - `up` → domyślnie `docker compose -f docker-compose.yml -f docker-compose.octane.yml up` (FrankenPHP)
   - nowy target `up-fpm` → bazowy `docker-compose.yml` (rollback dla developera)
   - pozostałe targety (`shell`, `check`, `migrate`, ...) bez zmian — działają na `docker compose exec php ...` niezależnie od trybu, bo to wciąż ta sama usługa/kontener
7. `.ai/guide.md` + `docs/` — do zrobienia.

**Kryteria akceptacji:**
- [ ] `make up && make fresh-seed` → działający CMS z danymi na FrankenPHP
- [ ] `make up-fpm` → to samo na nginx+FPM
- [ ] HMR admin SPA działa (zmiana `.tsx` → przeładowanie bez restartu)
- [ ] `--watch` reaguje na zmiany w `app/`, `routes/`, **`config/`** (w tym `config/blocks.php`), `lang/`
- [ ] `https://localhost` działa lokalnie
- [ ] `make check` przechodzi (10/10) w trybie octane
- [ ] `make e2e` (Playwright, `Makefile:303-304`) przechodzi

**Testy:**
- Pełny `make check` — w tym `scripts/check-blocks-contract.sh` (`Makefile:206-207`)
- E2E Playwright: przejście checkout end-to-end
- Ręcznie: page builder — dodanie sekcji, bloku, autosave, publikacja, podgląd na storefront
- Ręcznie: zmiana `config/blocks.php` → `--watch` przeładowuje

**Effort: M** · **Ryzyko: Niskie** (izolowane do dev)

---

### Etap 5 — Testy wycieku stanu między requestami

**Cel:** dowieść, że ryzyka 🟡 z analizy 2.11 są zamknięte. **To jest bramka jakości przed produkcją.**

**Zakres — nowa suite `tests/Feature/Octane/`:**

| Test | Weryfikuje | Znalezisko |
|------|-----------|------------|
| Dwa requesty `?locale=pl` → `?locale=en` w jednym procesie → różne tłumaczenia produktu | `FlushLocaleState` faktycznie działa; brak wycieku `HasTranslations` | 2.9 |
| Request A: `/api/v1/pages/kategoria-x`, Request B: `/api/v1/pages/kategoria-y` → różne `featured_products` | `PageRenderContext` nie wycieka | 2.2 |
| Dwa requesty `/admin/*` → różne `nonce` w CSP | Vite nonce | 2.3 |
| Request uwierzytelniony jako user A, potem jako user B → brak wycieku `auth()` | `FlushAuthenticationState` | ogólne |
| Zmiana roli usera → uprawnienia odświeżone w następnym requeście | `PermissionRegistrar` cache | 2.8 |
| Zapis `settings.payments` → następny request używa nowej wartości | Etap 2 | 2.4 |
| Sentry: wyjątek w requeście B nie zawiera breadcrumbs z requestu A | scope Sentry | 2.8 |
| N requestów pod rząd → RSS procesu nie rośnie liniowo | leak detection | 2.8 |

**Kryteria akceptacji:**
- [ ] Wszystkie 8 testów przechodzi pod FrankenPHP
- [ ] Testy są w `make check` (`Makefile:190-213`) i w `.github/workflows/deploy.yml`
- [ ] Test pamięci: po 500 requestach do `/api/v1/products` RSS wzrósł o < 20%
- [ ] Pełna suite Pest przechodzi (`--parallel`)

**Testy:** to *są* testy.

**Effort: M** · **Ryzyko: Niskie**

---

### Etap 6 — Staging na Octane

**Cel:** produkcyjna konfiguracja pod realnym ruchem, ale bez ryzyka biznesowego.

**Zakres:**
1. Osobny namespace / `k8s/ingress-dev.yaml` (sslip.io, `:30-49`) z `APP_RUNTIME=octane`.
2. Zaktualizowane probe'y (D6): startupProbe `/up`, liveness `/healthz`, readiness **`/health`**.
3. `preStop: sleep 10`, zasoby `500m/512Mi` → `1000m/1Gi`.
4. HPA — usunąć metrykę RAM.
5. `--workers=auto --max-requests=100` (konserwatywnie).
6. Test obciążeniowy (k6/vegeta) na endpointach z Etapu 0.
7. Minimum 5 dni obserwacji.

**Kryteria akceptacji:**
- [ ] p95 dla wszystkich 5 endpointów z Etapu 0 **nie gorsze** niż baseline
- [ ] p95 `PUT /admin/pages/{page}/builder/autosave` **istotnie lepsze** (spodziewany zysk: HTMLPurifier bootuje raz — analiza 3.1 #10)
- [ ] `GET /api/v1/pages/{slug}` lepsze (spodziewany zysk: `config/blocks.php` — analiza 2.10)
- [ ] Zero OOMKill przez 5 dni
- [ ] RSS poda stabilny (bez trendu wzrostowego)
- [ ] Zero zdarzeń w Sentry o niespójności danych
- [ ] Rolling deploy z `maxUnavailable: 0` bez utraty requestów (weryfikacja pętlą `curl` w trakcie deployu)
- [ ] `APP_RUNTIME=fpm` na stagingu przywraca stary runtime w < 2 min

**Testy:**
- k6: 5 min @ 50 rps na `/api/v1/products`
- E2E Playwright przeciw stagingowi
- Ręcznie: pełen checkout z płatnością sandbox (PayU + P24 + Stripe)
- Ręcznie: page builder — edycja, autosave, publikacja, podgląd
- Ręcznie: zmiana ustawień SMTP + test maila
- **Chaos:** `kubectl delete pod` w trakcie ruchu → brak 5xx

**Effort: M** · **Ryzyko: Niskie** (staging)

---

### Etap 7 — Produkcja

**Cel:** przełączenie ruchu produkcyjnego.

**Zakres:**
1. **Okno serwisowe** poza szczytem, z osobą dyżurną.
2. `PROD_ENV` (GitHub Variable, `deploy.yml:592`) → dodać `APP_RUNTIME=octane`, `OCTANE_MAX_REQUESTS=100`.
3. `kubectl rollout restart deployment/{APP}-server`, obserwacja `rollout status`.
4. 60 min aktywnej obserwacji, potem 48 h zwiększonej czujności.
5. Po 7 dniach stabilności: `OCTANE_MAX_REQUESTS` 100 → 500 (wyrównanie do dzisiejszego `pm.max_requests`, `www.conf:15`).

**Kryteria akceptacji:**
- [ ] Rollout bez utraty requestów
- [ ] p95 nie gorsze niż baseline przez 48 h
- [ ] Zero OOMKill przez 7 dni
- [ ] Kolejki (`{APP}-queue`) działają bez zmian — nie były ruszane (D2)
- [ ] Scheduler CronJob wykonuje się co minutę
- [ ] Zmiana ustawień w panelu działa natychmiast (weryfikacja Etapu 2 na produkcji)
- [ ] **Procedura rollbacku przetestowana na produkcji** (przełączyć na `fpm`, zweryfikować, wrócić na `octane`) — w oknie serwisowym

**Testy:**
- Syntetyczny monitoring (Uptime Kuma, `docker-compose.ops.yml:23-30`) — bez alertów
- Ręcznie: jedna realna transakcja testowa
- Ręcznie: publikacja strony przez edytora
- Dashboard Sentry/GlitchTip — brak nowych typów błędów

**Effort: S** · **Ryzyko: Wysokie** (produkcja — mitygowane D7)

---

### Etap 8 — Sprzątanie (nie wcześniej niż 14 dni po Etapie 7)

**Cel:** usunąć martwy kod FPM.

**Zakres:**
1. Usunąć: `.docker/nginx/` (cały katalog), `.docker/php/supervisord.conf`, `.docker/php/supervisord.prod.conf`, `.docker/php/www.conf`, `.docker/nginx/certs/`.
2. `server/Dockerfile` — usunąć `apk add nginx`, supervisord, gałąź `fpm` ze `start.prod.sh`.
3. `docker-compose.yml` — usunąć usługę `nginx` i profil `fpm`, `Makefile` — usunąć `up-fpm`.
4. Zaktualizować: `.ai/guide.md`, `docs/architecture*`, `docs/deployment*`, `server/docs/DEVELOPER_GUIDE.md`.
5. Zamknąć `docs/octane-baseline.md` sekcją „przed/po".

**Kryteria akceptacji:**
- [ ] `grep -ri "php-fpm\|fastcgi\|supervisor" --include="*.yml" --include="*.md" --include="Dockerfile" .` → tylko historyczne wzmianki w docs
- [ ] Obraz produkcyjny zmniejszył się o ≥ 40 MB
- [ ] `make check` przechodzi
- [ ] Dokumentacja opisuje wyłącznie FrankenPHP

**Testy:** pełny `make check` + E2E + smoke prod.

**Effort: S** · **Ryzyko: Niskie**

---

## 3. Podsumowanie etapów

| Etap | Nazwa | Effort | Ryzyko | Dotyka prod? |
|------|-------|--------|--------|--------------|
| 0 | Baseline pomiarowy | S | brak | ❌ |
| 1 | Naprawa blokerów stanu | M | Średnie | ❌ (ale poprawki są wartościowe same w sobie) |
| 2 | Ustawienia z DB → lazy | M | **Wysokie** | ❌ |
| 3 | Obraz z FrankenPHP + `APP_RUNTIME` | M | Średnie | ❌ |
| 4 | Dev na FrankenPHP | M | Niskie | ❌ |
| 5 | Testy wycieku stanu | M | Niskie | ❌ |
| 6 | Staging na Octane | M | Niskie | ❌ |
| 7 | **Produkcja** | S | **Wysokie** | ✅ |
| 8 | Sprzątanie | S | Niskie | ✅ |

**Bramki (gate):**
- Etap 3 nie startuje, dopóki Etapy 1 i 2 nie są zmergowane.
- Etap 6 nie startuje, dopóki Etap 5 nie jest zielony w CI.
- Etap 7 nie startuje, dopóki Etap 6 nie ma 5 dni bez incydentu.
- Etap 8 nie startuje wcześniej niż 14 dni po Etapie 7.

---

## 4. Czego ta migracja NIE naprawi

Uczciwie, żeby nie było rozczarowania: **największe wąskie gardło wydajnościowe tego CMS-a nie jest w runtime PHP.**

1. `ProductController::buildAvailableFilters()` (`app/Http/Controllers/Api/V1/ProductController.php:463-613`) robi `->get()` na **niepaginowanym** zbiorze z 5 zagnieżdżonymi eager loadami przy **każdym** żądaniu listingu produktów. Octane tego nie przyspieszy ani o procent — to koszt DB + hydracji modeli.
2. `HandleInertiaRequests::share()` (`:46-84`) wysyła tłumaczenia **wszystkich** locale w **każdej** odpowiedzi Inertia. Octane nie zmniejszy payloadu.
3. `ProductController::related()` (`:313`) używa `->inRandomOrder()` — `ORDER BY RAND()` w MySQL.
4. Luki w inwalidacji cache (analiza 4.4): brak Cloudflare purge, `admin_translations_v3` inwalidowany przez ręczny bump wersji w kodzie, publikacja strony nie unieważnia niczego.

**Realny, mierzalny zysk z Octane w tym repo** to trzy konkretne rzeczy:
- `config/blocks.php` (1578 linii) parsowany **raz na worker** zamiast per-request
- definicje HTMLPurifier (`config/purifier.php:25`) bootowane **raz** zamiast przy każdym autosave page buildera
- autoloader + 8 własnych providerów + ~40 pakietowych bootowanych **raz** zamiast per-request

Największy zysk zobaczymy na `PUT /admin/pages/{page}/builder/autosave` i `GET /api/v1/pages/{slug}`. Na `GET /api/v1/products` — niewielki, bo ten endpoint jest zdominowany przez punkt 1 powyżej.

**Sugestia:** rozważyć, czy punkty 1-2 nie powinny być zrobione **przed** migracją. Dają większy zysk mniejszym nakładem i mniejszym ryzykiem.
