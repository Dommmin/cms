import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';

import { PageRenderer } from '@/components/page-builder/page-renderer';
import type { Page } from '@/types/api';

vi.mock('next/headers', () => ({
    cookies: vi.fn(async () => ({
        get: () => undefined,
    })),
}));

function makePage(overrides: Partial<Page> = {}): Page {
    return {
        content: null,
        excerpt: null,
        id: 1,
        layout: 'default',
        meta_robots: 'index, follow',
        module_config: null,
        module_name: null,
        og_image: null,
        page_type: 'blocks',
        path: '/new-page',
        published_at: null,
        seo_canonical: null,
        seo_description: null,
        seo_title: null,
        sitemap_exclude: false,
        slug: 'new-page',
        system_page_key: null,
        title: 'New Page',
        is_published: false,
        sections: [],
        ...overrides,
    };
}

describe('PageRenderer builder-preview bypass', () => {
    it('returns null for an unpublished page outside preview mode', async () => {
        const element = await PageRenderer({
            page: makePage(),
            locale: 'en',
        });

        expect(element).toBeNull();
    });

    it('renders an unpublished page when isBuilderPreview is true', async () => {
        const element = await PageRenderer({
            page: makePage(),
            locale: 'en',
            isBuilderPreview: true,
        });

        expect(element).not.toBeNull();
        const html = renderToStaticMarkup(element as React.ReactElement);
        expect(html).toContain('<main');
    });
});
