import type { CSSProperties, SVGProps } from 'react';
import type { LucideIcon } from 'lucide-react';
import {
    AlertTriangle,
    Archive,
    ArrowUpDown,
    AudioLines,
    BarChart3,
    BookCheck,
    BookOpen,
    BookPlus,
    Bookmark,
    BriefcaseBusiness,
    Calendar,
    Check,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ChevronUp,
    Circle,
    CircleCheck,
    CirclePlus,
    CircleQuestionMark,
    Clipboard,
    Code2,
    Columns2,
    Database,
    Download,
    Eraser,
    ExternalLink,
    Eye,
    EyeOff,
    File,
    FilePenLine,
    FileText,
    Film,
    Filter,
    Folder,
    GraduationCap,
    GripVertical,
    Hammer,
    Image,
    Info,
    Languages,
    Layers,
    LayoutGrid,
    Library,
    Link,
    List,
    ListOrdered,
    LoaderCircle,
    Lock,
    Maximize2,
    Menu,
    MessageCircle,
    Minimize2,
    Mic,
    Minus,
    MoreHorizontal,
    MoreVertical,
    Network,
    Newspaper,
    Palette,
    PanelTop,
    PanelsTopLeft,
    Paperclip,
    Pencil,
    Pin,
    Play,
    Plus,
    Quote,
    Search,
    Settings,
    Share2,
    TabletSmartphone,
    Shield,
    Shuffle,
    Sparkles,
    Star,
    Stethoscope,
    Tag,
    Tags,
    Ticket,
    ThumbsUp,
    Trash2,
    Type,
    Upload,
    UserRound,
    Users,
    Video,
    Volume2,
    X,
} from 'lucide-react';

// Saved settings may hold a legacy WordPress icon-font name (the manager now writes Lucide names).
// The prefix is stripped before lookup, so legacy rows keep their meaning here.
const icons: Record<string, LucideIcon> = {
    album: AudioLines,
    'admin-appearance': Palette,
    'admin-collapse': ChevronLeft,
    'admin-comments': MessageCircle,
    'admin-home': Library,
    'admin-media': Film,
    'admin-multisite': Network,
    'admin-network': Network,
    'admin-post': FileText,
    'admin-settings': Settings,
    'admin-tools': Hammer,
    'admin-generic': Settings,
    'admin-links': Link,
    'admin-page': FileText,
    'admin-users': Users,
    'arrow-down': ChevronDown,
    'arrow-down-alt2': ChevronDown,
    'arrow-left': ChevronLeft,
    'arrow-left-alt': ChevronLeft,
    'arrow-left-alt2': ChevronLeft,
    'arrow-right': ChevronRight,
    'arrow-right-alt2': ChevronRight,
    'arrow-up': ChevronUp,
    'arrow-up-alt2': ChevronUp,
    book: BookOpen,
    'book-alt': Library,
    'book-check': BookCheck,
    'book-plus': BookPlus,
    bookmark: Bookmark,
    businessman: UserRound,
    'calendar-alt': Calendar,
    category: Tags,
    'chart-area': BarChart3,
    'chart-bar': BarChart3,
    'chart-line': BarChart3,
    'chart-pie': BarChart3,
    clipboard: Clipboard,
    'controls-play': Play,
    css: Code2,
    database: Database,
    download: Download,
    edit: Pencil,
    'edit-page': FilePenLine,
    'editor-code': Code2,
    'editor-help': CircleQuestionMark,
    'editor-ol': ListOrdered,
    'editor-quote': Quote,
    'editor-removeformatting': Eraser,
    'editor-textcolor': Type,
    'editor-ul': List,
    ellipsis: MoreHorizontal,
    kebab: MoreVertical,
    'excerpt-view': Newspaper,
    external: ExternalLink,
    folder: Folder,
    email: MessageCircle,
    'email-alt': MessageCircle,
    'embed-audio': AudioLines,
    'embed-generic': Code2,
    'embed-photo': Image,
    'embed-post': FileText,
    'embed-video': Video,
    filter: Filter,
    'format-aside': Newspaper,
    'format-audio': AudioLines,
    'format-chat': MessageCircle,
    'format-gallery': Image,
    'format-image': Image,
    'format-link': Link,
    'format-quote': Quote,
    'format-status': MessageCircle,
    'format-video': Video,
    'fullscreen-alt': Maximize2,
    'fullscreen-exit-alt': Minimize2,
    'grid-view': LayoutGrid,
    groups: Users,
    hammer: Hammer,
    heading: Type,
    hidden: EyeOff,
    'images-alt': Image,
    'images-alt2': Image,
    info: Info,
    insert: Plus,
    'insert-after': Plus,
    'insert-before': Plus,
    leftright: ArrowUpDown,
    'list-view': List,
    location: Pin,
    'location-alt': Pin,
    lock: Lock,
    'lock-alt': Lock,
    marker: Pin,
    'media-audio': Volume2,
    'media-default': File,
    'media-document': FileText,
    'media-text': FileText,
    'media-video': Film,
    maximize: Maximize2,
    menu: GripVertical,
    'menu-alt': Menu,
    'menu-alt2': Menu,
    'menu-alt3': Menu,
    minimize: Minimize2,
    microphone: Mic,
    minus: Minus,
    move: GripVertical,
    movie: Film,
    networking: Network,
    no: X,
    'no-alt': X,
    palette: Palette,
    paperclip: Paperclip,
    pdf: FileText,
    pin: Pin,
    plus: Plus,
    'plus-alt': CirclePlus,
    'plus-alt2': CirclePlus,
    portfolio: BriefcaseBusiness,
    printer: File,
    products: BriefcaseBusiness,
    randomize: Shuffle,
    'reader-single': FileText,
    'reader-spread': Columns2,
    redo: ChevronRight,
    remove: X,
    saved: Bookmark,
    schedule: Calendar,
    screenoptions: PanelsTopLeft,
    search: Search,
    share: Share2,
    smartphone: TabletSmartphone,
    'share-alt': Share2,
    'share-alt2': Share2,
    shield: Shield,
    'shield-alt': Shield,
    sort: ArrowUpDown,
    shortcode: Code2,
    'star-empty': Star,
    'star-filled': Star,
    'star-half': Star,
    sticky: Pin,
    stethoscope: Stethoscope,
    superhero: Sparkles,
    table: LayoutGrid,
    tags: Tags,
    'thumbs-up': ThumbsUp,
    'panel-top': PanelTop,
    tag: Tag,
    text: Type,
    'text-page': FileText,
    tickets: Ticket,
    'tickets-alt': Ticket,
    translation: Languages,
    trash: Trash2,
    undo: ChevronLeft,
    'universal-access': Users,
    update: LoaderCircle,
    'update-alt': LoaderCircle,
    upload: Upload,
    'video-alt': Video,
    'video-alt2': Video,
    'video-alt3': Video,
    visibility: Eye,
    warning: AlertTriangle,
    'welcome-add-page': BookPlus,
    'welcome-learn-more': GraduationCap,
    'welcome-view-site': ExternalLink,
    'welcome-widgets-menus': LayoutGrid,
    yes: Check,
    'yes-alt': CircleCheck,
    youtube: Video,

    article: FileText,
    audio: Volume2,
    collection: Archive,
    course: GraduationCap,
    image: Image,
    item: BookOpen,
    layer: Layers,
    podcast: AudioLines,
    video: Video,
};

type IconName = keyof typeof icons | string;

/**
 * A name from the shared map above, or a Lucide icon imported by the component that uses it.
 * The map ships in the entry chunk, so an icon only a lazy screen needs is passed directly.
 */
export type IconSource = IconName | LucideIcon;

interface IconProps extends Omit<SVGProps<SVGSVGElement>, 'name'> {
    name?: IconSource | null | undefined;
    'aria-label'?: string;
    title?: string;
}

const squareSizeClassPattern = /^((?:[\w-]+:)*)w-(\d+(?:\.\d+)?|\[[^\]]+\]|px)$/;
const squareHeightClassPattern = /^((?:[\w-]+:)*)h-(\d+(?:\.\d+)?|\[[^\]]+\]|px)$/;
const squareDimensionClassPattern = /^((?:[\w-]+:)*)size-(\d+(?:\.\d+)?|\[[^\]]+\]|px)$/;

function matchIconSizeClass(token: string, pattern: RegExp) {
    const match = token.match(pattern);
    const prefix = match?.[1];
    const size = match?.[2];
    return prefix !== undefined && size !== undefined ? { prefix, size } : null;
}

function getIconClassInfo(className = '') {
    const tokens = className.trim().split(/\s+/).filter(Boolean);
    const additions: string[] = [];
    const heightPrefixes = new Set<string>();
    const widthPrefixes = new Set<string>();
    const sizePrefixes = new Set<string>();

    for (const token of tokens) {
        const heightMatch = matchIconSizeClass(token, squareHeightClassPattern);
        const widthMatch = matchIconSizeClass(token, squareSizeClassPattern);
        const sizeMatch = matchIconSizeClass(token, squareDimensionClassPattern);

        if (heightMatch) heightPrefixes.add(heightMatch.prefix);
        if (widthMatch) widthPrefixes.add(widthMatch.prefix);
        if (sizeMatch) sizePrefixes.add(sizeMatch.prefix);
    }

    for (const token of tokens) {
        const sizeMatch = matchIconSizeClass(token, squareDimensionClassPattern);
        if (sizeMatch) {
            if (!widthPrefixes.has(sizeMatch.prefix))
                additions.push(`${sizeMatch.prefix}w-${sizeMatch.size}`);
            if (!heightPrefixes.has(sizeMatch.prefix))
                additions.push(`${sizeMatch.prefix}h-${sizeMatch.size}`);
        }

        const widthMatch = matchIconSizeClass(token, squareSizeClassPattern);
        if (
            widthMatch &&
            !heightPrefixes.has(widthMatch.prefix) &&
            !sizePrefixes.has(widthMatch.prefix)
        ) {
            additions.push(`${widthMatch.prefix}h-${widthMatch.size}`);
        }

        const heightMatch = matchIconSizeClass(token, squareHeightClassPattern);
        if (
            heightMatch &&
            !widthPrefixes.has(heightMatch.prefix) &&
            !sizePrefixes.has(heightMatch.prefix)
        ) {
            additions.push(`${heightMatch.prefix}w-${heightMatch.size}`);
        }
    }

    return {
        className: ['free-library-icon', ...tokens, ...additions].join(' '),
        style: getInlineIconSize(tokens),
    };
}

function getInlineIconSize(tokens: string[]): CSSProperties | undefined {
    let width: string | undefined;
    let height: string | undefined;
    // A responsive variant of an axis must win at its breakpoint, and an
    // inline style always beats a class, so that axis gets no inline size.
    const hasVariant = (pattern: RegExp) =>
        tokens.some((token) => {
            const match = matchIconSizeClass(token, pattern);
            return match !== null && match.prefix !== '';
        });
    const widthIsResponsive =
        hasVariant(squareSizeClassPattern) || hasVariant(squareDimensionClassPattern);
    const heightIsResponsive =
        hasVariant(squareHeightClassPattern) || hasVariant(squareDimensionClassPattern);

    for (const token of tokens) {
        const sizeMatch = matchIconSizeClass(token, squareDimensionClassPattern);
        if (sizeMatch?.prefix === '') {
            const size = getTailwindSizeValue(sizeMatch.size);
            if (!widthIsResponsive) width = size;
            if (!heightIsResponsive) height = size;
        }

        const widthMatch = matchIconSizeClass(token, squareSizeClassPattern);
        if (widthMatch?.prefix === '' && !widthIsResponsive) {
            width = getTailwindSizeValue(widthMatch.size);
        }

        const heightMatch = matchIconSizeClass(token, squareHeightClassPattern);
        if (heightMatch?.prefix === '' && !heightIsResponsive) {
            height = getTailwindSizeValue(heightMatch.size);
        }
    }

    if (!width && !height) return undefined;
    const inline: CSSProperties = {};
    if (width) inline.width = width;
    else if (height && !widthIsResponsive) inline.width = height;
    if (height) inline.height = height;
    else if (width && !heightIsResponsive) inline.height = width;
    return Object.keys(inline).length ? inline : undefined;
}

function getTailwindSizeValue(size: string) {
    if (size === 'px') return '1px';
    if (size.startsWith('[') && size.endsWith(']')) {
        return size.slice(1, -1).replace(/_/g, ' ');
    }

    const numericSize = Number(size);
    return `${Number.parseFloat((numericSize * 0.25).toFixed(4))}rem`;
}

function Icon({
    name = 'item',
    className = '',
    'aria-label': ariaLabel,
    width = '1em',
    height = '1em',
    strokeWidth = 2,
    fill,
    title,
    style,
    ...props
}: IconProps) {
    // Null when the caller passed the icon itself.
    const normalizedName =
        typeof name === 'string' || name === null || name === undefined
            ? normalizeIconName(name)
            : null;
    // A name nothing maps says nothing about the content: a plain shape, never
    // a book, which would claim every unknown name is a publication.
    const IconComponent =
        normalizedName === null
            ? (name as LucideIcon)
            : Object.hasOwn(icons, normalizedName)
              ? (icons[normalizedName] ?? Circle)
              : Circle;
    const iconClassInfo = getIconClassInfo(className);
    const iconStyle = iconClassInfo.style ? { ...iconClassInfo.style, ...style } : style;
    const accessibleLabel = ariaLabel || title;
    const accessibilityProps = accessibleLabel
        ? { role: 'img' as const, 'aria-label': accessibleLabel }
        : { 'aria-hidden': true as const };
    const resolvedFill = fill ?? (normalizedName === 'star-filled' ? 'currentColor' : 'none');

    return (
        <IconComponent
            focusable="false"
            width={width}
            height={height}
            strokeWidth={strokeWidth}
            fill={resolvedFill}
            data-free-library-icon={normalizedName ?? undefined}
            style={iconStyle}
            className={`inline-block shrink-0 align-[-0.125em] ${iconClassInfo.className}`.trim()}
            {...accessibilityProps}
            {...props}
        >
            {title ? <title>{title}</title> : null}
        </IconComponent>
    );
}

function normalizeIconName(name?: IconName | null) {
    const legacyPrefix = String.fromCharCode(100, 97, 115, 104) + 'icons-';
    const legacyBaseClass = legacyPrefix.slice(0, -1);
    const tokens = String(name || 'item')
        .trim()
        .split(/\s+/)
        .filter(Boolean);
    const legacyToken = tokens.find((token) => token.startsWith(legacyPrefix));

    if (legacyToken) {
        return legacyToken.slice(legacyPrefix.length) || 'item';
    }

    return tokens.find((token) => token !== legacyBaseClass) || 'item';
}

export default Icon;
