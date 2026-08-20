<?php

declare(strict_types=1);

return [

    'errors' => [
        'max_per_page' => 'Na stronie może być co najwyżej :count blok(ów) „:label".',
        'top_position_only' => 'Blok „:label" może znajdować się tylko na górze strony (pierwsza sekcja).',
    ],

    'validation' => [
        'max_bytes' => 'Zawartość tego bloku jest za duża — nie może przekraczać 64 KB.',
        'invalid_block_type' => 'Wybrany typ bloku jest nieprawidłowy.',
        'custom_html_disabled' => 'Bloki z własnym HTML są wyłączone.',
        'custom_html_forbidden' => 'Nie masz uprawnień do zarządzania blokami z własnym HTML.',
        'field_not_allowed' => 'Pole „:field" nie jest dozwolone dla tego typu bloku.',
        'field_required' => 'Pole „:field" jest wymagane.',
        'must_be_string' => 'Pole „:field" musi być tekstem.',
        'max_length' => 'Pole „:field" nie może być dłuższe niż :max znaków.',
        'invalid_selection' => 'Wybrana wartość dla pola „:field" jest nieprawidłowa.',
        'invalid_url' => 'Pole „:field" musi być prawidłowym adresem URL, ścieżką względną, linkiem e-mail, linkiem telefonicznym lub kotwicą.',
        'invalid_email' => 'Pole „:field" musi być prawidłowym adresem e-mail.',
        'invalid_color' => 'Pole „:field" musi być prawidłowym kolorem hex.',
        'must_be_integer' => 'Pole „:field" musi być liczbą całkowitą.',
        'must_be_number' => 'Pole „:field" musi być liczbą.',
        'must_be_boolean' => 'Pole „:field" musi być włączone lub wyłączone.',
        'must_be_array' => 'Pole „:field" musi być listą.',
        'must_be_object' => 'Pole „:field" jest nieprawidłowe.',
        'item_of' => 'element :position listy „:label"',
        'min_value' => 'Pole „:field" musi wynosić co najmniej :min.',
        'max_value' => 'Pole „:field" nie może być większe niż :max.',
    ],

];
