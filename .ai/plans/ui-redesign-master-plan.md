# UI/UX Redesign — Master Plan

> Cel: przestać wyglądać jak domyślny shadcn. Storefront ma być **zapamiętywalny**,
> admin ma być **szybki w obsłudze**. Dwa różne języki wizualne, jeden fundament techniczny.

Status: **draft do akceptacji** · Zakres: `client/` (storefront) + `server/resources/js` (admin SPA)

---

## 1. Diagnoza — dlaczego to wygląda "jak każda inna aplikacja"

Nie chodzi o bibliotekę. Chodzi o to, że nigdy nie podjęto decyzji projektowych — zostały
wartości domyślne z generatora.

### Storefront (`client/app/globals.css`)

| Token | Obecnie | Problem |
|-------|---------|---------|
| `--primary` | `oklch(0.14 0.005 260)` | Prawie czarny = brak marki. To preset shadcn "neutral". |
| `--font-heading` / `--font-body` | `Inter` / `Inter` | Jeden krój na wszystko → zero hierarchii charakteru. |
| `--font-display` | `Playfair` | Zdefiniowany, **nieużywany**. |
| `--radius` | `0.5rem` na wszystkim | Uniformny promień = wizualna monotonia. |
| `--chart-1..5` | 5× ten sam hue 260 | Wykresy nieczytelne, brak kontrastu kategorii. |
| Cienie | 2 tokeny (`--store-shadow-soft/lifted`) | Brak skali elevacji → wszystko leży płasko. |
| Motion | brak tokenów | Każda animacja ad hoc → niespójny "feel". |

### Admin (`server/resources/css/app.css`)

- `--primary: oklch(0.5 0.12 184.7)` — teal podmieniony w starter kicie Laravela, reszta bez zmian.
- Brak systemu **density** — 155 stron opartych o tabele, wszystkie w jednym rozmiarze.
- Brak skali elevacji i motion (tak samo jak w kliencie).
- **34 sekcje top-level** w `pages/admin/` → to jest źródło "trudne w nawigacji", nie estetyka.

### Wspólne

- 25 komponentów UI w kliencie vs **52** w adminie — rozjechane API, dublowana praca.
- Zero elementów sygnaturowych (nic, co dałoby się rozpoznać na screenshocie bez logo).

---

## 2. Decyzja strategiczna: **zostajemy na shadcn/Radix**

HeroUI odpada. Uzasadnienie:

1. **To wymiana jednego gotowca na drugi.** Estetyka HeroUI (dziedzictwo NextUI) jest równie
   rozpoznawalna co shadcn — zyskalibyśmy "ładniej od razu", ale nadal *cudzy* look.
2. **Kolizja z token contract.** HeroUI theme'uje przez własny plugin Tailwinda i `tailwind-variants`.
   Nasz `globals.css` eksponuje kontrakt tokenów nadpisywalny przez merchanta (model `Theme`,
   `/admin/themes`, live preview). Migracja oznacza przepisanie całego systemu motywów.
3. **Koszt.** 155 stron admina + 77 komponentów UI + page-builder. Migracja to kwartał pracy
   bez żadnej wartości dla użytkownika końcowego.
4. **A11y.** Radix jest dziś najmocniejszą bazą pod WCAG 2.2 AA (mamy skill `a11y-check` i agenta
   `accessibility` — one zakładają tę bazę).

> **Wniosek:** shadcn to nie "layout", to zestaw nieostylowanych prymitywów. Wygląd bierze się
> z warstwy, której u nas nie ma. Budujemy tę warstwę zamiast zmieniać fundament.

### Ale: dwa osobne języki wizualne

Frontend i admin **mają** wyglądać inaczej — inna publiczność, inny cel, inny czas ekspozycji.
Wspólny zostaje tylko fundament techniczny (Radix + kontrakt tokenów + API komponentów).

| | Storefront | Admin |
|---|---|---|
| Cel | Zapamiętywalność, konwersja | Prędkość, gęstość informacji |
| Referencja | edytorial / art-directed commerce | Linear, Stripe, Vercel |
| Typografia | display + body, kontrast krojów | jeden krój, mocna skala rozmiarów |
| Gęstość | przestronna, oddech | zwarta, przełączalna |
| Motion | wyrazisty, sceniczny | funkcjonalny, ≤150 ms |
| Kolor | pełna paleta marki | neutral + akcent stanu |

---

## 3. Co konkretnie sprawia, że coś wygląda "stunning"

Lista rzeczy do wdrożenia — to jest sedno planu, nie ozdobniki.

### 3.1 Typografia

- **Para krojów w storefroncie**: display o charakterze (grotesk o wąskiej szerokości albo serif)
  + neutralny body. `--font-display` już istnieje — wykorzystać albo podmienić świadomie.
- **Fluid scale** na `clamp()` zamiast stałych `--h1-size: 2.5rem`.
- **Optical sizing** (`font-optical-sizing`), ujemny tracking na display (`-0.02em` … `-0.04em`).
- **Tabular numerals** (`font-variant-numeric: tabular-nums`) na cenach, kwotach, tabelach admina.
- Skala 7-stopniowa z jasnymi rolami (display / h1–h4 / body / caption / mono), nie 4 rozmiary.

### 3.2 Kolor

- **Jeden hue sygnaturowy** + **ciepły neutral ramp** (nie czysty szary — szary to znak gotowca).
- Rampy 12-stopniowe w OKLCH generowane programowo, nie ręcznie dobierane.
- Bordery **kolorowane** (neutral z domieszką hue), nie `oklch(0.92 0.01 260)`.
- Osobna paleta wykresów: 5 różnych hue z równą jasnością percepcyjną (obecnie 5× hue 260).
- Kolory semantyczne stanu (success / warning / danger / info) — dziś jest tylko `--destructive`.

### 3.3 Elevacja i powierzchnie

- Skala 6-stopniowa, każdy poziom = **cień ambient + cień kierunkowy** (nie jeden blur).
- Cienie tonowane hue'em tła, nie czarne z alfą.
- Warstwy powierzchni: `base → raised → overlay → sunken` z własnymi bordami.
- Opcjonalna warstwa ziarna/noise na sekcjach hero — tanie, mocno podnosi "premium".

### 3.4 Motion

- Tokeny: `--ease-out-expo`, `--ease-spring`, `--dur-fast|base|slow` — jeden zestaw na całą apkę.
- **View Transitions** (Next 16 wspiera natywnie) na przejściach kategoria → produkt.
- Stagger na siatkach produktów, skeleton → content jako crossfade, nie skok.
- Optimistic UI w koszyku i wishliście.
- **Wszystko za `prefers-reduced-motion`** — to gate, nie opcja.

### 3.5 Elementy sygnaturowe (storefront)

Minimum 3 rzeczy, po których da się rozpoznać sklep bez logo:

- Asymetryczna siatka edytorialna na listingu kategorii (nie równy grid 4×N).
- PDP: sticky galeria ze scrubbingiem + panel informacyjny scrollowany niezależnie.
- Custom focus ring (jest `--store-focus-ring`, ale to domyślny box-shadow).
- Marquee już istnieje (`--animate-marquee`) — użyć świadomie jako element marki, nie ozdobę.

### 3.6 Admin — prędkość jako estetyka

- **IA rework**: 34 sekcje → 6–7 domen (Sprzedaż / Katalog / Treść / Klienci / Marketing /
  Ustawienia / System). To naprawia "trudne w nawigacji".
- `command-palette.tsx` już istnieje → rozbudować do pełnej powierzchni akcji (⌘K jako
  **główna** nawigacja, sidebar jako pomocnicza).
- **Density toggle** (compact / comfortable) na `data-table.tsx` — dotyczy 155 stron.
- Split-view: lista + panel detali zamiast pełnego przejścia strony.
- Sticky bulk-action bar, inline editing w tabelach, zapisywane widoki/filtry.
- Skeletony dopasowane kształtem do treści, nie generyczne prostokąty.

---

## 4. Fazy

Każda faza kończy się gate'em (`make fix && make check` + testy + review agenta `reviewer`).

### Faza 0 — Kierunek (bez kodu) · ~2 dni

- Inwentarz screenshotów: 20 kluczowych ekranów (10 storefront, 10 admin) w light + dark.
- Wybór kierunku wizualnego dla obu apek — 2–3 propozycje, decyzja człowieka.
- **Deliverable:** `.ai/plans/ui-redesign-direction.md` + moodboard.
- **Gate:** akceptacja kierunku. Bez tego nie ruszamy dalej.

### Faza 1 — Fundament tokenów · ~3 dni

- Przebudowa palety w OKLCH (rampy, hue sygnaturowy, semantyka stanów, paleta wykresów).
- Nowe skale: elevacja (6), motion (ease + duration), density (2), typografia (fluid, 7).
- Wdrożenie w obu kontraktach: `client/app/globals.css` + `server/resources/css/app.css`.
- Rozbudowa `design-system-showcase` o nowe grupy (Elevation, Motion, Density, State colors).
- **Gate:** showcase renderuje wszystkie tokeny w light/dark; kontrast AA zweryfikowany.

### Faza 2 — Prymitywy · ~5 dni

- Przepisanie na nowe tokeny: Button, Input, Select, Card, Badge, Table, Tabs, Dialog, Toast.
- **Ujednolicenie API** klient (25) ↔ admin (52): ta sama sygnatura propsów, inny skin.
- Warianty per apka przez `data-*` na `<html>` albo osobne warstwy CSS — bez forka logiki.
- **Gate:** zero regresji wizualnych w Playwright; `make check` zielony.

### Faza 3a — Storefront · ~8 dni

Kolejność wg wpływu na konwersję:
1. PDP (`app/[locale]/[...slug]`) — galeria, wariantownik, sticky add-to-cart.
2. Listing kategorii — siatka edytorialna, filtry, empty states.
3. Koszyk + checkout (`app/checkout`) — najkrótsza ścieżka, mniej pól widocznych naraz.
4. Header / mega-menu / mobile-bottom-nav — hierarchia i mobile.
5. Blog + strony statyczne + konto.
6. Motion layer + View Transitions na końcu, jako warstwa.

### Faza 3b — Admin · ~8 dni

1. Shell: sidebar wg nowej IA, breadcrumbs, ⌘K, notification bell.
2. `data-table.tsx` + `list-filters.tsx` — density, saved views, bulk bar, inline edit.
3. Formularze: `form-field.tsx`, layouty edycji, walidacja inline.
4. Dashboard i `admin/reports` — wykresy na nowej palecie.
5. Page-builder canvas — spójność z resztą admina.

### Faza 4 — Presety motywów · ~4 dni

Storefront jest multi-tenant — "stunning" nie może być jednym wyglądem.

- 3–4 **realnie zaprojektowane** presety (nie tylko podmiana hue): np. Editorial, Minimal,
  Bold, Warm — każdy z własną parą krojów, skalą promieni, gęstością i elevacją.
- Wpięcie w model `Theme` + `ThemeSeeder` + `theme-live-preview.tsx`.
- **Gate:** przełączenie presetu nie psuje żadnego ekranu (Playwright na wszystkich presetach).

### Faza 5 — Polish i bramki jakości · ~3 dni

- A11y WCAG 2.2 AA (agent `accessibility`, skill `a11y-check`) — kontrast, focus, klawiatura.
- `prefers-reduced-motion` na każdej animacji.
- Parytet light/dark na wszystkich ekranach.
- Lighthouse: CLS < 0.1, LCP < 2.5 s (nowe fonty i cienie to realne ryzyko regresji).
- Visual regression baseline w Playwright.
- Aktualizacja `.ai/guide.md`.

**Suma: ~33 dni roboczych.** Fazy 3a i 3b są niezależne — mogą iść równolegle.

---

## 5. Ryzyka

| Ryzyko | Mitygacja |
|--------|-----------|
| Nowe kroje psują LCP/CLS | `next/font` z `display: swap` + preload, budżet ≤2 rodziny na apkę |
| Merchanci mają nadpisane tokeny | Kontrakt tokenów zachowuje nazwy; nowe tokeny mają fallbacki |
| 155 stron admina = duży blast radius | Faza 2 zmienia prymitywy → efekt propaguje się sam; strony tylko punktowo |
| Regresje wizualne | Baseline Playwright **przed** Fazą 1, nie po |
| Cienie i blur biją w wydajność mobile | Budżet: max 2 warstwy cienia, zero `backdrop-filter` na listach |

---

## 6. Czego NIE robimy

- ❌ Migracja na HeroUI / MUI / Mantine.
- ❌ Zmiana wyglądu bez Fazy 0 (skończy się kolejnym gotowcem, tylko innym).
- ❌ Refaktor logiki biznesowej przy okazji redesignu — osobne commity, osobne PR-y.
- ❌ Wspólny wygląd storefrontu i admina.
- ❌ Dodawanie bibliotek animacji poza `framer-motion` (już jest w kliencie).

---

## 7. Następny krok

Faza 0 — inwentarz screenshotów i 2–3 propozycje kierunku wizualnego dla każdej apki.
Do decyzji: czy Faza 0 leci na obu apkach naraz, czy najpierw storefront.
