import { act, type AnchorHTMLAttributes, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { ItemCover as Cover, ItemHeader } from '../HeroSection';
import { readItemCover } from '../itemCover';
import { readItemHeader } from '../itemHeader';
import ItemContributors from '../ItemContributors';
import EditorialRecommendationInfo from '../EditorialRecommendationInfo';
import RecommendationKindFields from '../../wizard/RecommendationKindFields';
import { getEditorialRecommendation } from '../../../utils/recommendations';
import type { FreeLibrarySettings, RecommendationPresentation } from '../../../types';

const ItemCover = ({ item }: { item: unknown }) => (
    <Cover cover={readItemCover(item, readItemHeader(item))}>
        <button type="button">Continue to provider</button>
    </Cover>
);

jest.mock('react-router-dom', () => ({
    Link: ({
        to,
        children,
        ...props
    }: { to: string; children?: ReactNode } & AnchorHTMLAttributes<HTMLAnchorElement>) => (
        <a href={to} {...props}>
            {children}
        </a>
    ),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../ItemSidebarActions', () => ({
    __esModule: true,
    default: () => <button type="button">Continue to provider</button>,
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let root: Root;
let mount: HTMLDivElement;
const editorial: RecommendationPresentation = {
    kind: 'editorial',
    label: 'Library selection',
    provider_name: 'Example Institute',
    curator_name: 'Example Library',
    editorial_note: 'A useful introduction.',
};
const item = {
    id: 1,
    title: 'Example course',
    is_recommendation: true,
    submission_reason: 'My personal opinion.',
    submitter: {
        name: 'Operator Person',
        avatar_url: 'https://example.test/operator.png',
        profile_url: 'https://example.test/operator',
    },
    terms: { type: [{ name: 'Course', slug: 'course' }] },
    authors_full: [
        {
            id: 2,
            name: 'Actual Lecturer',
            display_name: 'Actual Lecturer',
            permalink: 'https://example.test/lecturer',
            role: 'author',
        },
    ],
};
beforeEach(() => {
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
    window.freeLibrarySettings = {
        can_curate_recommendations: true,
        recommendation_settings: { enabled: true, label: '', curator_name: '', show_note: true },
    } as FreeLibrarySettings;
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});

describe('editorial recommendation presentation', () => {
    it('uses the same checked credit, profile and biography in the header and contributor section', () => {
        const header = readItemHeader({
            ...item,
            authors_full: [
                {
                    id: '2',
                    name: 'Canonical name',
                    display_name: 'Printed editor',
                    role: 'editor',
                    permalink: '/books/author/printed-editor',
                    bio: '<p>Current biography.</p>',
                    photo_url: false,
                },
            ],
        });
        act(() =>
            root.render(
                <>
                    <ItemHeader header={header} />
                    <ItemContributors authors={header.credits} />
                </>,
            ),
        );
        expect(mount.querySelector('h4 a')?.getAttribute('href')).toBe(
            '/books/author/printed-editor',
        );
        expect(mount.querySelector('h4')?.textContent).toBe('Printed editor');
        expect(mount.textContent).toContain('(Ed.)');
        expect(mount.textContent).toContain('Current biography.');
        expect(mount.textContent).not.toContain('Canonical name');
    });
    it('marks the title with its own language only when it differs from the page', () => {
        act(() => root.render(<ItemHeader header={readItemHeader(item)} textLanguage="en" />));
        expect(mount.querySelector('h1')?.getAttribute('lang')).toBe('en');
        act(() => root.render(<ItemHeader header={readItemHeader(item)} />));
        expect(mount.querySelector('h1')?.hasAttribute('lang')).toBe(false);
    });
    it('preserves the personal recommendation and profile for community items', () => {
        act(() => root.render(<ItemHeader header={readItemHeader(item)} />));
        expect(mount.textContent).toContain('Recommended by');
        expect(mount.textContent).toContain('Operator Person');
        expect(mount.textContent).toContain('My personal opinion.');
        expect(mount.querySelector('img')?.getAttribute('src')).toContain('operator.png');
    });
    it('shows provider and curator without personal reason or operator profile, retaining creator credits', () => {
        act(() =>
            root.render(
                <ItemHeader
                    header={readItemHeader({
                        ...item,
                        recommendation_kind: 'editorial',
                        recommendation: editorial,
                    })}
                />,
            ),
        );
        expect(mount.textContent).toContain('Offered by Example Institute');
        expect(mount.textContent).toContain('Selected by Example Library');
        expect(mount.textContent).toContain('Actual Lecturer');
        expect(mount.textContent).toContain('A useful introduction.');
        expect(mount.textContent).not.toContain('Recommended by');
        expect(mount.textContent).not.toContain('My personal opinion.');
        expect(mount.textContent).not.toContain('Operator Person');
        expect(mount.querySelector('img[src*="operator"]')).toBeNull();
    });
    it('does not render a tall empty book placeholder for an external editorial course', () => {
        act(() =>
            root.render(
                <ItemCover
                    item={{ ...item, recommendation_kind: 'editorial', recommendation: editorial }}
                />,
            ),
        );
        expect(mount.querySelector('[class*="aspect-"]')).toBeNull();
        expect(mount.textContent).toContain('Continue to provider');
    });
    it('uses landscape artwork when an editorial course has a cover', () => {
        act(() =>
            root.render(
                <ItemCover
                    item={{
                        ...item,
                        recommendation_kind: 'editorial',
                        recommendation: editorial,
                        cover_url: 'https://example.test/cover.png',
                    }}
                />,
            ),
        );
        expect(mount.querySelector('.aspect-video')).not.toBeNull();
        expect(mount.querySelector('img')?.getAttribute('src')).toBe(
            'https://example.test/cover.png',
        );
    });
    it('omits empty curator and editorial-note containers', () => {
        act(() =>
            root.render(
                <EditorialRecommendationInfo
                    recommendation={{ kind: 'editorial', provider_name: 'Example' }}
                />,
            ),
        );
        expect(mount.textContent).not.toContain('Selected by');
        expect(mount.textContent).not.toContain('Why we selected this');
    });
    it('renders public copy as text, not executable HTML', () => {
        act(() =>
            root.render(
                <EditorialRecommendationInfo
                    recommendation={{
                        ...editorial,
                        editorial_note: '<img src=x onerror=window.editorialInjected=true>',
                    }}
                />,
            ),
        );
        expect(mount.querySelector('img')).toBeNull();
        expect(mount.textContent).toContain('<img src=x');
    });
    it('does not infer editorial status from an operator or recommendation flag alone', () => {
        expect(getEditorialRecommendation(item)).toBeNull();
        expect(
            getEditorialRecommendation({ ...item, recommendation_kind: 'editorial' }),
        ).toBeNull();
    });
});

describe('editorial recommendation authoring', () => {
    it('hides the editorial controls from ordinary community submitters', () => {
        window.freeLibrarySettings.can_curate_recommendations = false;
        act(() =>
            root.render(
                <RecommendationKindFields
                    values={{ recommendation_kind: 'community' }}
                    onChange={() => {}}
                />,
            ),
        );
        expect(mount.querySelector('fieldset')).toBeNull();
    });
    it('allows enabled curators to choose the variant independently of resource type', () => {
        act(() =>
            root.render(
                <RecommendationKindFields
                    values={{ recommendation_kind: 'community' }}
                    onChange={() => {}}
                />,
            ),
        );
        expect(mount.querySelector('option[value="editorial"]')).not.toBeNull();
        expect(mount.querySelector('select')?.disabled).toBe(false);
    });
    it('does not offer new editorial selections when disabled', () => {
        window.freeLibrarySettings.recommendation_settings!.enabled = false;
        act(() =>
            root.render(
                <RecommendationKindFields
                    values={{ recommendation_kind: 'community' }}
                    onChange={() => {}}
                />,
            ),
        );
        expect(mount.querySelector('option[value="editorial"]')).toBeNull();
    });
    it('retains the stored editorial variant and provider fields when authoring is switched off', () => {
        window.freeLibrarySettings.recommendation_settings!.enabled = false;
        act(() =>
            root.render(
                <RecommendationKindFields
                    values={{
                        recommendation_kind: 'editorial',
                        recommendation_provider_name: 'Example Institute',
                    }}
                    onChange={() => {}}
                />,
            ),
        );
        expect(mount.querySelector('select')?.value).toBe('editorial');
        expect(mount.querySelector('input')?.value).toBe('Example Institute');
    });
});
