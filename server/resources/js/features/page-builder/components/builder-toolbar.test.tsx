import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { BuilderToolbar } from './builder-toolbar';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        ...props
    }: React.AnchorHTMLAttributes<HTMLAnchorElement> & { href: string }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    usePage: () => ({
        props: {
            adminTranslations: {},
        },
    }),
}));

vi.mock('@/actions/App/Http/Controllers/Admin/Cms/PageController', () => ({
    index: { url: () => '/admin/cms/pages' },
}));

const baseProps: React.ComponentProps<typeof BuilderToolbar> = {
    pageId: 1,
    pageTitle: 'Landing page',
    isPublished: false,
    hasUnpublishedChanges: false,
    isSaving: false,
    isManualSaving: false,
    isAutoSaving: false,
    canUndo: false,
    canRedo: false,
    hasUnsavedChanges: false,
    lastSavedAt: null,
    scheduledPublishAt: null,
    scheduledUnpublishAt: null,
    approvalStatus: 'draft',
    sections: [],
    onAddSection: vi.fn(),
    onOpenTemplates: vi.fn(),
    onSave: vi.fn(),
    onPreview: vi.fn(),
    onUndo: vi.fn(),
    onRedo: vi.fn(),
    onScheduleSave: vi.fn(),
    onSaveTemplate: vi.fn(),
    onSubmitForReview: vi.fn(),
    onApprove: vi.fn(),
    onReject: vi.fn(),
    onPublish: vi.fn(),
    isPublishing: false,
    viewMode: 'cards',
    editorMode: 'advanced',
};

describe('BuilderToolbar editor mode control', () => {
    it('switches between simple and advanced modes', async () => {
        const user = userEvent.setup();
        const onEditorModeChange = vi.fn();

        render(
            <BuilderToolbar
                {...baseProps}
                onEditorModeChange={onEditorModeChange}
            />,
        );

        await user.click(screen.getByRole('button', { name: /simple/i }));
        await user.click(screen.getByRole('button', { name: /advanced/i }));

        expect(onEditorModeChange).toHaveBeenNthCalledWith(1, 'simple');
        expect(onEditorModeChange).toHaveBeenNthCalledWith(2, 'advanced');
    });
});

describe('BuilderToolbar publish state', () => {
    it('shows a Publish button and no Live badge for an unpublished page', () => {
        render(<BuilderToolbar {...baseProps} isPublished={false} />);

        expect(
            screen.getByRole('button', { name: /publish changes/i }),
        ).toBeInTheDocument();
        expect(screen.queryByText(/^live$/i)).not.toBeInTheDocument();
        expect(
            screen.queryByText(/unpublished changes/i),
        ).not.toBeInTheDocument();
    });

    it('shows a Live badge and no Publish button for a published page with no draft changes', () => {
        render(
            <BuilderToolbar
                {...baseProps}
                isPublished={true}
                hasUnpublishedChanges={false}
            />,
        );

        expect(screen.getByText(/^live$/i)).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /publish changes/i }),
        ).not.toBeInTheDocument();
    });

    it('shows an Unpublished changes badge and a Publish button for a published page with draft changes', () => {
        render(
            <BuilderToolbar
                {...baseProps}
                isPublished={true}
                hasUnpublishedChanges={true}
            />,
        );

        expect(screen.getByText(/unpublished changes/i)).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: /publish changes/i }),
        ).toBeInTheDocument();
    });
});
