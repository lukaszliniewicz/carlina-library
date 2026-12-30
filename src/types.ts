import type { LocaleContext } from './utils/appearanceBoundary';
import type { BioCredit, PhotoCredit } from './components/people-lookup/people';
type FreeLibraryInstallationSetupStatus = 'legacy' | 'unconfigured' | 'configured';
type FreeLibraryCompatibilityProfile = 'legacy' | 'neutral' | 'iarf';

interface FreeLibraryInstallationContext {
    schema_version: number;
    setup_status: FreeLibraryInstallationSetupStatus;
    compatibility_profile: FreeLibraryCompatibilityProfile;
    detected_integrations: {
        buddypress: boolean;
        iarf_network: {
            search_provider_contract: boolean;
            membership_approval: boolean;
            available: boolean;
        };
        lms: {
            publication_contract: boolean;
            access_policy_contract: boolean;
            localization_contract: boolean;
            publication_access_available: boolean;
            media_upload_available: boolean;
            available: boolean;
        };
    };
    plugin_version: string;
}

export interface FreeLibraryPublicPresentation {
    catalogue_name: string;
    catalogue_summary: string;
    /** Language of the served values; `en` when no published translation answered. */
    display_language?: string;
}

export interface RecommendationPresentation {
    kind: 'community' | 'editorial';
    label?: string;
    curator_name?: string;
    provider_name?: string;
    provider_url?: string;
    editorial_note?: string;
}

/** What the Library's own Translations screen reads before its first request. */
interface FreeLibraryTranslationReviewSettings {
    /** Whether this person may review at least one served language. */
    access: boolean;
    /** The provider's REST base under the Library namespace. */
    rest_base: string;
    /** The signed-in person's identifier, or 0. */
    user_id: number;
    /** Today in the site's time zone, YYYY-MM-DD. */
    today: string;
    /** The site's time zone name, for example Europe/Warsaw. */
    time_zone: string;
}

/** The person's own links; an address they may not open is empty. */
export interface FreeLibraryAccountMenu {
    name: string;
    profile_url: string;
    people_url: string;
    wordpress_url: string;
    logout_url: string;
}

/** The person whose work a library presents, as every page shows them. */
interface PresentedPerson {
    id: number;
    name: string;
    slug: string;
    photo: string;
    /** The beginning of the biography, in plain text. */
    lines: string;
    /** Whether they have a page: a work of theirs can be found. */
    page: boolean;
    /** The catalogue names nobody else. */
    alone: boolean;
    photo_credit: PhotoCredit | null;
    bio_credit: BioCredit | null;
}

export interface FreeLibrarySettings {
    rest_url: string;
    rest_nonce: string;
    /** Somebody keeps this library for themselves or a few people; told only to those signed in. */
    own_use?: boolean;
    /** The catalogue in pages, or going on while one scrolls. */
    catalogue_paging?: string;
    /** People can rate items for themselves. */
    personal_ratings?: boolean;
    /** Accounts are looked after in the Library: "My account", and adding people. */
    accounts_here?: boolean;
    /** People keep books of their own here, and share them by name; told only to those signed in. */
    own_works?: boolean;
    /** Who may see a work that this account is about to add; empty for those who add none of their own. */
    own_work_choices?: string[];
    /** Authors can be looked up in Wikidata; told only to those who look after authors. */
    people_lookup?: boolean;
    /** Language packs for spoken notes (ADR-0234); told only to those signed in. */
    speech?: import('./speech/speechOffer').SpeechOffer | null;
    /** A server that writes down spoken notes (ADR-0235); told only to those signed in. */
    speech_service?: import('./speech/speechOffer').SpeechServer | null;
    /** Whose work this library presents. */
    presented_person?: PresentedPerson | null;
    /** Who may comment: at once, after approval, or nobody. */
    comments?: 'open' | 'approval' | 'off';
    pdfjs_wasm_url: string;
    app_base_path?: string;
    /** Whether the site's permalinks, and so item addresses, end in a slash. */
    permalink_trailing_slash?: boolean;
    public_content_languages?: string[];
    content_language?: string | null;
    /** Under a prefix, the item's own language when it has no translation into the prefix language; else ''. */
    item_text_language?: string;
    /** The language the server settled the first catalogue page in; '' when localization is off. */
    catalogue_language?: string;
    /** 'theme' when the active theme's global control owns the language choice. */
    content_language_control?: string;
    can_manage_settings?: boolean;
    /** A new library that nobody has set up yet. */
    setup_offered?: boolean;
    /** The guided setup works on this site. */
    guided_setup?: boolean;
    can_manage_sources?: boolean;
    /** Works came from the folders of a source, and this person may see their names (ADR-0223). */
    source_folders?: boolean;
    /** This person may look at what others keep private (ADR-0226). */
    private_works?: boolean;
    can_manage_files?: boolean;
    /** Members may connect reading apps (ADR-0192). */
    reading_apps?: boolean;
    /** The catalogue starts with its search box, without heading and description. */
    hide_catalogue_intro?: boolean;
    /** Whether the theme leaves it to the application's bar to carry the library's name. */
    name_in_bar?: boolean;
    settings_url?: string;
    setup_css_url?: string;
    management_entry?: boolean;
    /** The page that a link opens for somebody without an account. */
    shared?: boolean;
    /** The page on which somebody invited makes their account. */
    invited?: boolean;
    /** Whether invitations are switched on; absent where they cannot be, and for people who may not invite. */
    invitations?: boolean;
    settings_notice?: Record<string, unknown>;
    locale?: string;
    localeContext?: LocaleContext | null;
    is_logged_in: boolean;
    translation_review?: FreeLibraryTranslationReviewSettings;
    is_editor_or_admin?: boolean;
    user_id: number;
    access_visibility: 'public' | 'members_only';
    library_page_url: string;
    /** The library itself, on a page whose own address is `library_page_url`. */
    catalogue_url?: string;
    login_url: string;
    /** Set when the theme asks the application for the person's own links (ADR-0211). */
    account_menu?: FreeLibraryAccountMenu | null;
    gdrive_only_uploads: string; // '1' or ''
    /** Where the files of new uploads are stored. */
    upload_storage?: 'server' | 'google_drive' | 'bucket' | 'nextcloud';
    gdrive_enabled: boolean; // Server snapshot of local Drive authorization state
    youtube_enabled: boolean;
    video_stream_provider: 'youtube' | 'original_file';
    video_archive_provider: 'google_drive' | 'local';
    prefix?: string;
    direct_upload_threshold_bytes?: number;
    features?: {
        localization?: boolean;
        variant_player?: boolean;
        localization_ready?: boolean;
        /** False when no host can publish activity (no BuddyPress activity component). */
        activity?: boolean;
    };
    /** Host integration styling: 'iarf' loads the host adapter, 'none' stays neutral. */
    host_adapter?: 'iarf' | 'none';
    installation?: FreeLibraryInstallationContext;
    /** The product name this installation shows; the fallback when no catalogue name is saved. */
    product_name?: string;
    presentation?: FreeLibraryPublicPresentation | null;
    /** Stored source copy, for editing paths; `presentation` carries the reader language. */
    presentationSource?: FreeLibraryPublicPresentation | null;
    recommendation_settings?: {
        /** Whether the library has recommendations at all; missing means yes. */
        used?: boolean;
        enabled: boolean;
        label: string;
        curator_name: string;
        show_note: boolean;
    };
    can_curate_recommendations?: boolean;
    [key: string]: unknown;
}

export interface ResponsiveImageData {
    src: string;
    srcset?: string;
    sizes?: string;
    width?: number;
    height?: number;
    alt?: string;
}

export interface LibraryItem {
    id: number;
    title: string;
    description: string;
    slug: string;
    permalink: string;
    library_permalink?: string;
    bare_url?: string;
    equivalents?: Record<string, string>;
    resource_languages?: string[];
    source_language?: string;
    resolved_language?: string;
    fallback_used?: boolean;
    available_languages?: Array<{
        language: string;
        delivery_level?: string;
        text?: boolean;
        subtitles?: boolean;
        audio?: boolean;
    }>;
    thumbnail_url: string | null;
    thumbnail_image?: ResponsiveImageData | null;
    cover_url: string | null;
    is_recommendation: boolean;
    is_highlighted?: boolean;
    highlight_unavailable?: boolean;
    submission_reason?: string;
    recommendation_kind?: 'community' | 'editorial';
    recommendation?: RecommendationPresentation;
    submitter?: {
        id: number;
        name: string;
        avatar_url: string;
        profile_url: string;
    };
    authors_full?: Array<{
        id: number;
        name: string;
        role: string;
        permalink: string;
        [key: string]: unknown;
    }>;
    schedule?: {
        display: string;
        start: string;
        end: string;
        year: string;
    };
    organization?: {
        publisher: string;
        isbn: string;
        issn: string;
    };
    assets?: Array<{
        id: number;
        url: string | null;
        file_type: string;
        source_type: string;
        source_value: string;
        is_encrypted: boolean;
        original_filename: string;
        version_role?: string;
    }>;
    translations?: unknown[];
    subtitles?: unknown[];
    transcripts?: unknown[];
    content_summary?: {
        readable: boolean;
        watchable: boolean;
        downloadable: boolean;
    };
    structure?: LibraryItem[];
    resources?: LibraryItem[];
    auxiliary?: LibraryItem[];
    extra_data?: Record<string, unknown>;

    publisher?: string;
    identifier_1?: string;
    identifier_2?: string;
    container_title?: string;
    part_detail_1?: string;
    part_detail_2?: string;
    extent?: string;
    date_display?: string;
    date_end?: string | null;
    parent_title?: string;
    parent_slug?: string;

    [key: string]: unknown;
}

interface FreeLibraryInitialState {
    route: 'catalogue' | 'item' | 'author' | 'collection' | 'my-library' | string;
    params: {
        slug?: string;
        user_id?: number;
        [key: string]: unknown;
    };
    data?: unknown;
    /** Present when `data` is the item read an anonymous visitor's first view would make. */
    item_read?: { requested_language?: unknown; fresh_until?: unknown };
}

declare global {
    interface Window {
        mountFreeLibrary?: () => void;
        freeLibrarySettings: FreeLibrarySettings;
        freeLibraryInitialState?: FreeLibraryInitialState;
    }
}
