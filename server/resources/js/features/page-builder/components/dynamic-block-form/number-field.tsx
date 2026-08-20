import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useBlockFieldTranslation } from '../../hooks/use-block-field-i18n';
import type { SchemaProperty } from '../../types';
import type { FieldProps } from '../dynamic-block-form.types';

export function NumberField({
    fieldKey,
    i18nKey,
    schema,
    value,
    onChange,
    blockType,
}: FieldProps) {
    const t = useBlockFieldTranslation(blockType);
    const s = schema as Extract<SchemaProperty, { type: 'integer' | 'number' }>;
    const num = (value as number | undefined) ?? s.default ?? 0;
    const label = t.field(i18nKey, 'label', s.label ?? fieldKey) ?? fieldKey;
    const description = t.field(i18nKey, 'description', s.description);

    return (
        <div className="space-y-1.5">
            <Label htmlFor={fieldKey}>{label}</Label>
            {description && (
                <p className="text-xs text-muted-foreground">{description}</p>
            )}
            <Input
                id={fieldKey}
                type="number"
                value={num as number}
                min={s.min}
                max={s.max}
                onChange={(e) => onChange(Number(e.target.value))}
            />
        </div>
    );
}
