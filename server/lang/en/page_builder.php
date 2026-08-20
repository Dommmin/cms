<?php

declare(strict_types=1);

return [

    'errors' => [
        'max_per_page' => 'A page can have at most :count block(s) of type ":label".',
        'top_position_only' => 'The ":label" block can only be placed at the top of the page (first section).',
    ],

    'validation' => [
        'max_bytes' => 'This block\'s content is too large — it must not exceed 64KB.',
        'invalid_block_type' => 'The selected block type is invalid.',
        'custom_html_disabled' => 'Custom HTML blocks are disabled.',
        'custom_html_forbidden' => 'You are not allowed to manage custom HTML blocks.',
        'field_not_allowed' => 'The field ":field" is not allowed for this block type.',
        'field_required' => 'The field ":field" is required.',
        'must_be_string' => 'The field ":field" must be text.',
        'max_length' => 'The field ":field" must not be longer than :max characters.',
        'invalid_selection' => 'The selected value for ":field" is invalid.',
        'invalid_url' => 'The field ":field" must be a valid URL, relative path, email link, phone link, or anchor.',
        'invalid_email' => 'The field ":field" must be a valid email address.',
        'invalid_color' => 'The field ":field" must be a valid hex color.',
        'must_be_integer' => 'The field ":field" must be a whole number.',
        'must_be_number' => 'The field ":field" must be a number.',
        'must_be_boolean' => 'The field ":field" must be on or off.',
        'must_be_array' => 'The field ":field" must be a list.',
        'must_be_object' => 'The field ":field" is invalid.',
        'item_of' => '":label" item :position',
        'min_value' => 'The field ":field" must be at least :min.',
        'max_value' => 'The field ":field" must not be greater than :max.',
    ],

];
