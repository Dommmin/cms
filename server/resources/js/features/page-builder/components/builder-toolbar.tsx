/**
 * Builder Toolbar Component
 * Action buttons for page builder
 * Follows Interface Segregation Principle - minimal props
 */

import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    BookmarkPlus,
    Eye,
    LayoutDashboard,
    LayoutTemplate,
    List,
    Plus,
    Radio,
    Save,
    SlidersHorizontal,
    Sparkles,
    UploadCloud,
} from 'lucide-react';
import { useState } from 'react';
import * as PageController from '@/actions/App/Http/Controllers/Admin/Cms/PageController';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { ApprovalGroup } from './builder-toolbar/approval-group';
import { HistoryGroup } from './builder-toolbar/history-group';
import { ImportExportGroup } from './builder-toolbar/import-export-group';
import { SaveAsTemplateDialog } from './builder-toolbar/save-as-template-dialog';
import { SaveStatus } from './builder-toolbar/save-status';
import { SchedulePopover } from './builder-toolbar/schedule-popover';
import type { BuilderToolbarProps } from './builder-toolbar.types';

export function BuilderToolbar({
    pageId,
    pageTitle,
    isPublished,
    hasUnpublishedChanges,
    isSaving,
    isManualSaving,
    isAutoSaving,
    canUndo,
    canRedo,
    hasUnsavedChanges,
    lastSavedAt,
    scheduledPublishAt,
    scheduledUnpublishAt,
    approvalStatus,
    onAddSection,
    onOpenTemplates,
    onSave,
    onPreview,
    onUndo,
    onRedo,
    onScheduleSave,
    onSaveTemplate,
    onSubmitForReview,
    onApprove,
    onReject,
    onPublish,
    isPublishing,
    viewMode = 'cards',
    onViewModeChange,
    editorMode = 'advanced',
    onEditorModeChange,
}: BuilderToolbarProps) {
    const __ = useTranslation();
    const [saveTemplateOpen, setSaveTemplateOpen] = useState(false);

    return (
        <div className="sticky top-0 z-10 border-b bg-background/95 backdrop-blur supports-[backdrop-filter]:bg-background/60">
            <div className="flex flex-col gap-3 px-4 py-3 sm:px-6 lg:flex-row lg:items-center lg:justify-between">
                <div className="flex min-w-0 items-start gap-3 sm:items-center sm:gap-4">
                    <Button variant="ghost" size="sm" asChild>
                        <Link href={PageController.index.url()}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            {__('builder.back', 'Back')}
                        </Link>
                    </Button>
                    <div>
                        <h1 className="truncate text-base font-semibold sm:text-lg">
                            {pageTitle}
                        </h1>
                        <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                            {__('builder.page_builder', 'Page Builder')}
                            {isPublished && !hasUnpublishedChanges && (
                                <span
                                    className="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300"
                                    title={__(
                                        'builder.live_page_hint',
                                        'This page is live. Autosaved changes stay a draft until you publish them.',
                                    )}
                                >
                                    <Radio className="h-3 w-3" />
                                    {__('builder.live_page_badge', 'Live')}
                                </span>
                            )}
                            {isPublished && hasUnpublishedChanges && (
                                <span
                                    className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900/40 dark:text-amber-300"
                                    title={__(
                                        'builder.unpublished_changes_hint',
                                        'This page has draft changes that are not live yet. Publish to make them visible to visitors.',
                                    )}
                                >
                                    <Radio className="h-3 w-3" />
                                    {__(
                                        'builder.unpublished_changes_badge',
                                        'Unpublished changes',
                                    )}
                                </span>
                            )}
                        </p>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-2 lg:justify-end">
                    <HistoryGroup
                        canUndo={canUndo}
                        canRedo={canRedo}
                        onUndo={onUndo}
                        onRedo={onRedo}
                    />

                    <div className="px-2">
                        <SaveStatus
                            isSaving={isSaving || isAutoSaving}
                            hasUnsavedChanges={hasUnsavedChanges}
                            lastSavedAt={lastSavedAt}
                        />
                    </div>

                    <div className="hidden h-4 w-px bg-border lg:block" />

                    <Button
                        onClick={onOpenTemplates}
                        variant="outline"
                        size="sm"
                    >
                        <LayoutTemplate className="mr-2 h-4 w-4" />
                        {__('builder.templates', 'Templates')}
                    </Button>

                    <Button onClick={onAddSection} variant="outline" size="sm">
                        <Plus className="mr-2 h-4 w-4" />
                        {__('builder.add_section', 'Add Section')}
                    </Button>

                    <div className="flex rounded-md border">
                        <Button
                            onClick={() => onViewModeChange?.('cards')}
                            variant={viewMode === 'cards' ? 'default' : 'ghost'}
                            size="sm"
                            className="rounded-r-none"
                            title={__('builder.cards_view', 'Card view')}
                        >
                            <List className="mr-1 h-4 w-4" />
                            {__('builder.cards', 'Cards')}
                        </Button>
                        <Button
                            onClick={() => onViewModeChange?.('canvas')}
                            variant={
                                viewMode === 'canvas' ? 'default' : 'ghost'
                            }
                            size="sm"
                            className="rounded-l-none"
                            title={__('builder.canvas_view', 'Canvas view')}
                        >
                            <LayoutDashboard className="mr-1 h-4 w-4" />
                            {__('builder.canvas', 'Canvas')}
                        </Button>
                    </div>

                    <div className="flex rounded-md border">
                        <Button
                            onClick={() => onEditorModeChange?.('simple')}
                            variant={
                                editorMode === 'simple' ? 'default' : 'ghost'
                            }
                            size="sm"
                            className="rounded-r-none"
                            title={__(
                                'builder.simple_mode',
                                'Simple editor mode',
                            )}
                        >
                            <Sparkles className="mr-1 h-4 w-4" />
                            {__('builder.simple', 'Simple')}
                        </Button>
                        <Button
                            onClick={() => onEditorModeChange?.('advanced')}
                            variant={
                                editorMode === 'advanced' ? 'default' : 'ghost'
                            }
                            size="sm"
                            className="rounded-l-none"
                            title={__(
                                'builder.advanced_mode',
                                'Advanced editor mode',
                            )}
                        >
                            <SlidersHorizontal className="mr-1 h-4 w-4" />
                            {__('builder.advanced', 'Advanced')}
                        </Button>
                    </div>

                    <Button onClick={onPreview} variant="outline" size="sm">
                        <Eye className="mr-2 h-4 w-4" />
                        {__('builder.preview', 'Preview')}
                    </Button>

                    <SchedulePopover
                        scheduledPublishAt={scheduledPublishAt}
                        scheduledUnpublishAt={scheduledUnpublishAt}
                        onSave={onScheduleSave}
                    />

                    <Button
                        onClick={() => setSaveTemplateOpen(true)}
                        variant="outline"
                        size="sm"
                        title={__(
                            'builder.save_as_template_hint',
                            'Save current layout as a reusable template',
                        )}
                    >
                        <BookmarkPlus className="mr-2 h-4 w-4" />
                        {__('builder.save_as_template', 'Save as Template')}
                    </Button>

                    <ImportExportGroup pageId={pageId} />

                    <ApprovalGroup
                        approvalStatus={approvalStatus}
                        onSubmitForReview={onSubmitForReview}
                        onApprove={onApprove}
                        onReject={onReject}
                    />

                    <Button
                        onClick={onSave}
                        disabled={isManualSaving}
                        size="sm"
                    >
                        <Save className="mr-2 h-4 w-4" />
                        {isManualSaving
                            ? __('builder.saving', 'Saving...')
                            : __('builder.save', 'Save')}
                    </Button>

                    {(!isPublished || hasUnpublishedChanges) && (
                        <Button
                            onClick={onPublish}
                            disabled={isPublishing}
                            variant="default"
                            size="sm"
                            className="bg-emerald-600 hover:bg-emerald-700"
                            title={__(
                                'builder.publish_hint',
                                'Push the current draft live.',
                            )}
                        >
                            <UploadCloud className="mr-2 h-4 w-4" />
                            {isPublishing
                                ? __('builder.publishing', 'Publishing...')
                                : __('builder.publish', 'Publish changes')}
                        </Button>
                    )}
                </div>
            </div>

            <SaveAsTemplateDialog
                open={saveTemplateOpen}
                onClose={() => setSaveTemplateOpen(false)}
                onSave={onSaveTemplate}
            />
        </div>
    );
}
