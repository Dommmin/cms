<?php

declare(strict_types=1);

/**
 * Page builder block translations — labels/descriptions/placeholders/enum
 * options for schema-driven fields defined in config/blocks.php.
 *
 * The literal string in config/blocks.php is always the English fallback;
 * this file only needs to cover locales that diverge from it (see
 * useBlockFieldTranslation in resources/js/features/page-builder).
 */

return [
    'hero_banner' => [
        'name' => 'Baner powitalny (Hero)',
        'description' => 'Pełnej szerokości sekcja powitalna z tytułem, podtytułem i maks. dwoma przyciskami CTA',
        'fields' => [
            'title' => [
                'label' => 'Nagłówek',
                'placeholder' => 'Wpisz chwytliwy nagłówek...',
            ],
            'subtitle' => [
                'label' => 'Podnagłówek',
                'placeholder' => 'Tekst pomocniczy pod nagłówkiem',
            ],
            'cta_text' => [
                'label' => 'Etykieta głównego przycisku',
                'placeholder' => 'np. Kup teraz',
            ],
            'cta_url' => [
                'label' => 'Adres URL głównego przycisku',
                'placeholder' => 'https://',
            ],
            'cta_style' => [
                'label' => 'Styl głównego przycisku',
                'options' => [
                    'primary' => 'Główny',
                    'secondary' => 'Dodatkowy',
                    'outline' => 'Kontur',
                    'ghost' => 'Przezroczysty',
                ],
            ],
            'cta2_text' => [
                'label' => 'Etykieta dodatkowego przycisku',
                'placeholder' => 'np. Dowiedz się więcej',
            ],
            'cta2_url' => [
                'label' => 'Adres URL dodatkowego przycisku',
                'placeholder' => 'https://',
            ],
            'cta2_style' => [
                'label' => 'Styl dodatkowego przycisku',
                'options' => [
                    'primary' => 'Główny',
                    'secondary' => 'Dodatkowy',
                    'outline' => 'Kontur',
                    'ghost' => 'Przezroczysty',
                ],
            ],
            'text_alignment' => [
                'label' => 'Wyrównanie tekstu',
                'options' => [
                    'left' => 'Lewo',
                    'center' => 'Wyśrodkowany',
                    'right' => 'Prawo',
                ],
            ],
            'overlay_opacity' => [
                'label' => 'Przezroczystość nakładki (%)',
            ],
            'min_height' => [
                'label' => 'Minimalna wysokość (px)',
            ],
        ],
    ],

    'rich_text' => [
        'name' => 'Tekst sformatowany',
        'description' => 'Edytor WYSIWYG do formatowanego tekstu, nagłówków, list i linków',
        'fields' => [
            'content' => [
                'label' => 'Treść',
            ],
            'max_width' => [
                'label' => 'Maksymalna szerokość',
                'options' => [
                    'narrow' => 'Wąski',
                    'medium' => 'Średni',
                    'wide' => 'Szeroki',
                    'full' => 'Pełna szerokość',
                ],
            ],
        ],
    ],

    'featured_products' => [
        'name' => 'Polecane produkty',
        'description' => 'Siatka polecanych produktów, wybranych ręcznie lub automatycznie',
        'fields' => [
            'filter_mode' => [
                'label' => 'Źródło produktów',
                'options' => [
                    'manual' => 'Wybór ręczny',
                    'featured' => 'Polecane produkty',
                ],
            ],
            'title' => [
                'label' => 'Tytuł sekcji',
                'placeholder' => 'np. Bestsellery',
            ],
            'display_mode' => [
                'label' => 'Tryb wyświetlania',
                'options' => [
                    'grid' => 'Siatka',
                    'carousel' => 'Karuzela',
                    'list' => 'Lista',
                ],
            ],
            'items_per_row' => [
                'label' => 'Elementów w rzędzie',
            ],
            'max_items' => [
                'label' => 'Maks. liczba pokazywanych elementów',
            ],
            'show_price' => [
                'label' => 'Pokaż cenę',
            ],
            'show_add_to_cart' => [
                'label' => 'Pokaż przycisk „Dodaj do koszyka”',
            ],
            'show_badges' => [
                'label' => 'Pokaż odznaki produktu (Nowość, Promocja itd.)',
            ],
        ],
    ],

    'categories_grid' => [
        'name' => 'Siatka kategorii',
        'description' => 'Siatka kategorii ze zdjęciami i linkami',
        'fields' => [
            'title' => [
                'label' => 'Tytuł sekcji',
            ],
            'columns' => [
                'label' => 'Liczba kolumn',
            ],
            'show_labels' => [
                'label' => 'Pokaż nazwy kategorii',
            ],
            'style' => [
                'label' => 'Styl karty',
                'options' => [
                    'square' => 'Kwadrat',
                    'circle' => 'Okrąg',
                    'wide' => 'Szeroki',
                ],
            ],
        ],
    ],

    'promotional_banner' => [
        'name' => 'Baner promocyjny',
        'description' => 'Wyróżniony baner z komunikatem promocyjnym i przyciskiem',
        'fields' => [
            'title' => [
                'label' => 'Tytuł',
                'placeholder' => 'np. Letnia wyprzedaż – do 50% zniżki',
            ],
            'subtitle' => [
                'label' => 'Podtytuł',
            ],
            'badge_text' => [
                'label' => 'Etykieta odznaki',
                'placeholder' => 'np. Czas ograniczony',
            ],
            'link_text' => [
                'label' => 'Etykieta przycisku',
                'placeholder' => 'np. Zobacz wyprzedaż',
            ],
            'link_url' => [
                'label' => 'Adres URL przycisku',
            ],
            'background_color' => [
                'label' => 'Kolor tła',
            ],
            'text_color' => [
                'label' => 'Kolor tekstu',
            ],
        ],
    ],

    'newsletter_signup' => [
        'name' => 'Zapis do newslettera',
        'description' => 'Formularz zapisu na newsletter z polem e-mail',
        'fields' => [
            'title' => [
                'label' => 'Nagłówek',
                'placeholder' => 'np. Bądź na bieżąco',
            ],
            'description' => [
                'label' => 'Opis',
                'placeholder' => 'Krótki opis Twojego newslettera',
            ],
            'button_text' => [
                'label' => 'Etykieta przycisku',
                'placeholder' => 'Zapisz się',
            ],
            'placeholder_text' => [
                'label' => 'Tekst zastępczy pola',
            ],
            'success_message' => [
                'label' => 'Komunikat powodzenia',
            ],
            'background_color' => [
                'label' => 'Kolor tła',
            ],
        ],
    ],

    'testimonials' => [
        'name' => 'Opinie klientów',
        'description' => 'Opinie i recenzje klientów w formie kart lub karuzeli',
        'fields' => [
            'title' => [
                'label' => 'Tytuł sekcji',
                'placeholder' => 'np. Co mówią nasi klienci',
            ],
            'display_mode' => [
                'label' => 'Tryb wyświetlania',
                'options' => [
                    'grid' => 'Siatka',
                    'carousel' => 'Karuzela',
                    'single' => 'Pojedynczy',
                ],
            ],
            'show_rating' => [
                'label' => 'Pokaż ocenę w gwiazdkach',
            ],
            'items' => [
                'label' => 'Opinie',
                'items' => [
                    'author' => [
                        'label' => 'Imię i nazwisko autora',
                        'placeholder' => 'Anna Kowalska',
                    ],
                    'role' => [
                        'label' => 'Stanowisko / firma',
                        'placeholder' => 'CEO w Acme',
                    ],
                    'content' => [
                        'label' => 'Cytat',
                    ],
                    'rating' => [
                        'label' => 'Ocena (1–5)',
                    ],
                ],
            ],
        ],
    ],

    'image_gallery' => [
        'name' => 'Galeria zdjęć',
        'description' => 'Siatka lub karuzela zdjęć z opcjonalnym lightboxem',
        'fields' => [
            'title' => [
                'label' => 'Tytuł sekcji',
            ],
            'layout' => [
                'label' => 'Układ galerii',
                'options' => [
                    'grid' => 'Siatka',
                    'masonry' => 'Murarka (masonry)',
                    'carousel' => 'Karuzela',
                ],
            ],
            'columns' => [
                'label' => 'Liczba kolumn (tylko siatka)',
            ],
            'enable_lightbox' => [
                'label' => 'Włącz podgląd na pełnym ekranie po kliknięciu',
            ],
            'show_captions' => [
                'label' => 'Pokaż podpisy zdjęć',
            ],
        ],
    ],

    'video_embed' => [
        'name' => 'Osadzone wideo',
        'description' => 'Osadzony film z YouTube lub Vimeo',
        'fields' => [
            'title' => [
                'label' => 'Tytuł',
            ],
            'video_url' => [
                'label' => 'Adres URL wideo (YouTube / Vimeo)',
                'placeholder' => 'https://www.youtube.com/watch?v=...',
            ],
            'autoplay' => [
                'label' => 'Autoodtwarzanie (wyciszone)',
            ],
            'loop' => [
                'label' => 'Zapętlenie',
            ],
            'show_controls' => [
                'label' => 'Pokaż elementy sterowania odtwarzaczem',
            ],
            'aspect_ratio' => [
                'label' => 'Proporcje obrazu',
                'options' => [
                    '16:9' => '16:9 (panoramiczny)',
                    '4:3' => '4:3 (standardowy)',
                    '1:1' => '1:1 (kwadrat)',
                    '9:16' => '9:16 (pionowy)',
                ],
            ],
        ],
    ],

    'custom_html' => [
        'name' => 'Własny HTML',
        'description' => 'Dowolny kod HTML/CSS — tylko dla uprawnionych użytkowników',
        'fields' => [
            'html' => [
                'label' => 'HTML',
                'placeholder' => '<div>Twój HTML tutaj</div>',
            ],
            'css' => [
                'label' => 'CSS (ograniczony do bloku)',
                'placeholder' => '.moja-klasa { color: red; }',
            ],
        ],
    ],

    'two_columns' => [
        'name' => 'Dwie kolumny',
        'description' => 'Sekcja podzielona na dwie kolumny treści',
        'fields' => [
            'left_content' => [
                'label' => 'Treść lewej kolumny',
            ],
            'right_content' => [
                'label' => 'Treść prawej kolumny',
            ],
            'ratio' => [
                'label' => 'Proporcje kolumn',
                'options' => [
                    '50-50' => '50 / 50',
                    '60-40' => '60 / 40',
                    '40-60' => '40 / 60',
                    '70-30' => '70 / 30',
                    '30-70' => '30 / 70',
                ],
            ],
            'vertical_alignment' => [
                'label' => 'Wyrównanie w pionie',
                'options' => [
                    'top' => 'Góra',
                    'middle' => 'Środek',
                    'bottom' => 'Dół',
                ],
            ],
            'reverse_on_mobile' => [
                'label' => 'Odwróć kolejność kolumn na telefonie',
            ],
        ],
    ],

    'three_columns' => [
        'name' => 'Trzy kolumny',
        'description' => 'Sekcja podzielona na trzy kolumny treści',
        'fields' => [
            'column_1_title' => [
                'label' => 'Tytuł kolumny 1',
            ],
            'column_1_content' => [
                'label' => 'Treść kolumny 1',
            ],
            'column_2_title' => [
                'label' => 'Tytuł kolumny 2',
            ],
            'column_2_content' => [
                'label' => 'Treść kolumny 2',
            ],
            'column_3_title' => [
                'label' => 'Tytuł kolumny 3',
            ],
            'column_3_content' => [
                'label' => 'Treść kolumny 3',
            ],
            'vertical_alignment' => [
                'label' => 'Wyrównanie w pionie',
                'options' => [
                    'top' => 'Góra',
                    'middle' => 'Środek',
                    'bottom' => 'Dół',
                ],
            ],
        ],
    ],

    'accordion' => [
        'name' => 'Akordeon',
        'description' => 'Rozwijana lista pytań i odpowiedzi (np. FAQ)',
        'fields' => [
            'title' => [
                'label' => 'Tytuł sekcji',
            ],
            'allow_multiple_open' => [
                'label' => 'Pozwól na kilka rozwiniętych naraz',
            ],
            'items' => [
                'label' => 'Elementy',
                'items' => [
                    'title' => [
                        'label' => 'Pytanie / tytuł',
                        'placeholder' => 'Pytanie?',
                    ],
                    'content' => [
                        'label' => 'Odpowiedź / treść',
                    ],
                ],
            ],
        ],
    ],

    'tabs' => [
        'name' => 'Zakładki',
        'description' => 'Treść podzielona na zakładki',
        'fields' => [
            'tabs' => [
                'label' => 'Zakładki',
                'items' => [
                    'title' => [
                        'label' => 'Etykieta zakładki',
                        'placeholder' => 'Nazwa zakładki',
                    ],
                    'content' => [
                        'label' => 'Treść zakładki',
                    ],
                ],
            ],
        ],
    ],

    'map' => [
        'name' => 'Mapa',
        'description' => 'Mapa z lokalizacją sklepu lub punktu odbioru',
        'fields' => [
            'store_id' => [
                'label' => 'ID sklepu (opcjonalnie)',
            ],
            'lat' => [
                'label' => 'Szerokość geograficzna (zapasowa)',
            ],
            'lng' => [
                'label' => 'Długość geograficzna (zapasowa)',
            ],
            'title' => [
                'label' => 'Tytuł mapy',
            ],
            'zoom' => [
                'label' => 'Powiększenie',
            ],
            'height' => [
                'label' => 'Wysokość (px)',
            ],
        ],
    ],

    'featured_posts' => [
        'name' => 'Polecane artykuły',
        'description' => 'Siatka polecanych wpisów z bloga',
        'fields' => [
            'title' => [
                'label' => 'Tytuł sekcji',
                'placeholder' => 'np. Najnowsze artykuły',
            ],
            'subtitle' => [
                'label' => 'Podtytuł sekcji',
                'placeholder' => 'Krótki opis pod nagłówkiem',
            ],
            'source' => [
                'label' => 'Źródło wpisów',
                'description' => 'Ręcznie: wybierz wpisy w sekcji „Powiązana treść”. Najnowsze: automatycznie pobiera ostatnio opublikowane.',
                'options' => [
                    'manual' => 'Wybór ręczny',
                    'latest' => 'Najnowsze wpisy',
                    'category' => 'Wg kategorii',
                ],
            ],
            'max_items' => [
                'label' => 'Maks. liczba pokazywanych wpisów',
            ],
            'columns' => [
                'label' => 'Liczba kolumn',
            ],
            'display_mode' => [
                'label' => 'Tryb wyświetlania',
                'options' => [
                    'grid' => 'Siatka',
                    'list' => 'Lista',
                    'carousel' => 'Karuzela',
                ],
            ],
            'show_excerpt' => [
                'label' => 'Pokaż zajawkę',
            ],
            'show_author' => [
                'label' => 'Pokaż autora',
            ],
            'show_date' => [
                'label' => 'Pokaż datę publikacji',
            ],
            'show_category' => [
                'label' => 'Pokaż odznakę kategorii',
            ],
            'show_read_time' => [
                'label' => 'Pokaż szacowany czas czytania',
            ],
            'cta_text' => [
                'label' => 'Etykieta przycisku „Zobacz wszystkie”',
                'placeholder' => 'np. Czytaj bloga',
            ],
            'cta_url' => [
                'label' => 'Adres URL przycisku „Zobacz wszystkie”',
                'placeholder' => '/blog',
            ],
        ],
    ],

    'stats_counter' => [
        'name' => 'Liczniki statystyk',
        'description' => 'Liczniki statystyk z animacją przy przewijaniu',
        'fields' => [
            'title' => [
                'label' => 'Tytuł sekcji',
                'placeholder' => 'np. Liczby, które mówią same za siebie',
            ],
            'subtitle' => [
                'label' => 'Podtytuł sekcji',
            ],
            'style' => [
                'label' => 'Styl karty',
                'options' => [
                    'plain' => 'Zwykły',
                    'card' => 'Karta',
                    'bordered' => 'Z obramowaniem',
                    'icon' => 'Ikona',
                ],
            ],
            'columns' => [
                'label' => 'Liczba kolumn',
            ],
            'animate_numbers' => [
                'label' => 'Animuj liczby przy przewijaniu',
            ],
            'stats' => [
                'label' => 'Statystyki',
                'items' => [
                    'value' => [
                        'label' => 'Wartość',
                        'placeholder' => 'np. 5000',
                    ],
                    'suffix' => [
                        'label' => 'Przyrostek',
                        'placeholder' => 'np. + lub %',
                    ],
                    'label' => [
                        'label' => 'Etykieta',
                        'placeholder' => 'np. Zadowoleni klienci',
                    ],
                    'icon' => [
                        'label' => 'Ikona (nazwa z biblioteki Lucide)',
                        'placeholder' => 'np. użytkowników',
                    ],
                ],
            ],
        ],
    ],

    'call_to_action' => [
        'name' => 'Wezwanie do działania (CTA)',
        'description' => 'Sekcja zachęcająca do działania z przyciskiem',
        'fields' => [
            'title' => [
                'label' => 'Nagłówek',
                'placeholder' => 'Gotowy, by zacząć?',
            ],
            'subtitle' => [
                'label' => 'Podnagłówek',
                'placeholder' => 'Dołącz do tysięcy klientów...',
            ],
            'alignment' => [
                'label' => 'Wyrównanie',
                'options' => [
                    'left' => 'Lewo',
                    'center' => 'Wyśrodkowany',
                    'right' => 'Prawo',
                ],
            ],
            'style' => [
                'label' => 'Styl',
                'options' => [
                    'plain' => 'Zwykły',
                    'gradient' => 'Gradient',
                    'dark' => 'Ciemny',
                    'brand' => 'Kolor marki',
                    'image' => 'Obraz',
                ],
            ],
            'primary_label' => [
                'label' => 'Etykieta głównego przycisku',
                'placeholder' => 'Zacznij teraz',
            ],
            'primary_url' => [
                'label' => 'Adres URL głównego przycisku',
            ],
            'secondary_label' => [
                'label' => 'Etykieta dodatkowego przycisku',
                'placeholder' => 'Dowiedz się więcej',
            ],
            'secondary_url' => [
                'label' => 'Adres URL dodatkowego przycisku',
            ],
            'badge_text' => [
                'label' => 'Tekst odznaki (opcjonalnie)',
                'placeholder' => 'np. Nowa funkcja',
            ],
        ],
    ],

    'pricing_table' => [
        'name' => 'Tabela cenowa',
        'description' => 'Porównanie planów cenowych',
        'fields' => [
            'title' => [
                'label' => 'Tytuł sekcji',
                'placeholder' => 'Proste, przejrzyste ceny',
            ],
            'subtitle' => [
                'label' => 'Podtytuł sekcji',
            ],
            'currency_symbol' => [
                'label' => 'Symbol waluty',
            ],
            'billing_toggle' => [
                'label' => 'Pokaż przełącznik miesięcznie/rocznie',
            ],
            'plans' => [
                'label' => 'Plany',
                'items' => [
                    'name' => [
                        'label' => 'Nazwa planu',
                        'placeholder' => 'Pro',
                    ],
                    'badge' => [
                        'label' => 'Odznaka (np. „Najpopularniejszy”)',
                    ],
                    'price_monthly' => [
                        'label' => 'Cena miesięczna',
                        'placeholder' => '49',
                    ],
                    'price_yearly' => [
                        'label' => 'Cena roczna',
                        'placeholder' => '39',
                    ],
                    'description' => [
                        'label' => 'Krótki opis',
                    ],
                    'features' => [
                        'label' => 'Cechy (jedna na linię)',
                        'placeholder' => 'Nieograniczona liczba produktów
Wsparcie e-mail
Analityka',
                    ],
                    'cta_label' => [
                        'label' => 'Etykieta przycisku',
                        'placeholder' => 'Zacznij teraz',
                    ],
                    'cta_url' => [
                        'label' => 'Adres URL przycisku',
                    ],
                    'is_featured' => [
                        'label' => 'Wyróżnij ten plan',
                    ],
                ],
            ],
        ],
    ],

    'brands_slider' => [
        'name' => 'Slider marek',
        'description' => 'Przewijany pasek log marek',
        'fields' => [
            'title' => [
                'label' => 'Tytuł sekcji',
                'placeholder' => 'np. Zaufane marki',
            ],
            'source' => [
                'label' => 'Źródło',
                'description' => 'Wszystkie: pokazuje każdą aktywną markę. Ręcznie: wybierz marki w sekcji „Powiązana treść”.',
                'options' => [
                    'all' => 'Wszystkie',
                    'manual' => 'Wybór ręczny',
                ],
            ],
            'speed' => [
                'label' => 'Szybkość przewijania',
                'options' => [
                    'slow' => 'Wolno',
                    'normal' => 'Normalnie',
                    'fast' => 'Szybko',
                ],
            ],
            'logo_height' => [
                'label' => 'Wysokość logo (px)',
            ],
            'grayscale' => [
                'label' => 'Loga w skali szarości (kolor po najechaniu)',
            ],
        ],
    ],

    'logo_cloud' => [
        'name' => 'Loga partnerów',
        'description' => 'Statyczna siatka log partnerów',
        'fields' => [
            'title' => [
                'label' => 'Tytuł sekcji',
                'placeholder' => 'np. Zaufali nam',
            ],
            'columns' => [
                'label' => 'Liczba kolumn',
            ],
            'logo_height' => [
                'label' => 'Wysokość logo (px)',
            ],
            'grayscale' => [
                'label' => 'Loga w skali szarości (kolor po najechaniu)',
            ],
        ],
    ],

    'countdown_timer' => [
        'name' => 'Odliczanie czasu',
        'description' => 'Odliczanie do wybranej daty i godziny',
        'fields' => [
            'title' => [
                'label' => 'Nagłówek',
                'placeholder' => 'Wyprzedaż błyskawiczna kończy się za',
            ],
            'subtitle' => [
                'label' => 'Podnagłówek',
            ],
            'target_date' => [
                'label' => 'Docelowa data i godzina (ISO 8601)',
                'description' => 'Format: RRRR-MM-DDTGG:MM:SS',
                'placeholder' => '2026-12-31T23:59:00',
            ],
            'show_labels' => [
                'label' => 'Pokaż etykiety dni / godzin / minut / sekund',
            ],
            'expired_message' => [
                'label' => 'Komunikat po upływie czasu',
                'placeholder' => 'Ta oferta się zakończyła.',
            ],
            'cta_label' => [
                'label' => 'Etykieta przycisku CTA',
            ],
            'cta_url' => [
                'label' => 'Adres URL przycisku CTA',
            ],
            'style' => [
                'label' => 'Styl',
                'options' => [
                    'light' => 'Jasny',
                    'dark' => 'Ciemny',
                    'brand' => 'Kolor marki',
                ],
            ],
        ],
    ],

    'timeline' => [
        'name' => 'Oś czasu',
        'description' => 'Chronologiczna oś wydarzeń',
        'fields' => [
            'title' => [
                'label' => 'Tytuł sekcji',
            ],
            'subtitle' => [
                'label' => 'Podtytuł sekcji',
            ],
            'layout' => [
                'label' => 'Układ',
                'options' => [
                    'left' => 'Lewo',
                    'center' => 'Wyśrodkowany',
                    'right' => 'Prawo',
                ],
            ],
            'items' => [
                'label' => 'Elementy osi czasu',
                'items' => [
                    'date' => [
                        'label' => 'Data / rok',
                        'placeholder' => '2020',
                    ],
                    'title' => [
                        'label' => 'Tytuł',
                        'placeholder' => 'Rok założenia firmy',
                    ],
                    'description' => [
                        'label' => 'Opis',
                    ],
                    'icon' => [
                        'label' => 'Ikona (nazwa z biblioteki Lucide)',
                        'placeholder' => 'star',
                    ],
                ],
            ],
        ],
    ],

    'team_members' => [
        'name' => 'Zespół',
        'description' => 'Siatka kart członków zespołu',
        'fields' => [
            'title' => [
                'label' => 'Tytuł sekcji',
                'placeholder' => 'Poznaj zespół',
            ],
            'subtitle' => [
                'label' => 'Podtytuł sekcji',
            ],
            'columns' => [
                'label' => 'Liczba kolumn',
            ],
            'members' => [
                'label' => 'Członkowie zespołu',
                'items' => [
                    'name' => [
                        'label' => 'Imię i nazwisko',
                        'placeholder' => 'Jan Kowalski',
                    ],
                    'role' => [
                        'label' => 'Stanowisko',
                        'placeholder' => 'CEO i założyciel',
                    ],
                    'bio' => [
                        'label' => 'Krótki opis',
                    ],
                    'photo_url' => [
                        'label' => 'Adres URL zdjęcia',
                    ],
                    'linkedin_url' => [
                        'label' => 'Adres URL LinkedIn',
                    ],
                    'twitter_url' => [
                        'label' => 'Adres URL Twitter/X',
                    ],
                ],
            ],
        ],
    ],

    'icon_list' => [
        'name' => 'Lista z ikonami',
        'description' => 'Lista cech lub zalet z ikonami',
        'fields' => [
            'title' => [
                'label' => 'Tytuł sekcji',
                'placeholder' => 'Dlaczego my',
            ],
            'subtitle' => [
                'label' => 'Podtytuł sekcji',
            ],
            'columns' => [
                'label' => 'Liczba kolumn',
            ],
            'style' => [
                'label' => 'Styl elementu',
                'options' => [
                    'horizontal' => 'Poziomy',
                    'centered' => 'Wyśrodkowany',
                    'compact' => 'Kompaktowy',
                ],
            ],
            'icon_color' => [
                'label' => 'Kolor ikony',
            ],
            'items' => [
                'label' => 'Elementy',
                'items' => [
                    'icon' => [
                        'label' => 'Ikona',
                        'placeholder' => 'check, star, shield, truck, lock…',
                    ],
                    'title' => [
                        'label' => 'Tytuł',
                    ],
                    'description' => [
                        'label' => 'Opis',
                    ],
                ],
            ],
        ],
    ],

    'steps_process' => [
        'name' => 'Jak to działa (kroki)',
        'description' => 'Ponumerowane kroki wyjaśniające proces',
        'fields' => [
            'title' => [
                'label' => 'Tytuł sekcji',
                'placeholder' => 'Jak to działa',
            ],
            'subtitle' => [
                'label' => 'Podtytuł sekcji',
            ],
            'layout' => [
                'label' => 'Układ',
                'options' => [
                    'horizontal' => 'Poziomy',
                    'vertical' => 'Pionowy',
                    'numbered' => 'Numerowany',
                ],
            ],
            'steps' => [
                'label' => 'Kroki',
                'items' => [
                    'title' => [
                        'label' => 'Tytuł kroku',
                    ],
                    'description' => [
                        'label' => 'Opis',
                    ],
                    'icon' => [
                        'label' => 'Ikona (opcjonalnie)',
                        'placeholder' => 'check, star…',
                    ],
                ],
            ],
        ],
    ],

    'trust_badges' => [
        'name' => 'Znaki zaufania',
        'description' => 'Rząd ikon budujących zaufanie (dostawa, zwroty, płatność)',
        'fields' => [
            'style' => [
                'label' => 'Styl',
                'options' => [
                    'row' => 'Rząd',
                    'card' => 'Karta',
                    'minimal' => 'Minimalny',
                ],
            ],
            'badges' => [
                'label' => 'Odznaki',
                'items' => [
                    'icon' => [
                        'label' => 'Ikona',
                        'placeholder' => 'truck, shield, return, lock, award…',
                    ],
                    'label' => [
                        'label' => 'Etykieta',
                        'placeholder' => 'Darmowa dostawa',
                    ],
                    'sublabel' => [
                        'label' => 'Podetykieta',
                        'placeholder' => 'Przy zamówieniach powyżej 200 zł',
                    ],
                ],
            ],
        ],
    ],

    'form_embed' => [
        'name' => 'Formularz',
        'description' => 'Osadzony formularz kontaktowy zdefiniowany w module Formularze',
        'fields' => [
            'title' => [
                'label' => 'Nagłówek nad formularzem',
                'placeholder' => 'np. Skontaktuj się z nami',
            ],
            'description' => [
                'label' => 'Opis',
            ],
            'success_redirect_url' => [
                'label' => 'Adres przekierowania po wysłaniu',
                'placeholder' => '/dziekujemy',
            ],
        ],
    ],

    'alert_banner' => [
        'name' => 'Baner z alertem',
        'description' => 'Baner z komunikatem, możliwy do zamknięcia',
        'fields' => [
            'message' => [
                'label' => 'Treść komunikatu',
            ],
            'link' => [
                'label' => 'Adres URL linku',
            ],
            'link_label' => [
                'label' => 'Etykieta linku',
            ],
            'variant' => [
                'label' => 'Wariant',
                'options' => [
                    'info' => 'Informacja',
                    'warning' => 'Ostrzeżenie',
                    'success' => 'Sukces',
                    'error' => 'Błąd',
                ],
            ],
            'dismissable' => [
                'label' => 'Można zamknąć',
            ],
        ],
    ],

    'pricing_cards' => [
        'name' => 'Karty cenowe',
        'description' => 'Karty cenowe z przełącznikiem miesięcznie/rocznie',
        'fields' => [
            'title' => [
                'label' => 'Tytuł sekcji',
            ],
            'subtitle' => [
                'label' => 'Podtytuł',
            ],
            'show_toggle' => [
                'label' => 'Pokaż przełącznik miesięcznie/rocznie',
            ],
        ],
    ],

];
