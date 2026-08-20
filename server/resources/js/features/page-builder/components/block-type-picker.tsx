/**
 * Block Type Picker
 * Modal dialog showing all available block types with SVG thumbnails, grouped by category.
 */

import { SearchIcon } from 'lucide-react';
import { useCallback, useMemo, useRef, useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import type { BlockTypeConfig } from '../types';
import { BlockThumbnail } from './block-thumbnail';
import type { BlockTypePickerProps } from './block-type-picker.types';

const CATEGORY_ORDER = [
    'layout',
    'content',
    'ecommerce',
    'marketing',
    'social-proof',
    'media',
    'conversion',
    'advanced',
];
const CATEGORY_LABEL_FALLBACKS: Record<string, string> = {
    layout: 'Layout',
    content: 'Content',
    ecommerce: 'Ecommerce',
    marketing: 'Marketing',
    'social-proof': 'Social Proof',
    media: 'Media',
    conversion: 'Conversion',
    advanced: 'Advanced',
};

// ---------- Picker ----------

export function BlockTypePicker({
    open,
    availableBlockTypes,
    onSelect,
    onClose,
}: BlockTypePickerProps) {
    const __ = useTranslation();
    const [query, setQuery] = useState('');
    const inputRef = useRef<HTMLInputElement>(null);

    const nameFor = useCallback(
        (type: string, cfg: BlockTypeConfig) =>
            __(`blocks.${type}.name`, cfg.name),
        [__],
    );
    const descriptionFor = useCallback(
        (type: string, cfg: BlockTypeConfig) =>
            cfg.description
                ? __(`blocks.${type}.description`, cfg.description)
                : undefined,
        [__],
    );

    const grouped = useMemo(() => {
        const q = query.toLowerCase();
        const entries = Object.entries(availableBlockTypes).filter(
            ([type, cfg]) =>
                q === '' ||
                nameFor(type, cfg).toLowerCase().includes(q) ||
                type.includes(q) ||
                (descriptionFor(type, cfg) ?? '').toLowerCase().includes(q),
        );

        const byCategory: Record<string, Array<[string, BlockTypeConfig]>> = {};
        for (const entry of entries) {
            const cat = entry[1].category ?? 'other';
            if (!byCategory[cat]) byCategory[cat] = [];
            byCategory[cat].push(entry);
        }

        return CATEGORY_ORDER.filter((c) => byCategory[c]).map((c) => ({
            category: c,
            label: __(
                `builder.block_category.${c}`,
                CATEGORY_LABEL_FALLBACKS[c] ?? c,
            ),
            items: byCategory[c],
        }));
    }, [availableBlockTypes, query, __, nameFor, descriptionFor]);

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="flex max-h-[80vh] max-w-2xl flex-col gap-0 p-0">
                <DialogHeader className="border-b px-6 pt-6 pb-4">
                    <DialogTitle>
                        {__('builder.add_block', 'Add Block')}
                    </DialogTitle>
                    <DialogDescription>
                        {__(
                            'builder.add_block_hint',
                            'Choose a block type to add to this section.',
                        )}
                    </DialogDescription>
                    <div className="relative mt-3">
                        <SearchIcon className="absolute top-2.5 left-3 h-4 w-4 text-muted-foreground" />
                        <Input
                            ref={inputRef}
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder={__(
                                'builder.search_blocks',
                                'Search blocks...',
                            )}
                            className="pl-9"
                            autoFocus
                        />
                    </div>
                </DialogHeader>

                <div className="flex-1 overflow-y-auto p-6">
                    {grouped.length === 0 && (
                        <p className="py-8 text-center text-sm text-muted-foreground">
                            {__(
                                'builder.no_blocks_match',
                                'No blocks match your search.',
                            )}
                        </p>
                    )}
                    {grouped.map(({ category, label, items }) => (
                        <div key={category} className="mb-6 last:mb-0">
                            <h4 className="mb-3 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                {label}
                            </h4>
                            <div className="grid grid-cols-3 gap-3 sm:grid-cols-4">
                                {items.map(([type, cfg]) => {
                                    return (
                                        <button
                                            key={type}
                                            type="button"
                                            onClick={() => {
                                                onSelect(type);
                                                onClose();
                                            }}
                                            className="group flex flex-col rounded-lg border border-border bg-card p-2 text-left transition-colors hover:border-primary hover:bg-accent"
                                        >
                                            <div className="mb-2 flex h-12 w-full items-center justify-center overflow-hidden rounded-md bg-muted">
                                                <BlockThumbnail
                                                    blockType={type}
                                                />
                                            </div>
                                            <span className="text-xs leading-tight font-medium">
                                                {nameFor(type, cfg)}
                                            </span>
                                            {descriptionFor(type, cfg) && (
                                                <span className="mt-0.5 line-clamp-2 text-[10px] leading-tight text-muted-foreground">
                                                    {descriptionFor(type, cfg)}
                                                </span>
                                            )}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    ))}
                </div>
            </DialogContent>
        </Dialog>
    );
}
