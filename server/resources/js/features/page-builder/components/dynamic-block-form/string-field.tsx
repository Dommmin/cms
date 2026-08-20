import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RichTextEditor } from '@/components/ui/rich-text-editor';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import { useBlockFieldTranslation } from '../../hooks/use-block-field-i18n';
import type { StringSchemaProperty } from '../../types';
import type { FieldProps } from '../dynamic-block-form.types';

export function StringField({
    fieldKey,
    i18nKey,
    schema,
    value,
    onChange,
    blockType,
}: FieldProps) {
    const __ = useTranslation();
    const t = useBlockFieldTranslation(blockType);
    const s = schema as StringSchemaProperty;
    const str = (value as string | undefined) ?? '';
    const label = t.field(i18nKey, 'label', s.label ?? fieldKey) ?? fieldKey;
    const description = t.field(i18nKey, 'description', s.description);
    const placeholder = t.field(i18nKey, 'placeholder', s.placeholder);
    const selectPlaceholder = (fieldLabel: string) =>
        __(
            'builder.select_field_placeholder',
            { field: fieldLabel.toLowerCase() },
            `Select ${fieldLabel.toLowerCase()}…`,
        );

    if (s.enum && s.enum.length > 0) {
        return (
            <div className="space-y-1.5">
                <Label htmlFor={fieldKey}>{label}</Label>
                {description && (
                    <p className="text-xs text-muted-foreground">
                        {description}
                    </p>
                )}
                <Select value={str} onValueChange={onChange}>
                    <SelectTrigger id={fieldKey}>
                        <SelectValue placeholder={selectPlaceholder(label)} />
                    </SelectTrigger>
                    <SelectContent>
                        {s.enum.map((opt, index) => (
                            <SelectItem key={opt} value={opt}>
                                {t.option(
                                    i18nKey,
                                    opt,
                                    s.enumLabels?.[index] ?? opt,
                                )}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
        );
    }

    if (s.format === 'richtext') {
        const editorMode =
            s.editor_mode === 'full' || blockType === 'rich_text'
                ? 'full'
                : s.editor_mode === 'standard'
                  ? 'standard'
                  : 'simple';
        return (
            <div className="space-y-1.5">
                <Label>{label}</Label>
                {description && (
                    <p className="text-xs text-muted-foreground">
                        {description}
                    </p>
                )}
                <RichTextEditor
                    value={str}
                    onChange={onChange}
                    mode={editorMode}
                />
            </div>
        );
    }

    if (s.format === 'textarea') {
        return (
            <div className="space-y-1.5">
                <Label htmlFor={fieldKey}>{label}</Label>
                {description && (
                    <p className="text-xs text-muted-foreground">
                        {description}
                    </p>
                )}
                <Textarea
                    id={fieldKey}
                    value={str}
                    placeholder={placeholder}
                    onChange={(e) => onChange(e.target.value)}
                    rows={3}
                />
            </div>
        );
    }

    if (s.format === 'color') {
        return (
            <div className="space-y-1.5">
                <Label htmlFor={fieldKey}>{label}</Label>
                {description && (
                    <p className="text-xs text-muted-foreground">
                        {description}
                    </p>
                )}
                <div className="flex items-center gap-2">
                    <input
                        id={fieldKey}
                        type="color"
                        value={str || '#000000'}
                        onChange={(e) => onChange(e.target.value)}
                        className="h-9 w-14 cursor-pointer rounded-md border bg-background p-1"
                    />
                    <Input
                        value={str}
                        placeholder="#000000"
                        onChange={(e) => onChange(e.target.value)}
                        className="flex-1 font-mono text-sm"
                        maxLength={7}
                    />
                </div>
            </div>
        );
    }

    if (s.format === 'code') {
        return (
            <div className="space-y-1.5">
                <Label htmlFor={fieldKey}>{label}</Label>
                {description && (
                    <p className="text-xs text-muted-foreground">
                        {description}
                    </p>
                )}
                <Textarea
                    id={fieldKey}
                    value={str}
                    placeholder={placeholder}
                    onChange={(e) => onChange(e.target.value)}
                    rows={6}
                    className="font-mono text-sm"
                />
            </div>
        );
    }

    return (
        <div className="space-y-1.5">
            <Label htmlFor={fieldKey}>{label}</Label>
            {description && (
                <p className="text-xs text-muted-foreground">{description}</p>
            )}
            <Input
                id={fieldKey}
                type={s.format === 'url' ? 'url' : 'text'}
                value={str}
                placeholder={placeholder}
                maxLength={s.maxLength}
                onChange={(e) => onChange(e.target.value)}
            />
            {s.maxLength && (
                <p className="text-right text-xs text-muted-foreground">
                    {str.length}/{s.maxLength}
                </p>
            )}
        </div>
    );
}
