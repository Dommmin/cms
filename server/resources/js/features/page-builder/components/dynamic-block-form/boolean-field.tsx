import { Switch } from '@/components/ui/switch';
import { useBlockFieldTranslation } from '../../hooks/use-block-field-i18n';
import type { SchemaProperty } from '../../types';
import type { FieldProps } from '../dynamic-block-form.types';

export function BooleanField({
    fieldKey,
    i18nKey,
    schema,
    value,
    onChange,
    blockType,
}: FieldProps) {
    const t = useBlockFieldTranslation(blockType);
    const s = schema as Extract<SchemaProperty, { type: 'boolean' }>;
    const bool =
        (value as boolean | undefined) ??
        (s.default as boolean | undefined) ??
        false;
    const label = t.field(i18nKey, 'label', s.label ?? fieldKey) ?? fieldKey;
    const description = t.field(i18nKey, 'description', s.description);

    return (
        <div className="flex items-center justify-between rounded-lg border p-3">
            <div>
                <p className="text-sm font-medium">{label}</p>
                {description && (
                    <p className="text-xs text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            <Switch checked={bool} onCheckedChange={onChange} />
        </div>
    );
}
