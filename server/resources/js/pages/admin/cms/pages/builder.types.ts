import type {
    AvailableSection,
    BlockTypeConfig,
    Section,
} from '@/features/page-builder';

export type ApprovalStatus = 'draft' | 'in_review' | 'approved';

export type BuilderPageProps = {
    page: {
        id: number;
        title: string | Record<string, string>;
        slug: string;
        version?: number;
        is_published?: boolean;
        has_unpublished_changes?: boolean;
        scheduled_publish_at?: string | null;
        scheduled_unpublish_at?: string | null;
        approval_status?: ApprovalStatus;
        review_note?: string | null;
    };
    sections: Section[];
    available_sections: Record<string, AvailableSection>;
    available_block_relations: Record<string, BlockTypeConfig>;
    capabilities: {
        can_manage_custom_html: boolean;
    };
};

export type PendingNavigation = {
    url: string;
};
