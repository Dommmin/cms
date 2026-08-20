import { useTranslation } from '@/hooks/use-translation';

/**
 * Translates a page-builder block's schema-driven strings (name, description,
 * field label/description/placeholder, enum option labels).
 *
 * Block schemas live in `config/blocks.php` (PHP, single language) — the
 * literal string in the schema is always the English fallback. Translations
 * are looked up under `blocks.{blockType}.*` in `lang/{locale}/blocks.php`,
 * loaded into `adminTranslations` the same way as the `admin` group.
 */
export function useBlockFieldTranslation(blockType?: string) {
    const __ = useTranslation();

    const field = (
        i18nKey: string,
        part: 'label' | 'description' | 'placeholder',
        fallback?: string,
    ): string | undefined => {
        if (!blockType) return fallback;

        return __(
            `blocks.${blockType}.fields.${i18nKey}.${part}`,
            fallback ?? '',
        );
    };

    const option = (
        i18nKey: string,
        value: string,
        fallback: string,
    ): string => {
        if (!blockType) return fallback;

        return __(
            `blocks.${blockType}.fields.${i18nKey}.options.${value}`,
            fallback,
        );
    };

    const blockName = (type: string, fallback: string): string =>
        __(`blocks.${type}.name`, fallback);

    const blockDescription = (
        type: string,
        fallback?: string,
    ): string | undefined =>
        fallback ? __(`blocks.${type}.description`, fallback) : undefined;

    return { field, option, blockName, blockDescription };
}
