# Page Builder — ocena modelu tworzenia stron

**Data:** 2026-08-20
**Zakres:** Faza 0 (weryfikacja hipotez) + Faza 1 (ocena redaktor/deweloper) + Faza 2 (propozycja) + Faza 3 (pierwsza partia wdrożenia, patrz "Log wdrożenia" na końcu dokumentu).
**Status:** Faza 3 częściowo wdrożona — grupa A (bez migracji) w większości gotowa, grupa B (HomepageSection/PageModule/ContentEntry) wdrożona, grupa C (kontrakt API) częściowo. Canvas i pełna separacja draft/live pozostają do zrobienia.

## Zastrzeżenie metodyczne — co NIE zostało zweryfikowane

Kontenery Docker były wyłączone przez cały czas analizy (`docker compose ps` → `0 services`).
Zgodnie z zasadą Docker-first **nie uruchamiałem niczego na hoście**. W konsekwencji:

- **nie uruchomiłem** `make check`, `php artisan test`, `scripts/check-blocks-contract.sh`,
- **nie zmierzyłem** realnej liczby zapytań SQL na stronę (liczby zapytań poniżej to analiza statyczna kodu, nie pomiar),
- **nie policzyłem** rekordów w bazie po seedach — liczby rekordów wyprowadzam z tego, że **żaden seeder nie tworzy** danego bytu (grep po `database/seeders` na nazwach modeli i tabel: zero trafień),
- **nie przeklikałem** UI — liczby kliknięć to rekonstrukcja z kodu komponentów, nie pomiar.

Wszystko poniżej opatrzone `plik:linia` jest zweryfikowane w kodzie. Reszta jest oznaczona jako
„niezweryfikowane".

---

## 1. Werdykt

| Wymiar | Ocena | Uzasadnienie w jednym zdaniu |
|---|---|---|
| **Prostota dla redaktora** | **4/10** | Model danych jest sensowny (Sekcja → Blok), ale panel bloków mówi po angielsku, selecty pokazują surowe wartości maszynowe, a autozapis publikuje na żywo bez ostrzeżenia. |
| **Intuicyjność UI** | **5/10** | Bardzo dużo dobrej mechaniki (nawigator, inspektor, iframe realnego frontu, undo/redo, autosave, health), ale trzy równoległe tryby widoku i żargon („Inspektor", „Slug", „Metafield", „Global Slot") przeciążają nietechnicznego użytkownika. |
| **Rozszerzalność dla dewelopera** | **7/10** | Najmocniejsza część: deklaratywny rejestr + snapshot + codegen + dedykowany job CI (`blocks-contract`) realnie blokuje rozjazd enum ↔ config ↔ registry. Minus: dwa repo obowiązkowo, ~7 miejsc do dotknięcia, a oficjalna checklista w `DEVELOPER_GUIDE.md` jest nieaktualna i prowadzi do zielonego kodu, który wywali CI. |
| **Odporność na błędy** | **6/10** | Bardzo dobra na poziomie kontraktu i renderu (walidacja server-side, sanitizery, `BlockErrorBoundary`, optimistic locking 409). Słaba na poziomie treści: brak separacji draft/live, martwy cache stron, komunikaty walidacji w formie `snapshot.sections.0.blocks.2.configuration.cta_url`. |

**Zdanie podsumowujące:** to nie jest „przerost architektury" w sensie, w jakim brzmi hipoteza H1 —
rdzeń (Section → Block → BlockRelation) jest czysty i dobrze przetestowany. Problem jest inny i węższy:
**wokół działającego rdzenia narosła warstwa bytów, configów i serwisów, których nikt nie wywołuje**,
a warstwa prezentacji dla redaktora nigdy nie została zlokalizowana ani odżargonizowana.

---

## 2. Weryfikacja H1–H4

### H1 — „Przerost pojęć: redaktor styka się z ~10 bytami" → **CZĘŚCIOWO OBALONA**

Redaktor **nie** styka się z 10 bytami. W builderze widzi realnie **trzy**: Sekcja, Blok, Szablon sekcji.
Z pozostałych: dwa są w osobnych ekranach menu (Reusable Blocks, Global Slots), a **cztery są martwe**
i nie da się ich zobaczyć ani stworzyć z UI. Szczegóły w mapie bytów (sekcja 3).

Dowody na martwe byty:

- **`HomepageSection`** — model deklaruje `#[Table(name: 'homepage_sections')]`
  ([HomepageSection.php:26](server/app/Models/HomepageSection.php:26)), ale **migracja tworząca tę tabelę nie istnieje**
  (`ls server/database/migrations | grep homepage_section` → pusto). Jedyne referencje to własny enum
  ([HomepageSectionTypeEnum.php:7](server/app/Enums/HomepageSectionTypeEnum.php:7)). Zero kontrolerów, zero tras, zero UI, zero renderu.
- **`ContentEntry`** — jedyni pisarze/czytelnicy to `PagePresetService`
  ([PagePresetService.php:30,82,91](server/app/Services/PagePresetService.php:30)) i `PageCacheService`
  ([PageCacheService.php:112](server/app/Services/PageCacheService.php:112)). **`PagePresetService` nie ma żadnego wywołania**
  (grep po `app/`, `routes/` → zero poza własnym plikiem), a `PageCacheService::getCachedPage()` też nie ma
  wywołań. Efekt uboczny: `StorePageRequest` wymaga `module_config.content_id` z regułą
  `exists:content_entries,id` ([StorePageRequest.php](server/app/Http/Requests/Admin/Cms/StorePageRequest.php)), więc
  **strony typu „module/content" nie da się utworzyć z panelu** — tabela jest zawsze pusta.
- **`PageModule` / `ModuleLayout`** — pełny `ModuleRegistryService` z `sync()`, `all()`, `get()`
  ([ModuleRegistryService.php](server/app/Services/ModuleRegistryService.php)), ale **serwis nie ma wywołań** poza
  własnym plikiem, a storefront w ogóle nie czyta tych tabel: `ModuleRenderer` to zwykły `switch` po
  stringu `page.module_name` ([module-renderer.tsx:63](client/components/page-builder/module-renderer.tsx:63)).
  Kolumny `pages.page_module_id` i `pages.module_layout_id` nie są nigdzie ustawiane ani czytane
  (grep: tylko definicje relacji w modelach).

Byty **żywe**, ale ze zdublowaną funkcją:

- **`SectionTemplate`** (DB, per-user + global) — [SectionTemplateController.php](server/app/Http/Controllers/Admin/Cms/SectionTemplateController.php)
  vs. **6 szablonów zaszytych na sztywno w TSX**
  ([section-templates-dialog.tsx:22](server/resources/js/features/page-builder/components/section-templates-dialog.tsx:22))
  vs. **`config/cms/section_presets.php`** (czytany tylko przez martwy `PagePresetService`)
  vs. **`config/cms/block_patterns.php`** — 5,7 KB configu, **zero konsumentów** (grep `cms.block_patterns` → 0).
  To **cztery** równoległe implementacje tego samego pomysłu „gotowy kawałek strony".
- **`config/cms/section_layouts.php`** i **`config/cms/section_variants.php`** — zero konsumentów
  (grep `cms.section_layouts` / `cms.section_variants` → 0); prawdziwe źródło to `layouts`/`variants`
  wewnątrz `config/cms/sections.php`.
- **`config/cms/blocks.php`** — komentarz mówi „Block type registry", ale plik mapuje `config('cms.sections')`,
  czyli **typy sekcji, nie bloków** ([config/cms/blocks.php](server/config/cms/blocks.php)). Zero konsumentów.
- **Powiązany bug**: `BlockMediaResolver::resolveInConfiguration()` robi
  `config('cms.sections.'.$blockType)` ([BlockMediaResolver.php:23](server/app/Services/BlockMediaResolver.php:23))
  — podaje **typ bloku** do configu **sekcji** i szuka klucza `fields`, którego `config/cms/sections.php`
  w ogóle nie ma. Metoda jest **no-opem dla każdego typu bloku**. (Nie powoduje regresji — media i tak
  chodzą przez `BlockRelation.metadata.url`, patrz [hero-banner.tsx:14](client/components/page-builder/blocks/hero-banner.tsx:14) —
  ale to martwy kod udający działającą funkcję.)

**Werdykt H1:** przerost jest realny, ale nie tam, gdzie zakładała hipoteza. To nie „redaktor tonie w 10 bytach",
tylko **„repo trzyma 4 martwe modele, 4 martwe pliki configu, 3 martwe serwisy i 4 równoległe implementacje szablonów"**.

### H2 — „Dwa niezależne renderery tej samej treści" → **POTWIERDZONA, ale problem jest większy: są trzy i pół**

Zweryfikowane implementacje wizualizacji tego samego bloku:

1. **Storefront** — `blockRegistry` z 30 komponentami, lazy `next/dynamic`
   ([block-registry.tsx](client/components/page-builder/block-registry.tsx)).
2. **Canvas w adminie** — `canvas-block-preview.tsx`, 44,6 KB, **osobny render dla wszystkich 30 typów**
   + `FallbackPreview` ([canvas-block-preview.tsx:1168-1245](server/resources/js/features/page-builder/components/canvas-block-preview.tsx:1168)).
   To pełna, niezależna reimplementacja — nie uproszczony podgląd.
3. **Miniatury SVG w karcie bloku** — `block-thumbnail.tsx`, 11,1 KB
   ([block-thumbnail.tsx:410](server/resources/js/features/page-builder/components/block-thumbnail.tsx:410)).
4. **Osobny zestaw miniatur w pickerze** — `BLOCK_THUMBNAILS` w
   [block-type-picker.tsx:443](server/resources/js/features/page-builder/components/block-type-picker.tsx:443),
   **niezależny od punktu 3** i pokrywający tylko **16 z 30** typów.

**Gdzie podgląd rozjeżdża się z produkcją (zweryfikowane):**

- **`data_strategy: Server`** (5 bloków) i **`Hybrid`** (2 bloki) — canvas nie robi żadnych zapytań, więc
  `featured_products` w trybie `filter_mode=featured`, `featured_posts` z `source=latest`,
  `brands_slider` z `source=all` i `map` z `store_id` pokazują w adminie statyczne atrapy, a na produkcji
  dane z bazy, doklejane dopiero w `PageResource`
  ([PageResource.php — `resolveAutoSourceFeaturedProducts` / `resolveAutoSourcePosts` / `resolveAutoSourceBrands` / `resolveMapBlockStores`](server/app/Http/Resources/Api/V1/PageResource.php)).
- **`context_dependencies`** — jedyny blok z zależnością kontekstową to `featured_products`
  (`['currentCategory','currentCollection']`, [config/blocks.php:227](server/config/blocks.php:227)); kontekst rozwiązuje
  `PageRenderContextResolver` po stronie API ([PageController.php](server/app/Http/Controllers/Api/V1/PageController.php)).
  Canvas nie ma pojęcia o kontekście — z definicji pokaże co innego.
- **Marginesy/warianty sekcji** — produkcja liczy klasy z `sectionVariantClasses`/`sectionPaddingClasses`
  z `client/components/composition/styles` ([section-renderer.tsx](client/components/page-builder/section-renderer.tsx));
  canvas ma własne, ręcznie napisane klasy Tailwind. Żaden test nie porównuje tych dwóch zestawów.
- **`_custom_css`, `_custom_classes`, `_animation`, lazy-load sekcji** — obsługiwane wyłącznie w
  `SectionRenderer` na storefroncie; canvas ich nie renderuje.
- **Tokeny motywu** — storefront czyta `ThemeResource` z `var(--primary)` itd.; canvas używa tokenów
  shadcn panelu admina. Ten sam blok ma inne kolory w adminie i na sklepie z założenia.

**Podgląd na realnym `client/` — ISTNIEJE i JEST wpięty (to obala część hipotezy):**

- `PagePreviewService::createToken()` (SHA-256, TTL) ([PagePreviewService.php:15](server/app/Services/PagePreviewService.php:15)),
- endpoint `previewUrl` generuje URL do frontu z tokenem, TTL 30 min
  ([PageBuilderController.php:102-110](server/app/Http/Controllers/Admin/Cms/PageBuilderController.php:102)),
- API honoruje `?preview_token=` i renderuje wersję nieopublikowaną
  ([PageController.php:42-60](server/app/Http/Controllers/Api/V1/PageController.php:42)),
- builder ładuje ten URL do **iframe z przełącznikiem desktop/tablet/mobile** i statusem „aktualny/nieaktualny"
  ([responsive-preview-panel.tsx](server/resources/js/features/page-builder/components/responsive-preview-panel.tsx),
  wpięte w [page-builder.tsx:612-645](server/resources/js/features/page-builder/components/page-builder.tsx:612)),
- iframe odświeża się po każdym autozapisie ([builder.tsx:215](server/resources/js/pages/admin/cms/pages/builder.tsx:215)).

**Werdykt H2:** hipoteza potwierdzona co do istnienia dwóch niezależnych rendererów, ale **konkluzja
odwrotna do oczekiwanej**: kanoniczny podgląd (iframe realnego frontu) już działa i jest domyślnie
widoczny w trybie „cards". Canvas (44,6 KB) to **duplikat, który utrzymujemy równolegle do działającego
rozwiązania** — to on jest kandydatem do usunięcia, nie odwrotnie.

**Czego CI NIE pilnuje (istotne):** wyeksportowany snapshot zawiera per blok tylko
`type`, `schema`, `data_strategy`, `context_dependencies`, `allowed_children`
(zweryfikowane: klucze w `tests/Unit/PageBuilder/snapshots/blocks.schema.json`).
**Poza kontraktem są**: `name`, `description`, `icon`, `category`, `allowed_relations`, `business_rules`.
Czyli literówka w `allowed_relations` albo kategoria spoza `CATEGORY_LABELS` przejdzie CI.

### H3 — „Panel bloków nie jest przetłumaczalny" → **POTWIERDZONA, z jedną poprawką**

**Poprawka:** *chrome* buildera **jest** przetłumaczony — `lang/pl/admin.php` ma sekcję `builder`
z ~135 kluczami ([lang/pl/admin.php:1069](server/lang/pl/admin.php:1069)), ładowaną przez
`HandleInertiaRequests::loadAdminTranslations()` z plików `lang/*/admin.php`
(nie z tabeli `translations` — grupa `builder` nie występuje w `TranslationSeeder`).

**Ale zawartość paneli bloków jest w 100% angielska i nietłumaczalna:**

| Co | Ile | Dowód |
|---|---|---|
| `name` bloku (nagłówek w pickerze i karcie) | 30 | `config/blocks.php`, renderowane surowo przez `blockLabels` w [page-builder.tsx:308](server/resources/js/features/page-builder/components/page-builder.tsx:308) |
| `description` bloku | 30 | [block-type-picker.tsx:587](server/resources/js/features/page-builder/components/block-type-picker.tsx:587) |
| `label` / `placeholder` / `description` pól schematu | **262** | policzone ze snapshotu; renderowane jako `s.label ?? fieldKey` — **bez `__()`** ([string-field.tsx:24](server/resources/js/features/page-builder/components/dynamic-block-form/string-field.tsx:24), [number-field.tsx:12](server/resources/js/features/page-builder/components/dynamic-block-form/number-field.tsx:12), [boolean-field.tsx:20](server/resources/js/features/page-builder/components/dynamic-block-form/boolean-field.tsx:20), [repeater-field.tsx:47](server/resources/js/features/page-builder/components/dynamic-block-form/repeater-field.tsx:47)) |
| Surowe wartości enumów w selectach | **86** | `{s.enum.map(opt => <SelectItem>{opt}</SelectItem>)}` — [string-field.tsx:42-46](server/resources/js/features/page-builder/components/dynamic-block-form/string-field.tsx:42). Redaktor widzi `left-aligned`, `social-proof`, `brand`, `flush` zamiast etykiet. |
| `enumLabels` | zdefiniowane **1 raz** na 26 selectów, i **nigdy nie odczytywane** | [config/blocks.php:240](server/config/blocks.php:240); grep `enumLabels` w `resources/js` i `client/` → 0 trafień. Pole jest martwe. |
| Etykiety kategorii w pickerze | 8 | `CATEGORY_LABELS` na sztywno, [block-type-picker.tsx:472](server/resources/js/features/page-builder/components/block-type-picker.tsx:472) |
| Placeholder selecta | 1 wzorzec × 26 | `` `Select ${label.toLowerCase()}…` `` — [string-field.tsx:38](server/resources/js/features/page-builder/components/dynamic-block-form/string-field.tsx:38) |
| Komunikaty `page-health` | 6 tytułów + 6 opisów | całe [page-health.ts](server/resources/js/features/page-builder/page-health.ts) po angielsku, bez `__()` |
| Toasty w builderze | 8 | `toast.success('Page builder saved successfully')` itd. — [builder.tsx](server/resources/js/pages/admin/cms/pages/builder.tsx) |
| Breadcrumbs buildera | 4 | `'CMS' / 'Pages' / … / 'Builder'` — [builder.tsx:116-121](server/resources/js/pages/admin/cms/pages/builder.tsx:116) |
| Komunikaty walidacji bloków | ~15 wzorców | [BlockConfigurationValidator.php](server/app/Services/PageBuilder/BlockConfigurationValidator.php) — sklejane stringi, `__()` użyte tylko w `lang/*/page_builder.php` dla 2 reguł biznesowych |

**Razem ≥ 420 stringów widocznych dla redaktora, których nie da się przetłumaczyć bez zmiany kodu** —
w CMS-ie, który ma pełne i18n dla treści (`spatie/laravel-translatable`), tabele `locales`/`translations`
i przetłumaczony chrome panelu.

### H4 — „Żargon deweloperski w UI redaktora" → **POTWIERDZONA**

Kompletna lista terminów widocznych dla nietechnicznego użytkownika:

| Termin w UI | Gdzie | Propozycja po polsku |
|---|---|---|
| `Slug` | [lang/pl/admin.php:117,315](server/lang/pl/admin.php:117) (`'slug' => 'Slug'` — „przetłumaczone" na siebie) | **Adres strony** (+ podgląd pełnego URL pod polem) |
| `Metafield` / „Dodaj metafield" / „Definicje metafields" | [lang/pl/admin.php:1205-1240](server/lang/pl/admin.php:1205) | **Pole dodatkowe** / **Dodaj pole dodatkowe** |
| `Namespace` („Przestrzeń nazw (namespace)") | tamże | **Grupa pól** |
| `Inspektor` | [lang/pl/admin.php:1101](server/lang/pl/admin.php:1101) | **Ustawienia** (panel po prawej) |
| `Health` / „Zdrowie" | tamże | **Sprawdzenie strony** |
| `Global Slot` (pozycja w menu bocznym) | [app-sidebar.tsx](server/resources/js/components/app-sidebar.tsx), [global-slots/index.tsx](server/resources/js/pages/admin/cms/global-slots/index.tsx) | **Wstawki globalne** (paski nad/pod treścią na całym sklepie) |
| `Reusable Block` / „Save to Library" | [block-card.tsx:341](server/resources/js/features/page-builder/components/block-card.tsx:341) | **Blok współdzielony** / **Zapisz do biblioteki** |
| `Block relation` / „Linked Content" | [dynamic-block-form.tsx:92](server/resources/js/features/page-builder/components/dynamic-block-form.tsx:92) | **Powiązana treść** (dobrze — tylko `relation_key` przecieka w błędach) |
| `Canonical URL` | [seo-panel.tsx:386](server/resources/js/components/seo-panel.tsx:386) | **Adres kanoniczny (oryginał tej treści)** |
| `meta_robots` / `Robots` | [seo-panel.tsx:76](server/resources/js/components/seo-panel.tsx:76) | **Widoczność w Google** |
| `Layout` / `Variant` sekcji | [lang/pl/admin.php:1085](server/lang/pl/admin.php:1085) | **Szerokość** / **Styl tła** (już częściowo: „Szerokość / Układ") |
| `flush`, `contained`, `full-width`, `left-aligned`, `social-proof`, `brand`, `muted` | surowe wartości enumów w selectach ([string-field.tsx:44](server/resources/js/features/page-builder/components/dynamic-block-form/string-field.tsx:44)) | pełne etykiety przez `enumLabels` |
| `snapshot.sections.0.blocks.2.configuration.cta_url` | komunikaty błędów z [BlockConfigurationValidator.php:84](server/app/Services/PageBuilder/BlockConfigurationValidator.php:84) | **„Sekcja 1 → blok »Hero« → pole »Adres przycisku«"** |
| `Payload` | brak w page builderze (tylko w Formularzach — `FormSubmission.payload`) | **Przesłane dane** |
| `Data strategy`, `Context dependency`, `Schema`, `Module layout` | **niewidoczne dla redaktora** — tylko config/kod | — |
| `Custom HTML` / `Custom CSS` | picker bloków + panel Advanced | zostaw (za permisją `cms.custom_html.manage`), ale opisz: **„HTML własny (dla programisty)"** |

---

## 3. Mapa bytów treści

„Rekordy w seedach" = wynik grepu po `server/database/seeders` na nazwie modelu i nazwie tabeli.
Zero trafień = seeder nie tworzy takich rekordów.

| Byt | Cel | UI admina | Storefront | Rekordy w seedach | Rekomendacja |
|---|---|---|---|---|---|
| **`PageSection`** | kontener: szerokość, tło, odstępy, animacja | tak — karta sekcji, nawigator, inspektor | tak — `SectionRenderer` | tak (`PagesDemoSeeder`, `PageBuilderShowcaseSeeder`) | **zostaw** — rdzeń |
| **`PageBlock`** | jednostka treści | tak — karta bloku, picker, formularz ze schematu | tak — `blockRegistry` | tak | **zostaw** — rdzeń |
| **`BlockRelation`** | polimorficzne powiązanie bloku z modelem/mediami | tak — sekcje „Media" i „Linked Content" | tak — `relations[]` w `PageResource` | tak (`EcommerceRelationSeeder`) | **zostaw**; napraw duplikat `use HasFactory;` ([BlockRelation.php:59-60](server/app/Models/BlockRelation.php:59)) |
| **`PageVersion`** | historia zmian + przywracanie | tak — `HistoryGroup` w toolbarze | pośrednio (przez `publishVersion` → wiersze live) | tworzone przy zapisie | **zostaw**, ale przemianuj rolę: dziś to historia, nie draft (patrz sekcja 4) |
| **`PagePreviewToken`** | podpisany podgląd wersji roboczej na realnym froncie | tak — iframe + „Podgląd" | tak — `?preview_token=` | tworzone ad-hoc | **zostaw i rozbuduj** — to kandydat na jedyny renderer |
| **`SectionTemplate`** | zapisany fragment strony do ponownego użycia | tak — dialog „Szablony" + „Zapisz jako szablon" | n/d | **0** | **scal** z `SECTION_TEMPLATES` (TSX) i `config/cms/section_presets.php` — jedno źródło, zaseeduj 6–10 startowych |
| **`ReusableBlock`** | jeden blok współdzielony między stronami, z synchronizacją | tak — osobny ekran + „Save to Library" + `library-modal` | pośrednio (`reusable_block_id` idzie do API, ale `client/` go nie używa poza typem) | **0** | **zostaw**, ale **ukryj przed redaktorem** za rolą; przemianuj na „Blok współdzielony" |
| **`GlobalSlot`** | wstawki w stałych miejscach layoutu (nad/pod treścią) | tak — osobny ekran `global-slots` | **tak** — `SlotZone`/`SlotRenderer` w [layout.tsx:24,217](client/app/layout.tsx:24) | **0** | **zostaw**, przemianuj na „Wstawki globalne"; docelowo można oprzeć na `ReusableBlock` + `location` |
| **`PageModule`** | rejestr typów stron danych (blog, katalog) | **nie** — brak kontrolera i trasy | **nie** — storefront ma hardcoded `switch` po `page.module_name` | **0** | **usuń** (model + `ModuleLayout` + `ModuleRegistryService` + kolumny `page_module_id`/`module_layout_id` + rozdział 14.5 w DEVELOPER_GUIDE) |
| **`ModuleLayout`** | warianty layoutu modułu | **nie** | **nie** | **0** | **usuń** razem z `PageModule` |
| **`HomepageSection`** | ? (historyczne) | **nie** | **nie** | **0** — *tabela w ogóle nie istnieje* | **usuń** model + enum |
| **`ContentEntry`** | treść dla strony typu `module/content` | **nie** — brak CRUD-u | pośrednio (`ContentModule` czyta `page.content`) | **0** | **usuń** lub dokończ; dziś blokuje tworzenie stron `module/content` przez `exists:content_entries,id` |
| **`Metafield` / `MetafieldDefinition`** | dowolne pola dodatkowe na stronie | tak — `MetafieldEditor` w create/edit | tak — `metafields` w `PageResource` | tak (`DemoMetafieldSeeder`) | **zostaw**, **przemianuj** na „Pola dodatkowe" i ukryj sekcję domyślnie (zwinięta) |
| `config/cms/block_patterns.php` | multi-sekcyjne presety | **nie** — 0 konsumentów | nie | n/d | **usuń** lub podłącz do dialogu szablonów |
| `config/cms/section_layouts.php`, `section_variants.php` | listy wartości | **nie** — 0 konsumentów | nie | n/d | **usuń** |
| `config/cms/blocks.php` | „rejestr bloków" mapujący sekcje | **nie** — 0 konsumentów | nie | n/d | **usuń** |
| `BlockMediaResolver` | rozwiązywanie media_id → URL | wywoływany tylko z martwego `PageCacheService` | nie | n/d | **usuń** (no-op, patrz H1) |
| `PageCacheService` + `PagePresetService` | cache stron / presety | `PageObserver` inwaliduje cache, którego nikt nie zapisuje | nie | n/d | **usuń** albo **dokończ** (patrz sekcja 6, P1) |

---

## 3a. Ścieżka redaktora — przejście krok po kroku

Rekonstrukcja z kodu, **nie przeklikana** (Docker był wyłączony).

### Budowa strony „Hero + tekst + produkty + FAQ + formularz"

| Krok | Co robi redaktor | Kliknięcia / decyzje |
|---|---|---|
| 1 | CMS → Strony → „Dodaj stronę" | 2 kliknięcia |
| 2 | Formularz `create.tsx` (46 KB): tytuł, **Slug** (auto z tytułu, [create.tsx:77](server/resources/js/pages/admin/cms/pages/create.tsx:77)), **Typ strony** (`blocks`/`module`), **Układ**, rodzic, SEO, **Pola dodatkowe** | ~6 decyzji, z czego 3 techniczne |
| 3 | Zapis → **redirect na `edit`, nie na builder** ([PageController::store](server/app/Http/Controllers/Admin/Cms/PageController.php)) — trzeba jeszcze kliknąć „Builder" | +2 kliknięcia |
| 4 | Pusta strona: dwa przyciski — „Dodaj sekcję" i „Z szablonu" ([page-builder.tsx:441-478](server/resources/js/features/page-builder/components/page-builder.tsx:441)) | 1 decyzja |
| 5 | Na blok: „Dodaj blok" → picker (30 kafelków, 8 kategorii, wyszukiwarka) → wybór → rozwinięcie karty → wypełnienie pól | ~4 kliknięcia + N pól **na każdy blok** |
| 6 | 5 bloków × (sekcja lub reuse sekcji) | — |
| 7 | Podgląd (iframe odświeża się sam po autozapisie), publikacja z listy/edycji strony | 2–3 kliknięcia |

**Szacunek: ~45–60 kliknięć i ~25 decyzji.** Z szablonu (`Landing Hero` + `FAQ Page` + `Newsletter CTA`)
schodzi do ~20 kliknięć — ale **szablony pokrywają tylko 6 układów, są po angielsku i nie zawierają
`featured_products` ani `form_embed`**, więc dla tego konkretnego zadania szablon nie wystarczy.

### Pozostałe punkty oceny

- **Pusta strona** — nie biała kartka, ale też nie „gotowe szablony startowe": dwa przyciski, z czego
  szablony trzeba świadomie otworzyć. 6 szablonów zaszytych w TSX
  ([section-templates-dialog.tsx:22](server/resources/js/features/page-builder/components/section-templates-dialog.tsx:22)),
  0 w bazie po seedach.
- **Bez HTML/CSS/JSON?** — **tak, da się.** `custom_html` jest za flagą `CMS_CUSTOM_HTML_ENABLED`
  **i** permisją `cms.custom_html.manage`, a bez niej blok jest odfiltrowany z pickera
  ([builder.tsx:467-474](server/resources/js/pages/admin/cms/pages/builder.tsx:467)). Pola `richtext`
  (7 w całym rejestrze) mają WYSIWYG (`RichTextEditor`), nie surowy HTML. Nigdzie nie ma edycji surowego JSON-a.
  `HtmlSanitizerService`/`CssSanitizerService` czyszczą wejście po stronie serwera
  ([BlockConfigurationValidator.php:124-136](server/app/Services/PageBuilder/BlockConfigurationValidator.php:124)),
  a `SectionRenderer` dodatkowo sanityzuje `_custom_css` na froncie.
  **Ale**: pola `format: 'color'` wymagają heksa, a `_custom_classes`/`_custom_id` w panelu „Advanced"
  to czysty żargon CSS — schowane za `editorMode === 'advanced'`, i słusznie.
- **Komunikaty błędów** — **techniczne i po angielsku**. `BlockConfigurationValidator` sklei np.
  `The snapshot.sections.0.blocks.2.configuration.cta_url field must be a valid URL, relative path, email link, phone link, or anchor.`
  Wyjątek: 2 reguły biznesowe mają polskie tłumaczenia w `lang/pl/page_builder.php`.
- **Autosave / niezapisane zmiany / undo-redo / blokada** — najlepiej zrobiona część UX:
  autosave 5 s debounce + 60 s max-wait z `AbortController` ([builder.tsx:234-265](server/resources/js/pages/admin/cms/pages/builder.tsx:234)),
  `beforeunload` + przechwycenie nawigacji Inertia z dialogiem ([builder.tsx:277-305](server/resources/js/pages/admin/cms/pages/builder.tsx:277)),
  undo/redo z historią 20 kroków (`use-builder-state.ts`), optimistic locking `expected_version` → 409
  z `lockForUpdate()` ([PageBuilderController.php:141-176](server/app/Http/Controllers/Admin/Cms/PageBuilderController.php:141)).
  **Braki:** brak blokady obecności — dwie osoby edytują swobodnie i dowiadują się o konflikcie
  dopiero przy zapisie, tracąc pracę; komunikat konfliktu po angielsku, bez opcji „scal/nadpisz".
- **Gdzie strona jest widoczna** — **redaktor tego nie rozumie**. `is_published` jest na formularzu strony
  (nie w builderze), `available_locales` sterują widocznością per język, publikacja może być zaplanowana
  (`scheduled_publish_at` w `SchedulePopover`), a osobno działa workflow zatwierdzania (`approval_status`
  → `ApprovalGroup`). Cztery niezależne mechanizmy widoczności bez jednego wskaźnika „ta strona jest/nie jest
  widoczna pod adresem X". Do tego dochodzi opisany w sekcji 6 (grupa C, P0) fakt, że **autozapis
  publikuje treść opublikowanej strony na żywo**.
- **`page-health`** — sprawdza realnie 4 rzeczy: liczbę H1 (0 → błąd, >1 → ostrzeżenie), `<a>` bez `href`,
  niekompletne pary CTA (label bez URL i odwrotnie, 6 wzorców), brak `alt` na relacjach `media.image`
  ([page-health.ts](server/resources/js/features/page-builder/page-health.ts)). To **pomaga, nie straszy** —
  wszystkie 4 reguły są prawdziwymi problemami SEO/a11y. Wady: całość po angielsku, brak kontroli
  `seo_title`/`seo_description`, brak weryfikacji, czy link wewnętrzny prowadzi do istniejącej strony.
- **Responsywność podglądu** — dobra: iframe z presetami 390/768/pełna szerokość + fullscreen
  ([responsive-preview-panel.tsx:20-38](server/resources/js/features/page-builder/components/responsive-preview-panel.tsx:20)).
  Sam builder ma layout 3-kolumnowy z fallbackiem na zakładki poniżej `lg`.
- **Dostępność samego buildera (WCAG 2.2 AA)** — **słaba**. W całym katalogu `features/page-builder`
  jest **1 wystąpienie `aria-label` przy 8 przyciskach `size="icon"`** (etykieta idzie przez `title=`,
  którego czytniki ekranu nie zawsze ogłaszają). `PageNavigator` to drzewo bez `role="tree"`/`aria-selected`.
  Jedyny własny `onKeyDown` jest w canvasie. Prymitywy shadcn (Dialog, Select, Switch) wnoszą własną
  semantykę, więc formularze bloków są OK — problem dotyczy warstwy nawigacyjnej i akcji na kartach.

## 3b. Dodanie nowego typu bloku — realna checklista

Kolejność i skutek pominięcia (zweryfikowane w testach i skrypcie CI):

| # | Plik | Skutek pominięcia |
|---|---|---|
| 1 | `server/app/Enums/PageBlockTypeEnum.php` — case + `label()` | `BlockContractTest` „keeps PageBlockTypeEnum and blocks registry in sync" → **fail** |
| 2 | `server/config/blocks.php` — wpis z **`schema` + `data_strategy`** (wymagane) oraz `context_dependencies`, `allowed_children`, `name`, `description`, `icon`, `category` | brak `schema`/`data_strategy` → `BlockDefinition` rzuca `InvalidArgumentException`; brak `name` → w pickerze pusty nagłówek |
| 3 | `docker compose exec php php artisan blocks:export` + skopiowanie do `server/tests/Unit/PageBuilder/snapshots/blocks.schema.json` | `blocks:export --check` → **fail**; job CI `blocks-contract` czerwony |
| 4 | `docker compose exec php npm run generate:blocks-types` → `server/resources/js/types/generated/blocks.generated.ts` | `generate:blocks-types:check` (admin) → **fail** |
| 5 | `docker compose exec node npm run generate:blocks-types` → `client/types/generated/blocks.generated.ts` | `generate:blocks-types:check` (storefront) → **fail** |
| 6 | `client/components/page-builder/blocks/{name}.tsx` + `.types.ts` | — |
| 7 | `client/components/page-builder/block-registry.tsx` — wpis w `blockRegistry` | `validateBlockContract` zgłasza „not registered in storefront renderer registry"; `BlockRenderer` **rzuca wyjątkiem** → łapie go `BlockErrorBoundary`, blok znika, reszta strony żyje |
| 8 | `client/components/page-builder/page-block-type-enum.ts` | test kontraktowy storefrontu → fail |
| 9 | `client/types/api.ts` — union `BlockType` | błąd `tsc` |
| 10 | `client/tests/unit/page-builder-renderers.test.tsx` — case dla nowego bloku | brak pokrycia (nie blokuje) |
| 11 | `server/.../canvas-block-preview.tsx` | cichy `FallbackPreview` — **nic nie krzyczy** |
| 12 | `server/.../block-thumbnail.tsx` + `BLOCK_THUMBNAILS` w `block-type-picker.tsx` (**dwa osobne miejsca**) | kafelek bez miniatury — **nic nie krzyczy** |
| 13 | `.ai/guide.md` | — |

**12 plików w 2 repo, minimum 9 wymaganych.** Czy da się to zmniejszyć? Kroki 3–5 i 8–9 są w pełni
generowane — dałoby się zamknąć w jednym `make blocks:sync`. Kroki 11–12 znikają wraz z canvasem
(sekcja 5). Realistyczne minimum po sprzątaniu: **enum + config + komponent storefrontu + registry + `make blocks:sync`**,
czyli **4 pliki ręcznie**, w tym jeden w `client/`. Całkowite uwolnienie od `client/` jest niemożliwe
bez runtime'owego rejestru komponentów (odpada przy `next/dynamic` i tree-shakingu).

**Co się dzieje z istniejącymi treściami przy zmianie schematu (zweryfikowane):**

- **usunięcie pola ze schematu** → `validateObject` odrzuca konfigurację z nieznanym kluczem
  („field is not allowed for this block type", [BlockConfigurationValidator.php:84](server/app/Services/PageBuilder/BlockConfigurationValidator.php:84)) —
  **stara strona przestaje się zapisywać** przy pierwszej edycji, ale **renderuje się dalej** (API nie waliduje);
- **dodanie pola** → degradacja łagodna: `value ?? default ?? ''` w polach formularza, komponent czyta `cfg.x` jako `undefined`;
- **usunięcie typu bloku** → `BlockRenderer` rzuca, `BlockErrorBoundary` pokazuje kafelek „RENDER ERROR"
  z przyciskiem retry, **reszta strony renderuje się normalnie**
  ([error-boundary.tsx](client/components/page-builder/error-boundary.tsx)); w adminie `type` nie zmapuje się
  na enum PHP → błąd przy odczycie;
- **wersjonowanie schematu** — kolumna `page_blocks.schema_version` istnieje (domyślnie 1),
  ale **nie ma żadnego migratora konfiguracji**; grep nie znajduje ani jednego miejsca, które by ją czytało.

**Wydajność strony z 20 blokami (analiza statyczna, nie pomiar):**
bazowo **~6 zapytań** (page + sections + blocks + relations + metafields + theme) dzięki `->load([...])`
w [PageController](server/app/Http/Controllers/Api/V1/PageController.php), **+1 zapytanie na każdy
odrębny typ relacji** w `resolveBlockRelationLookup` (max 5 gałęzi), **+1** na formularze,
**+1** na posty, **+1** na marki, **+1** na sklepy — czyli ~15 przy pełnym wysyceniu.
**Jedyny realny N+1: `resolveAutoSourceFeaturedProducts` robi zapytanie w pętli po blokach**
— 5 bloków `featured_products` z `filter_mode=featured` = 5 dodatkowych zapytań.
**Cache stron nie istnieje** — `PageCacheService::getCachedPage()` nie ma wywołań, a `PageObserver`
inwaliduje klucze, których nikt nie zapisuje. Każde żądanie strony CMS uderza w bazę.

## 4. Propozycja docelowego modelu

### 4.1 Model dla redaktora: **Sekcja + Blok. Kropka.**

Wariant z zadania („redaktor widzi tylko Sekcja + Blok") jest **już w 90% faktem** — trzeba go tylko
dokończyć i nazwać. Konkretnie:

```
Strona
 └── Sekcja        (szerokość, tło, odstępy, animacja)   ← „pas na stronie"
      └── Blok     (treść: nagłówek, tekst, produkty…)   ← „kafelek w pasie"
           └── Powiązana treść / Media  (BlockRelation)  ← wybierak, nie osobny byt
```

Wszystko inne staje się **operacją, nie bytem**:

| Dzisiejszy byt | Docelowo dla redaktora |
|---|---|
| `SectionTemplate` | przycisk **„Wstaw gotowy fragment"** (biblioteka fragmentów) |
| `ReusableBlock` | akcja na bloku: **„Używaj na wielu stronach"** (checkbox + ostrzeżenie „zmiana zaktualizuje N stron") |
| `GlobalSlot` | osobny ekran **„Wstawki globalne"**, ale zbudowany z tego samego pickera bloków |
| `PageModule` / `ModuleLayout` / `HomepageSection` / `ContentEntry` | **znikają** |
| `Metafield` | **„Pola dodatkowe"**, zwinięta sekcja na dole formularza strony |

**Uzasadnienie:** obecny model nie jest za bogaty dla redaktora — jest **za bogaty dla dewelopera i dla
repo**. Redaktor już dziś widzi Sekcję i Blok. Koszt utrzymania leży w martwych modelach, martwych
configach i duplikatach szablonów, nie w liczbie pojęć w UI.

### 4.2 Ścieżki migracji i ryzyko

| Zmiana | Migracja danych | Ryzyko | Mitygacja |
|---|---|---|---|
| Usunięcie `HomepageSection` + enum | **żadna** — tabela nie istnieje | **zerowe** | — |
| Usunięcie `PageModule`, `ModuleLayout`, `ModuleRegistryService` | `dropIfExists` na `page_modules`, `module_layouts`; `dropColumn` na `pages.page_module_id`, `pages.module_layout_id` | **niskie** — nikt nie czyta; ale kolumny mogą mieć FK | najpierw drop FK, potem kolumny; migracja z `down()` odtwarzającym schemat |
| Usunięcie `ContentEntry` | usunięcie reguły `exists:content_entries,id`; migracja przenosząca ewentualne `module_config.content_id` → `pages.content` | **średnie** — jeśli na produkcji istnieją strony `module/content` z `content_id` | **przed usunięciem**: test odtwarzający render `ContentModule`; skrypt raportujący `SELECT count(*) FROM pages WHERE module_name='content'` |
| Usunięcie `BlockMediaResolver` + `PageCacheService` + `PagePresetService` | żadna | **niskie** | test API porównujący odpowiedź `GET /api/v1/pages/{slug}` przed/po |
| Scalenie 4 źródeł szablonów w `SectionTemplate` | seeder tworzący 6 rekordów `is_global=true` ze snapshotów dziś zaszytych w TSX | **niskie** — dodanie, nie zmiana | zachować `SECTION_TEMPLATES` jako fallback przez jeden release |
| Usunięcie 3 martwych plików `config/cms/*` | żadna | **zerowe** | — |

**Twarda zasada dla całej sekcji 4:** żadna z tych zmian nie dotyka `page_sections`, `page_blocks`
ani `block_relations`. Treść istniejących stron pozostaje bit-w-bit ta sama.

---

## 5. Jeden renderer — decyzja

**Decyzja: iframe realnego `client/` przez `PagePreviewToken`. Canvas w adminie do usunięcia.**

**Dlaczego iframe:**

1. **Już działa i jest domyślny.** W trybie „cards" (domyślnym, [page-builder.tsx:369](server/resources/js/features/page-builder/components/page-builder.tsx:369))
   prawy panel to iframe realnego frontu, z przełącznikiem desktop/tablet/mobile i auto-odświeżaniem
   po autozapisie. Redaktor **już dziś** widzi prawdę.
2. **Canvas jest z definicji kłamcą** dla 7 z 30 bloków (`Server` + `Hybrid`) i dla wszystkich bloków
   z `_custom_css`/`_animation`/tokenów motywu. Każdy nowy blok pogłębia rozjazd, bo trzeba go napisać
   dwa razy — a CI tego **nie pilnuje** (snapshot nie zawiera niczego wizualnego).
3. **Koszt utrzymania**: 44,6 KB `canvas-block-preview.tsx` + 9,4 KB `canvas-view.tsx` + drugi zestaw
   miniatur w pickerze (16/30 pokrycia) = ~60 KB kodu, który trzeba dotykać przy każdym nowym bloku.

**Czego iframe dziś nie ma, a canvas ma — i co trzeba dobudować (to jest koszt wdrożenia):**

| Funkcja canvas | Stan w iframe | Koszt |
|---|---|---|
| kliknięcie bloku → zaznaczenie w inspektorze | brak | **M** — `postMessage` z iframe (`data-block-id` już jest w DOM: [section-renderer.tsx](client/components/page-builder/section-renderer.tsx)) |
| edycja inline prostych pól | brak | **M** — albo odpuścić (inspektor jest szybszy), albo `postMessage` w dwie strony |
| skróty klawiszowe (Ctrl+S/D, Del, Esc, `/`) | częściowo w toolbarze | **S** — przenieść na poziom `PageBuilder`, nie canvasu |
| natychmiastowość (bez zapisu) | iframe odświeża się dopiero po autozapisie (5 s debounce) | **M/L** — tryb „preview snapshot": endpoint przyjmujący snapshot z frontu bez zapisu do DB |

**Szacowany koszt całości: L (1 sprint)**, z czego samo usunięcie canvasu to **S**.
**Rekomendacja fazowania:** najpierw dobudować klik-do-zaznaczenia i snapshot-preview (bez zapisu),
dopiero potem usunąć canvas — nie odwrotnie.

---

## 6. Backlog zmian

Legenda rozmiaru: **S** ≤ 0,5 dnia · **M** 1–3 dni · **L** > 3 dni.

### Grupa A — „nie łamie nic" (bez migracji, bez zmiany API)

| Prio | Zmiana | Rozmiar |
|---|---|---|
| **P0** | Podłączyć `enumLabels` w `string-field.tsx` i uzupełnić je dla wszystkich **26 selectów** (86 opcji). Dziś redaktor wybiera `left-aligned` i `social-proof`. | **M** |
| **P0** | Przepuścić `label`/`placeholder`/`description`/`name`/`description` bloku przez `__()` z kluczem `blocks.{type}.{field}.label`; wygenerować `lang/{pl,en}/blocks.php` skryptem ze snapshotu (262 + 60 stringów). | **L** |
| **P0** | Zamienić komunikaty walidacji `snapshot.sections.0.blocks.2.configuration.cta_url` na ludzkie („Sekcja 1 → blok »Hero« → pole »Adres przycisku«"); tłumaczenia w `lang/*/page_builder.php`. | **M** |
| **P0** | Naprawić duplikat `use HasFactory;` w [BlockRelation.php:59-60](server/app/Models/BlockRelation.php:59). | **S** |
| **P0** | Zaktualizować rozdział 14.4 `DEVELOPER_GUIDE.md` — dziś **prowadzi do CI failu**: brakuje `data_strategy` i `context_dependencies` (wymagane przez `BlockContractTest`), a krok 4 każe dodać `switch-case` do `block-renderer.tsx`, co [check-blocks-contract.sh](scripts/check-blocks-contract.sh) jawnie odrzuca. Brakuje też `blocks:export`, obu `generate:blocks-types`, canvasu/miniatury i testu storefrontu. Lista kategorii (`forms`, `navigation`, `custom`) nie zgadza się z `CATEGORY_LABELS`. | **S** |
| **P1** | Przetłumaczyć `page-health.ts` (12 stringów), toasty buildera (8) i breadcrumbs (4). | **S** |
| **P1** | Odżargonizować UI wg tabeli H4: „Slug"→„Adres strony", „Metafield"→„Pole dodatkowe", „Inspektor"→„Ustawienia", „Global Slot"→„Wstawki globalne". | **M** |
| **P1** | Uzupełnić brakujące **14 miniatur** w `BLOCK_THUMBNAILS` **albo** zastąpić je jednym źródłem z `block-thumbnail.tsx` (dziś dwa niezależne zestawy). | **S** |
| **P1** | Ostrzeżenie w builderze dla opublikowanej strony: **„Zmiany trafiają na żywo po ~5 s"** — dziś redaktor tego nie wie (patrz P0 w grupie C). | **S** |
| **P1** | Usunąć martwe pliki: `config/cms/block_patterns.php`, `section_layouts.php`, `section_variants.php`, `config/cms/blocks.php`, `BlockMediaResolver`, `PagePresetService`. Usunąć `PageCacheService` **albo** podłączyć go w `Api\V1\PageController` (dziś `PageObserver` inwaliduje cache, którego nikt nie zapisuje). | **M** |
| **P2** | Zaseedować 6–10 globalnych `SectionTemplate` (przeniesienie `SECTION_TEMPLATES` z TSX do DB) + pokazywać dialog szablonów automatycznie na pustej stronie. | **M** |
| **P2** | A11y: `aria-label` na 8 przyciskach ikonowych (dziś 1 `aria-label` na cały feature), `role="tree"`/`aria-selected` w `PageNavigator`, focus-trap w dialogach spoza shadcn. | **M** |
| **P2** | Rozszerzyć `page-health` o brak `seo_title`/`seo_description`, puste sekcje i linki do nieistniejących stron wewnętrznych. | **M** |
| **P3** | Rozbić `config/blocks.php` (1586 linii) na `config/blocks/{type}.php` scalane w `config/blocks.php` — przy 60–80 blokach plik urośnie do ~4000 linii i każdy PR z nowym blokiem będzie konfliktował. | **M** |

### Grupa B — „wymaga migracji danych"

| Prio | Zmiana | Rozmiar |
|---|---|---|
| **P1** | Usunąć `HomepageSection` + `HomepageSectionTypeEnum` (tabela nie istnieje → migracja zbędna, ale model tak). | **S** |
| **P2** | Usunąć `PageModule`, `ModuleLayout`, `ModuleRegistryService`, kolumny `pages.page_module_id`/`module_layout_id`, rozdział 14.5 z DEVELOPER_GUIDE. | **M** |
| **P2** | Rozstrzygnąć `ContentEntry`: usunąć wraz z regułą `exists:content_entries,id` (dziś **blokuje tworzenie stron `module/content`**) albo dodać CRUD. | **M** |
| **P3** | Scalić `GlobalSlot` z `ReusableBlock` + `location` (jeden byt „blok współdzielony", dwa miejsca użycia). | **L** |

### Grupa C — „zmiana kontraktu API"

| Prio | Zmiana | Rozmiar |
|---|---|---|
| **P0** | **Rozdzielić draft od live.** Dziś `persistBuilderSnapshot` woła `syncService->sync()` na każdym autozapisie ([PageBuilderController.php:141-176](server/app/Http/Controllers/Admin/Cms/PageBuilderController.php:141)), a `PageResource` czyta te same wiersze `page_sections`/`page_blocks`. Skutek: **edycja opublikowanej strony trafia na produkcję po 5 sekundach, bez kliknięcia „Publikuj"**. Docelowo: autosave zapisuje wyłącznie `pages.builder_snapshot` + `PageVersion`, a `sync()` uruchamia się dopiero przy publikacji; podgląd czyta snapshot przez `preview_token`. | **L** |
| **P1** | `resolveAutoSourceFeaturedProducts` wykonuje **osobne zapytanie na każdy blok** `featured_products` z `filter_mode=featured` ([PageResource.php](server/app/Http/Resources/Api/V1/PageResource.php)) — pogrupować po `category_id`. Pozostałe resolvery (`posts`, `brands`, `stores`, `relationLookup`) są poprawnie batchowane. | **M** |
| **P2** | `resolveBlockRelationLookup` nie ma gałęzi dla typów `page`, `menu`, `form`, `faq`, `blog_category` — a `blog_category` i `form` **są** w `allowed_relations`; te relacje wracają z `data: null`. Uzupełnić albo usunąć z `allowed_relations`. | **S** |
| **P2** | Rozszerzyć snapshot kontraktu o `allowed_relations`, `category` i `business_rules` — dziś literówka w nich przechodzi CI. | **S** |
| **P3** | `schema_version` na `page_blocks` istnieje (domyślnie 1), ale nie ma mechanizmu migracji konfiguracji przy zmianie schematu. Dodać `BlockConfigurationMigrator` z mapowaniem wersji. | **L** |

---

## 7. Top 10 zmian dla redaktora (efekt / koszt)

1. **`enumLabels` w selectach** (M) — 86 surowych wartości maszynowych znika z formularzy. Największy pojedynczy skok czytelności.
2. **Ostrzeżenie „zmiany idą na żywo"** (S) — jedno zdanie, eliminuje najgroźniejszą pułapkę produktu.
3. **Ludzkie komunikaty błędów** (M) — koniec z `snapshot.sections.0.blocks.2.configuration.cta_url`.
4. **Odżargonizowanie: „Slug"→„Adres strony", „Metafield"→„Pole dodatkowe", „Inspektor"→„Ustawienia"** (M).
5. **i18n etykiet i nazw bloków** (L, ale mechaniczne) — cały panel bloków po polsku, ~320 stringów.
6. **Szablony startowe na pustej stronie** (M) — dziś pusta strona to biała kartka z dwoma przyciskami; szablony istnieją, ale trzeba o nich wiedzieć.
7. **Uzupełnienie 14 brakujących miniatur w pickerze** (S) — 14 z 30 bloków wybiera się dziś „w ciemno".
8. **`page-health` po polsku + kontrola SEO** (S+M) — panel, który dziś straszy po angielsku, zacznie realnie pomagać.
9. **Klik w podglądzie → zaznaczenie bloku** (M) — zamyka pętlę „widzę → poprawiam" na realnym renderze i pozwala usunąć canvas.
10. **A11y przycisków ikonowych i nawigatora** (M) — 8 przycisków bez etykiety, drzewo bez semantyki; blokada dla pracy z klawiaturą i czytnikiem ekranu.

---

## Porównanie z rynkiem

| | To rozwiązanie | Gutenberg (`block.json`) | Sanity | Storyblok | Payload | Strapi (dynamic zones) |
|---|---|---|---|---|---|---|
| Definicja bloku | PHP config + JSON-Schema, 1 plik | `block.json` per blok, katalog | schemat TS w kodzie | UI + JSON | pole `blocks` w TS | UI + JSON |
| Formularz z definicji | **tak**, w pełni | częściowo (`attributes` + własny `edit()`) | tak | tak | tak | tak |
| i18n etykiet pól | **nie** | tak (`__()` w JS) | tak | tak | tak (`label: {en,pl}`) | tak |
| Kontrakt CI backend↔frontend | **tak, mocny** (snapshot + codegen + job `blocks-contract`) | nie | tak (typegen) | częściowo | tak (typegen) | częściowo |
| Podgląd | **iframe realnego frontu** (+ zbędny canvas) | render w edytorze (jeden kod) | iframe (Presentation) | iframe + klik-do-pola | iframe (Live Preview) | brak natywnie |
| Draft/live | **brak separacji** | brak (rewizje) | **tak** (dataset draft) | **tak** | **tak** | **tak** |
| Rozdrobnienie definicji | **1 plik 1586 linii** | 1 katalog/blok | 1 plik/typ | n/d | 1 plik/blok | n/d |

**Gdzie to rozwiązanie jest lepsze:** kontrakt CI jest mocniejszy niż w Gutenbergu, Storybloku i Strapi —
`blocks-contract` łapie rozjazd enum ↔ config ↔ registry ↔ typy TS zanim wejdzie do repo, i dodatkowo
egzekwuje reguły architektoniczne (zakaz `switch` w `block-renderer.tsx`, zakaz `fetch()` w blokach
`server`/`none`). Automatyczny formularz z JSON-Schema jest bardziej kompletny niż Gutenberg,
gdzie każdy blok wymaga ręcznego `edit()`.

**Gdzie gorsze:** brak separacji draft/live (mają to Sanity, Storyblok, Payload, Strapi),
brak i18n etykiet (mają wszyscy), monolityczny plik definicji (wszyscy dzielą per blok),
oraz utrzymywanie drugiego renderera obok działającego iframe (Gutenberg ma jeden kod dla edytora
i frontu, reszta rynku ma tylko iframe).

**Co konkretnie pożyczyć:**

1. **Sanity/Payload — dataset draft.** Autosave do `builder_snapshot`, `sync()` dopiero przy publikacji.
2. **Gutenberg — `block.json` per blok.** Rozbicie `config/blocks.php` na `config/blocks/{type}.php`.
3. **Storyblok — klik w podglądzie zaznacza pole.** Zamyka pętlę i uzasadnia usunięcie canvasu.
4. **Payload — etykiety jako obiekty lokalizowane** (`'label' => ['en' => …, 'pl' => …]`)
   zamiast przepuszczania przez `__()`; prostsze, bo trzyma etykietę przy definicji bloku.

---

**Koniec Fazy 2.**

---

## Log wdrożenia (Faza 3, 2026-08-20)

Wdrożono na `master` po akceptacji „wdrażamy wszystko po kolei". `make check` i pełny `php artisan test --compact`
(888 testów) zielone po każdej partii. Docker musiał zostać uruchomiony ręcznie na początku sesji
(`docker compose up -d` — port 80 zajęty przez niepowiązany lokalny proces, nie ruszany; wszystkie
pozostałe kontenery, w tym `php`, wystartowały poprawnie) oraz baza `laravel_test` (brakowało jej —
utworzona, bo `make check` jej wymaga).

### Zrobione

**Grupa A — bez migracji:**
- Naprawiono duplikat `use HasFactory;` w [BlockRelation.php](server/app/Models/BlockRelation.php).
- Usunięto martwe pliki configu: `config/cms/{blocks,block_patterns,section_layouts,section_variants,page_presets,section_presets}.php`
  oraz martwe serwisy `BlockMediaResolver`, `PageCacheService`, `PagePresetService`, `PageObserver`
  (wraz z rejestracją w `AppServiceProvider`) — potwierdzone zero konsumentów poza jednym testem
  (`ThemeDesignSystemTest` → „Block Patterns Config", usunięty razem z configiem).
- `enumLabels` podłączone w [string-field.tsx](server/resources/js/features/page-builder/components/dynamic-block-form/string-field.tsx)
  i wygenerowane dla wszystkich 26 pól typu enum w `config/blocks.php` (86 opcji) — redaktor nie widzi
  już `left-aligned`/`social-proof`/`brand` w selectach.
- Pełna i18n warstwa dla schematów bloków: nowy `lang/pl/blocks.php` (nazwa/opis bloku + label/description/
  placeholder/opcje enum dla każdego pola, ~410 przetłumaczonych stringów), wpięty przez rozszerzenie
  `HandleInertiaRequests::loadAdminTranslations()`; nowy hook `useBlockFieldTranslation()`
  ([use-block-field-i18n.ts](server/resources/js/features/page-builder/hooks/use-block-field-i18n.ts))
  używany w `string-field.tsx`/`number-field.tsx`/`boolean-field.tsx`/`repeater-field.tsx`/`block-type-picker.tsx`/
  `page-builder.tsx`. Dodano też `i18nKey` do `FieldProps` (stała ścieżka bez indeksu tablicy, w odróżnieniu
  od `fieldKey`) żeby pola w repeaterach tłumaczyły się poprawnie.
- Odżargonizowano: „Slug" → „Adres strony (slug)" (tylko w formularzach strony, nie w współdzielonym
  `label.slug` używanym przez produkty/kategorie), „Metafield" → „Pole dodatkowe" (cała sekcja
  `lang/pl/admin.php.metafields`), „Global Slots" → „Wstawki globalne".
- Ludzkie komunikaty walidacji: [BlockConfigurationValidator.php](server/app/Services/PageBuilder/BlockConfigurationValidator.php)
  przepisany na `__('page_builder.validation.*')` z etykietą pola ze schematu zamiast surowej ścieżki
  (`Pole „Adres przycisku" musi być prawidłowym adresem URL...` zamiast `snapshot.sections.0.blocks.2.configuration.cta_url...`).
  `builder.tsx`: toast błędu zapisu pokazuje teraz pierwszy realny komunikat walidacji zamiast generycznego
  „Nie udało się zapisać" — wcześniej błędy trafiały wyłącznie do `console.error`, niewidoczne dla redaktora.
- Wszystkie 15 hardcoded toastów w `builder.tsx` + breadcrumbs + `formatTimeSince` w `save-status.tsx`
  przepuszczone przez `__()`, z tłumaczeniami PL.
- Ostrzeżenie „Zmiany trafiają na żywo": odznaka **Live** w `BuilderToolbar` (obok tytułu strony), widoczna
  gdy `page.is_published` — `isPublished` był już przekazywany do komponentu, ale ignorowany
  (`isPublished: _isPublished`). Opisane też w `USER_GUIDE.md`.
- `block-type-picker.tsx`: usunięto ~440 linii zduplikowanych definicji SVG i własną mapę `BLOCK_THUMBNAILS`
  (pokrywającą 16/30 typów) — picker używa teraz współdzielonego `<BlockThumbnail>`, które ma fallback
  (`GenericThumb`) i pokrywa (z fallbackiem) wszystkie 30 typów.
- 8 przycisków ikonowych bez `aria-label` (tylko `title`) w `page-inspector.tsx`, `responsive-preview-panel.tsx`,
  `repeater-field.tsx` — dodano `aria-label` lustrzane do `title`.
- `DEVELOPER_GUIDE.md` §14.4 przepisane na zgodne z rzeczywistością kroki (brakowało `data_strategy`/
  `context_dependencies`, a krok 4 kazał dodać `switch-case` do `block-renderer.tsx`, co `check-blocks-contract.sh`
  odrzuca); §14.5 przepisane na żywy wzorzec `config/cms/modules.php` + `module-renderer.tsx` (zamiast
  usuniętego `ModuleRegistryService`).

**Grupa B — z migracją:**
- Usunięto `HomepageSection` + `HomepageSectionTypeEnum` (tabela nigdy nie istniała — brak migracji).
- Usunięto `PageModule`, `ModuleLayout`, `ModuleRegistryService`, `PageModulesSeeder` (orphaned, nie
  wołany z `DatabaseSeeder`) + migracja [2026_08_20_125647_drop_dead_page_module_system.php](server/database/migrations/2026_08_20_125647_drop_dead_page_module_system.php)
  usuwająca tabele `page_modules`/`module_layouts` i martwe kolumny na `pages`
  (`page_module_id`, `module_type`, `module_layout_id`, `module_configuration`, `is_draft`,
  `is_auto_generated`, `auto_gen_pattern`) — z pełnym `down()`.
- Usunięto `ContentEntry` + migracja [2026_08_20_125953_drop_content_entries_table.php](server/database/migrations/2026_08_20_125953_drop_content_entries_table.php)
  usuwająca `content_entries`, z **wcześniejszym backfillem** `pages.content` dla stron `module/content`,
  które wciąż wskazywały na wpis `content_entries` (naprawia utajony bug — `ContentModule` na froncie
  czyta `page.content`, `ContentEntry` nigdy nie było w to spięte). Historyczna migracja
  `2026_02_09_100000_migrate_legacy_page_content_to_content_module.php` **nie została usunięta ani
  przepisana funkcjonalnie** — tylko zamieniono `ContentEntry::create()` na `DB::table('content_entries')->insertGetId()`,
  żeby nie zależała od skasowanego modelu (zasada: nigdy nie edytować logiki starych migracji, tylko
  usuwać zależność od znikającej klasy).
- Usunięto regułę `exists:content_entries,id` z `StorePageRequest`/`UpdatePageRequest` i
  `config/cms/modules.php` — **strony typu `module/content` dało się wcześniej stworzyć tylko przez pustą
  tabelę, więc walidacja zawsze by je odrzuciła**; teraz `content` edytuje się bezpośrednio w polu treści strony.
- `php artisan migrate:fresh` przetestowany end-to-end, zielony.

**Grupa C — kontrakt API:** nie ruszona w tej partii poza samą walidacją komunikatów (patrz grupa A).
Separacja draft/live (P0) **wymaga osobnej, dedykowanej sesji projektowej** — to zmiana zachowania
autozapisu, nie kosmetyka, i dotyka `PageBuilderController::persistBuilderSnapshot`,
`PageBuilderSyncService`, oraz sposobu ładowania danych podglądu.

### Celowo pominięte w tej partii

- **Usunięcie canvasu** (`canvas-block-preview.tsx`, 44,6 KB) — zgodnie z sekcją 5 wymaga najpierw dobudowania
  klik-do-zaznaczenia w iframe i trybu podglądu bez zapisu; samo usunięcie bez tego pogorszyłoby UX.
- **Separacja draft/live** (Grupa C, P0) — patrz wyżej.
- **N+1 w `resolveAutoSourceFeaturedProducts`** (Grupa C, P1) — realna, ale osobna zmiana wydajnościowa
  niepowiązana z i18n/UX; do zrobienia w kolejnej partii.
- **Seed 6–10 globalnych `SectionTemplate`** (Grupa A, P2) — TSX `SECTION_TEMPLATES` zostawione jak jest;
  przeniesienie do bazy to osobna, średnia zmiana.
- **Rozbicie `config/blocks.php`** (Grupa A, P3) — plik ma teraz ~1670 linii (wzrost o ~85 linii z `enumLabels`);
  rozbicie na `config/blocks/{type}.php` odłożone, nie jest pilne przy 30 blokach.
- **Dwie znane, niepowiązane z tą pracą, wcześniej istniejące awarie testów** (potwierdzone identyczne na
  czystym `master` przed jakąkolwiek zmianą w tej sesji — `git stash` + uruchomienie potwierdziło):
  `dynamic-block-form.test.tsx` („shows only basic fields in simple mode" — asercja niezgodna z aktualną
  logiką filtrowania `advanced`) i `media-picker-modal.test.tsx` (timeout `findByAltText`). Nie naprawione,
  bo nie są w zakresie tego zadania.

### Zweryfikowane po każdej partii
`make check` (Pint, Rector, Larastan, `tsc`, ESLint --max-warnings=0, Prettier, blocks-contract,
Pest równolegle) — zielone. `php artisan test --compact` — 888 passed / 3 skipped, bez zmian względem stanu
wyjściowego poza wspomnianymi dwoma pre-existing failures. `php artisan migrate:fresh` — zielone.

---

## Log wdrożenia (Faza 4 — Separacja draft/live, 2026-08-20)

Zadanie 1 z Grupy C (P0) wdrożone na `master`, w 5 partiach (1A–1E), z planowaniem w trybie plan mode
przed startem. `make check` i pełny `php artisan test --compact` zielone po każdej partii (903 testy
na koniec, +15 względem stanu przed tą sesją).

### Zasada
`pages.builder_snapshot` = draft, `page_sections`/`page_blocks` = live. Autozapis i ręczny „Zapisz"
zapisują wyłącznie draft dla stron opublikowanych (`has_unpublished_changes = true`); dla stron
nieopublikowanych `sync()` nadal działa na bieżąco (nic do ochrony). Publikacja (przycisk „Opublikuj
zmiany" w toolbarze lub istniejący endpoint `admin.cms.pages.publish`) jest jedynym miejscem, które
przenosi draft na żywo.

### Zrobione

- **`PageDraftPublisher`** (`app/Services/PageBuilder/PageDraftPublisher.php`) — `shouldSyncImmediately()`
  (polityka: `! $page->is_published`) i `publish()` (sync ID-zachowujący z `builder_snapshot`, tworzy
  `PageVersion` źródła `publish`, ustawia `is_published`/`published_at`/`published_version_id`/
  `has_unpublished_changes = false`). Zastąpił destrukcyjną ścieżkę `saveDraft()+publishVersion()`
  w `PageController::publish()`, która przy KAŻDEJ publikacji kasowała i odtwarzała wszystkie
  `page_sections`/`page_blocks` z nowymi ID.
- **`PageDraftHydrator`** (`app/Services/PageBuilder/PageDraftHydrator.php`) — buduje niezapisane modele
  `PageSection`/`PageBlock`/`BlockRelation` z `builder_snapshot` i wpina je przez `setRelation()`, żeby
  `PageResource` mógł je wyrenderować bez żadnej świadomości draftu. Użyty w gałęzi `preview_token`
  `Api\V1\PageController::show()`; fallback na tabele live dla stron bez snapshotu (migracja backfillu,
  patrz niżej).
- **`persistBuilderSnapshot()`** (`PageBuilderController`), `PageBuilderAiComposerService::compose()` —
  `sync()` warunkowy na `shouldSyncImmediately()`; w przeciwnym razie ustawiają
  `has_unpublished_changes = true`.
- **`ProcessScheduledPages`** — zaplanowana publikacja idzie teraz przez `PageDraftPublisher::publish()`
  (wcześniej: samo `is_published = true` bez synchronizacji draftu).
- **`StarterKitService`** — naprawiony bug: tworzył strony z `is_published => true` bez nigdy wołanego
  `sync()`, więc renderowały się puste na froncie. Teraz tworzy stronę jako `is_published => false`
  i publikuje przez `PageDraftPublisher`.
- **`PageVersionService::createVersion()`** — dla stron blocks-type z `builder_snapshot` zapisuje w
  wersji treść draftu, nie tabel live (które dla opublikowanej strony mogą być nieaktualne).
  `restoreVersion()` dodatkowo nadpisuje `builder_snapshot` przywróconą treścią, żeby kolejny autozapis
  nie wyglądał na cofnięcie restore'a.
- **Migracje**: `add_has_unpublished_changes_to_pages_table` (nowa kolumna) i
  `backfill_builder_snapshot_from_live_tables` (idempotentny, buduje `builder_snapshot` z istniejących
  `page_sections`/`page_blocks`/`block_relations` dla każdej strony blocks-type, która go jeszcze nie ma —
  gwarantuje, że żadna istniejąca opublikowana strona nie renderuje się pusto w podglądzie).
- **UI buildera**: `PageBuilderController::show()` przekazuje teraz `is_published`/`has_unpublished_changes`
  (wcześniej `is_published` w ogóle nie docierało do frontu, więc odznaka „Live” z Fazy 3 nigdy się nie
  pokazywała). `BuilderToolbar` — odznaka **Live** (zielona, opublikowana + brak zmian) vs
  **Niepublikowane zmiany** (bursztynowa) + przycisk **„Opublikuj zmiany”** (`onPublish` →
  `POST admin.cms.pages.publish`), widoczny gdy strona nieopublikowana lub ma niepublikowane zmiany.
  Stary tekst ostrzegawczy „zmiany trafiają na żywo” zastąpiony poprawnym opisem.
- Testy: `PageDraftLiveRenderTest` (baseline sprzed zmian — render publiczny zawsze z tabel live),
  `PageDraftPublisherTest`, `PageVersionServiceTest`, `PageBuilderDraftLiveTest` (gating autozapisu/
  zapisu/publikacji na poziomie endpointów + propsy Inertia), `PagePreviewDraftTest` (podgląd = draft,
  render publiczny = live, fallback bez snapshotu), `StarterKitServiceTest`, plus rozszerzony
  `builder-toolbar.test.tsx` (3 stany odznaki/przycisku).

### Celowo pominięte w tej partii

- **Usunięcie canvasu** (Zadanie 2) — zaplanowane jako kolejny krok tej samej sesji; wymaga najpierw
  klik-do-zaznaczenia w iframe i endpointu podglądu bez zapisu (patrz plan w sekcji wyżej).
- **N+1 w `resolveAutoSourceFeaturedProducts`** (Grupa C, P1) — nadal nieporuszone, niezwiązane z tym
  zadaniem.

### Zweryfikowane po każdej partii
`make check` zielone po partiach 1A–1D (partia 1E to tylko dokumentacja). Pełny
`php artisan test --compact` — 903 passed / 3 skipped po ostatniej partii kodu, bez regresji względem
stanu z Fazy 3.

---

## Log wdrożenia (Faza 5 — Usunięcie canvasu, 2026-08-20)

Zadanie 2 wdrożone tego samego dnia, po zaakceptowaniu Zadania 1. W trakcie realizacji okazało się, że
założenie planu „`data-block-id` już jest w DOM w `section-renderer.tsx`” było błędne — zweryfikowane
dopiero przy implementacji, nie w fazie planowania. Zakres dostosowany (pytanie do użytkownika,
odpowiedź: pełny zakres + naprawa błędu `PageRenderer`).

### Zrobione (przed usunięciem canvasu, zgodnie z planem)

- **Klik-do-zaznaczenia w iframe**: `client/components/page-builder/section-renderer.tsx` — dodano
  `data-block-id={block.id}` do wrappera bloku (oba warianty renderowania) oraz `onClick` wysyłający
  `postMessage({type:'pb:block-click', blockId}, '*')` do `window.parent`, aktywny tylko gdy nowa flaga
  `isBuilderPreview` jest `true` i strona faktycznie jest w iframe (`window.parent !== window`). Flaga
  przeprowadzona przez `PageRendererProps`/`SectionRendererProps` z `CmsDynamicPage` (gdzie już istniał
  `isPreview = !!previewToken`, wcześniej nigdzie dalej nie przekazywany) — **odkryto przy okazji, że to
  inna flaga niż `isPreview` używana w `PageRenderer`/`SectionRenderer` dla `AdminBlockOverlay`, które
  bazuje na ciasteczku `admin_preview` (funkcja „Admin Bar Level 2”, zupełnie inny mechanizm podglądu na
  żywym storefroncie)**. `responsive-preview-panel.tsx` nasłuchuje `message`, waliduje `event.origin`
  względem originu bieżącego `previewUrl`, i woła nowy prop `onBlockSelect`; `page-builder.tsx`
  (`handlePreviewBlockSelect`) dopasowuje kliknięty `blockId` (DB `id`) do sekcji/bloku w lokalnym stanie
  i ustawia zaznaczenie w inspektorze. **Ograniczenie udokumentowane, nie naprawione**: nowo dodane
  bloki nie mają DB `id` dopóki strona nie zostanie zapisana i przeładowana (odpowiedź zapisu nigdy nie
  aktualizuje `id` w stanie klienta) — klik w taki blok w podglądzie jest no-opem.
- **Podgląd bez zapisu**: nowy endpoint `POST admin.cms.pages.builder.preview-draft`
  (`PageBuilderController::previewDraft()`) — waliduje snapshot łagodnie (te same reguły co autosave,
  `UpdatePageBuilderRequest` rozszerzony o tę trasę), cache'uje go przez nowe
  `PagePreviewService::cacheDraftSnapshot()`/`findCachedDraft()` (Laravel cache, nie baza) pod świeżym
  tokenem, zwraca URL podglądu w tym samym formacie co `previewUrl()`. `Api\V1\PageController::show()`
  sprawdza cache PRZED istniejącym lookupem `PagePreviewToken` w bazie. `builder.tsx` debounce'uje
  wywołanie ~1,2 s po każdej zmianie `sections` (niezależnie i szybciej niż debounce autozapisu 5 s/60 s),
  więc iframe pokazuje niezapisane zmiany niemal natychmiast.
- **Naprawiony przy okazji bug** (zgłoszony użytkownikowi przed kontynuacją, zaakceptowany do naprawy):
  `PageRenderer` (client) miał bezwarunkowe `if (!page.is_published) return null;` — podgląd zupełnie
  nowej, nigdy niepublikowanej strony przez `?preview_token=` nie renderował nic, mimo że warstwa API na
  to pozwalała. Naprawione przez ominięcie tego warunku, gdy `isBuilderPreview` jest `true`.
- Testy: `PagePreviewDraftEndpointTest` (endpoint cache'uje i nie dotyka bazy), `page-renderer-preview.test.tsx`
  (bypass `is_published`), rozszerzony `page-builder-renderers.test.tsx` (`data-block-id` w DOM).

### Usunięcie canvasu

- Usunięto `canvas-block-preview.tsx` (44,6 KB) + `.types.ts` + `.test.tsx`, `canvas-view.tsx` + `.types.ts`.
- Usunięto przełącznik Cards/Canvas z `builder-toolbar.tsx` (+ ikony `LayoutDashboard`/`List`, teraz
  nieużywane) i `viewMode`/`onViewModeChange` z `builder-toolbar.types.ts`.
- `page-builder.tsx`: usunięto stan `viewMode`, `inspectorOpen`, funkcje `handleEditBlock`/`handleInlineEdit`
  (istniały wyłącznie dla canvasu) oraz martwy już fallback „standalone inspector” (renderowany dawniej
  tylko gdy `viewMode !== 'cards'`). `ResponsivePreviewPanel` (iframe) jest teraz jedynym widokiem edytora.
  Przy okazji usunięto z hooka `useBuilderState` funkcję `updateBlockConfigurationField` — używana
  wyłącznie przez usunięty `handleInlineEdit`.
- Usunięto osierocone klucze tłumaczeń `builder.cards`/`builder.canvas`/`builder.cards_view`/
  `builder.canvas_view` z `lang/{en,pl}/admin.php`.
- `.ai/guide.md`: B11 („Inline Editing / Canvas View”) oznaczone jako usunięte w B20; B16 („Simple/Advanced”)
  zaktualizowane (nie przełącza już na Canvas); nowy wpis B20 opisujący całość zmiany; USER_GUIDE.md
  (nowy opis klik-do-zaznaczenia zamiast opisu Canvas), DEVELOPER_GUIDE.md (sekcja „Canvas View” zastąpiona
  „Click-to-select in the preview”, „Responsive Preview” zaktualizowana o `previewDraft()`, Krok 6 w §14.4
  uproszczony — canvas usunięty, `BlockThumbnail` ma fallback więc krok jest w pełni opcjonalny).

### Zweryfikowane
`make check` zielone (3×, po każdej partii: klik-do-zaznaczenia+endpoint, usunięcie plików canvasu,
dokumentacja). `php artisan test --compact` — 904 passed / 3 skipped. `npx vitest run` (client, pełny) —
2 znane, niepowiązane, wcześniej istniejące awarie (`metafields.test.ts`, potwierdzone przez `git stash` na
czystym drzewie), zero nowych. `npx vitest run` (server, pełny) — 2 znane, wcześniej istniejące awarie
(`dynamic-block-form.test.tsx`, `media-picker-modal.test.tsx`, opisane w Fazie 3), `canvas-block-preview.test.tsx`
poprawnie zniknął z listy plików testowych. `npm run types`/`eslint --max-warnings=0`/`prettier --check`
zielone po obu stronach monorepo.
