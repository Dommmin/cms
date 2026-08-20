<?php

declare(strict_types=1);

namespace App\Services\PageBuilder;

use App\Models\User;
use App\Services\CssSanitizerService;
use App\Services\HtmlSanitizerService;
use Illuminate\Validation\ValidationException;

class BlockConfigurationValidator
{
    private const int MAX_CONFIG_BYTES = 65_536;

    public function __construct(
        private readonly HtmlSanitizerService $htmlSanitizer,
        private readonly CssSanitizerService $cssSanitizer,
    ) {}

    /**
     * @param  array<string, mixed>|null  $configuration
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validateAndSanitize(string $blockType, ?array $configuration, string $attribute, ?User $user = null): array
    {
        $configuration ??= [];
        $errors = [];

        $encoded = json_encode($configuration);
        if ($encoded === false || mb_strlen($encoded) > self::MAX_CONFIG_BYTES) {
            throw ValidationException::withMessages([
                $attribute => $this->t('page_builder.validation.max_bytes'),
            ]);
        }

        $blockConfig = config('blocks.block_types.'.$blockType);
        if (! is_array($blockConfig)) {
            throw ValidationException::withMessages([
                $attribute => $this->t('page_builder.validation.invalid_block_type'),
            ]);
        }

        if ($blockType === 'custom_html') {
            if (! config('blocks.custom_html_enabled', true)) {
                throw ValidationException::withMessages([
                    $attribute => $this->t('page_builder.validation.custom_html_disabled'),
                ]);
            }

            if (! $user?->can('cms.custom_html.manage')) {
                throw ValidationException::withMessages([
                    $attribute => $this->t('page_builder.validation.custom_html_forbidden'),
                ]);
            }
        }

        $schema = $blockConfig['schema'] ?? ['type' => 'object', 'properties' => []];
        $sanitized = $this->validateObject($configuration, $schema, $attribute, $errors, $blockType);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $sanitized;
    }

    /**
     * @param  array<string, mixed>  $value
     * @param  array<string, mixed>  $schema
     * @param  array<string, list<string>>  $errors
     * @return array<string, mixed>
     */
    private function validateObject(array $value, array $schema, string $attribute, array &$errors, ?string $blockType = null): array
    {
        $properties = $schema['properties'] ?? [];

        if (! is_array($properties)) {
            return $value;
        }

        foreach ($value as $key => $fieldValue) {
            if (! array_key_exists($key, $properties)) {
                $errors[$attribute.'.'.$key][] = $this->t('page_builder.validation.field_not_allowed', ['field' => $key]);

                continue;
            }

            if (! is_array($properties[$key])) {
                continue;
            }

            $value[$key] = $this->validateValue($fieldValue, $properties[$key], $attribute.'.'.$key, $errors, $blockType);
        }

        foreach ($properties as $key => $property) {
            if (is_array($property) && ($property['required'] ?? false) === true && ! array_key_exists($key, $value)) {
                $errors[$attribute.'.'.$key][] = $this->t('page_builder.validation.field_required', ['field' => $this->label($key, $property)]);
            }
        }

        return $value;
    }

    /**
     * Human-readable field name for error messages, preferring the schema's
     * own `label` over the raw config key.
     *
     * @param  array<string, mixed>  $schema
     */
    private function label(string $key, array $schema): string
    {
        return $schema['label'] ?? $key;
    }

    /**
     * @param  array<string, mixed>  $replace
     */
    private function t(string $key, array $replace = []): string
    {
        return (string) __($key, $replace);
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, list<string>>  $errors
     */
    private function validateValue(mixed $value, array $schema, string $attribute, array &$errors, ?string $blockType): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $type = $schema['type'] ?? 'string';

        match ($type) {
            'string' => $this->validateString($value, $schema, $attribute, $errors),
            'integer' => $this->validateInteger($value, $schema, $attribute, $errors),
            'number' => $this->validateNumber($value, $schema, $attribute, $errors),
            'boolean' => $this->validateBoolean($value, $schema, $attribute, $errors),
            'array' => $value = $this->validateArray($value, $schema, $attribute, $errors, $blockType),
            'object' => $value = $this->validateObjectValue($value, $schema, $attribute, $errors, $blockType),
            default => null,
        };

        if (is_string($value) && $this->shouldSanitizeCss($attribute, $blockType)) {
            return $this->cssSanitizer->sanitize($value);
        }

        if (is_string($value) && $this->shouldSanitizeHtml($schema, $attribute, $blockType)) {
            if ($blockType === 'custom_html') {
                return $this->htmlSanitizer->sanitizeCustomHtml($value);
            }

            return $this->htmlSanitizer->sanitize($value);
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, list<string>>  $errors
     */
    private function validateString(mixed $value, array $schema, string $attribute, array &$errors): void
    {
        $field = $schema['label'] ?? $attribute;

        if (! is_string($value)) {
            $errors[$attribute][] = $this->t('page_builder.validation.must_be_string', ['field' => $field]);

            return;
        }

        if (isset($schema['maxLength']) && mb_strlen($value) > (int) $schema['maxLength']) {
            $errors[$attribute][] = $this->t('page_builder.validation.max_length', ['field' => $field, 'max' => $schema['maxLength']]);
        }

        if (isset($schema['enum']) && is_array($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            $errors[$attribute][] = $this->t('page_builder.validation.invalid_selection', ['field' => $field]);
        }

        $format = $schema['format'] ?? null;
        if ($format === 'url' && ! $this->isAllowedUrl($value)) {
            $errors[$attribute][] = $this->t('page_builder.validation.invalid_url', ['field' => $field]);
        }

        if ($format === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $errors[$attribute][] = $this->t('page_builder.validation.invalid_email', ['field' => $field]);
        }

        if ($format === 'color' && preg_match('/^#(?:[0-9a-fA-F]{3}){1,2}$/', $value) !== 1) {
            $errors[$attribute][] = $this->t('page_builder.validation.invalid_color', ['field' => $field]);
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, list<string>>  $errors
     */
    private function validateInteger(mixed $value, array $schema, string $attribute, array &$errors): void
    {
        if (! is_int($value)) {
            $errors[$attribute][] = $this->t('page_builder.validation.must_be_integer', ['field' => $schema['label'] ?? $attribute]);

            return;
        }

        $this->validateMinMax($value, $schema, $attribute, $errors);
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, list<string>>  $errors
     */
    private function validateNumber(mixed $value, array $schema, string $attribute, array &$errors): void
    {
        if (! is_int($value) && ! is_float($value)) {
            $errors[$attribute][] = $this->t('page_builder.validation.must_be_number', ['field' => $schema['label'] ?? $attribute]);

            return;
        }

        $this->validateMinMax($value, $schema, $attribute, $errors);
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, list<string>>  $errors
     */
    private function validateBoolean(mixed $value, array $schema, string $attribute, array &$errors): void
    {
        if (! is_bool($value)) {
            $errors[$attribute][] = $this->t('page_builder.validation.must_be_boolean', ['field' => $schema['label'] ?? $attribute]);
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, list<string>>  $errors
     */
    private function validateArray(mixed $value, array $schema, string $attribute, array &$errors, ?string $blockType): mixed
    {
        if (! is_array($value)) {
            $errors[$attribute][] = $this->t('page_builder.validation.must_be_array', ['field' => $schema['label'] ?? $attribute]);

            return $value;
        }

        $itemSchema = $schema['items'] ?? null;
        if (! is_array($itemSchema)) {
            return $value;
        }

        foreach ($value as $index => $item) {
            $itemAttribute = $attribute.'.'.$index;

            if (($itemSchema['type'] ?? null) === 'object') {
                if (! is_array($item)) {
                    $errors[$itemAttribute][] = $this->t('page_builder.validation.must_be_object', [
                        'field' => $this->t('page_builder.validation.item_of', ['label' => $schema['label'] ?? $attribute, 'position' => $index + 1]),
                    ]);

                    continue;
                }

                $value[$index] = $this->validateObject($item, $itemSchema, $itemAttribute, $errors, $blockType);

                continue;
            }

            $value[$index] = $this->validateValue($item, $itemSchema, $itemAttribute, $errors, $blockType);
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, list<string>>  $errors
     */
    private function validateObjectValue(mixed $value, array $schema, string $attribute, array &$errors, ?string $blockType): mixed
    {
        if (! is_array($value)) {
            $errors[$attribute][] = $this->t('page_builder.validation.must_be_object', ['field' => $schema['label'] ?? $attribute]);

            return $value;
        }

        return $this->validateObject($value, $schema, $attribute, $errors, $blockType);
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, list<string>>  $errors
     */
    private function validateMinMax(int|float $value, array $schema, string $attribute, array &$errors): void
    {
        $field = $schema['label'] ?? $attribute;

        if (isset($schema['min']) && $value < (int) $schema['min']) {
            $errors[$attribute][] = $this->t('page_builder.validation.min_value', ['field' => $field, 'min' => $schema['min']]);
        }

        if (isset($schema['max']) && $value > (int) $schema['max']) {
            $errors[$attribute][] = $this->t('page_builder.validation.max_value', ['field' => $field, 'max' => $schema['max']]);
        }
    }

    /**
     * Accept public URLs and the internal link forms used by the editor.
     */
    private function isAllowedUrl(string $value): bool
    {
        if (preg_match('/^(https?:\/\/|mailto:|tel:|\/|#)/i', $value) !== 1) {
            return false;
        }

        return preg_match('/^\s*(javascript|vbscript|data):/i', $value) !== 1;
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function shouldSanitizeHtml(array $schema, string $attribute, ?string $blockType): bool
    {
        $format = $schema['format'] ?? null;

        if (in_array($format, ['richtext', 'html'], true)) {
            return true;
        }

        return $blockType === 'custom_html' && str_ends_with($attribute, '.html');
    }

    private function shouldSanitizeCss(string $attribute, ?string $blockType): bool
    {
        return $blockType === 'custom_html' && str_ends_with($attribute, '.css');
    }
}
