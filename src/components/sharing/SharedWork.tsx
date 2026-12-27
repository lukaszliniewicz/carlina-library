/** One work that a link opens: what it is, and its files to read, hear or keep. */
import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link, useParams } from 'react-router-dom';
import { useSettings } from '../../contexts/SettingsContext';
import useShareToken, { withShareTokenFragment } from '../../hooks/useShareToken';
import { readEditorSession } from '../../utils/editorSession';
import { LoadingStatus } from '../ui/LoadingStatus';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import DownloadSection from '../item-view/DownloadSection';
import { ItemCover, ItemHeader } from '../item-view/HeroSection';
import ItemOutline from '../item-view/ItemOutline';
import ItemReadPanel from '../item-view/ItemReadPanel';
import { readItemActionFiles } from '../item-view/itemActionFiles';
import { readItemDetailFields } from '../item-view/itemDetailFields';
import { selectReadCopies, selectRecording } from '../item-view/itemReadPanel';
import StructureRenderer from '../item-view/StructureRenderer';
import { useItemDetailRead } from '../item-view/useItemDetailRead';

interface Props {
    /** The work of a link to one work; otherwise the address names it. */
    slug?: string;
    /** Where the link's other works are listed. */
    back?: string;
}

export function SharedWork({ slug: only, back }: Props) {
    const settings = useSettings();
    const { slug = only } = useParams();
    const token = useShareToken();
    const session = useMemo(() => readEditorSession(settings), [settings]);
    const {
        item,
        status,
        headerPresentation,
        coverPresentation,
        structurePresentation,
        outlineRequest,
        retry,
    } = useItemDetailRead({
        slug,
        preloaded: null,
        localizationEnabled: false,
        requestedLanguage: '',
        shareToken: token,
        session,
        restUrl: settings.rest_url,
    });
    if (status === 'loading') return <LoadingStatus label={__('Loading…', 'free-library')} />;
    if (!item || !headerPresentation || !coverPresentation)
        return (
            <div role="alert" className="mx-auto max-w-xl px-4 py-16 text-center">
                <p className="m-0 text-lg fl-text-text">
                    {__('This work could not be opened with your link.', 'free-library')}
                </p>
                <button type="button" onClick={retry} className={`${secondaryButtonClass} mt-4`}>
                    {__('Try again', 'free-library')}
                </button>
            </div>
        );
    const language = typeof item.language_code === 'string' ? item.language_code : '';
    const files = readItemActionFiles(item, Boolean(settings.features?.variant_player));
    const { tiles } = selectReadCopies(files.readable, language);
    const offered = new Set(tiles.map(({ id }) => id));
    const recording = selectRecording(files.listenable, language);
    // The panel is there for reading; without anything to read, listening has a button of its own.
    if (recording && tiles.length > 0) offered.add(recording.id);
    const { description } = readItemDetailFields(item);
    const parent = structurePresentation?.parent;
    const up = back ?? (only ? undefined : parent && withShareTokenFragment(parent.target, token));
    return (
        <article className="mx-auto max-w-5xl px-4 py-8 sm:px-6">
            {up && (
                <Link to={up} className="mb-6 inline-block text-sm font-semibold fl-text-link">
                    {__('Back', 'free-library')}
                </Link>
            )}
            <div className="grid gap-8 md:grid-cols-[14rem_minmax(0,1fr)]">
                <div className="max-w-[14rem]">
                    <ItemCover cover={coverPresentation}>{null}</ItemCover>
                </div>
                <div className="min-w-0">
                    <ItemHeader header={headerPresentation} />
                    {offered.size > 0 && (
                        <ItemReadPanel
                            item={item}
                            itemId={item.id}
                            itemLanguage={language}
                            permalink=""
                        />
                    )}
                    {recording && tiles.length === 0 && (
                        <Link
                            to={withShareTokenFragment(`/listen/${recording.id}`, token)}
                            className={`${primaryButtonClass} mt-6`}
                        >
                            {__('Listen', 'free-library')}
                        </Link>
                    )}
                    {description && (
                        <div
                            className="prose mt-8 max-w-none leading-relaxed fl-text-text"
                            dangerouslySetInnerHTML={{ __html: description }}
                        />
                    )}
                    <DownloadSection item={item} exclude={offered} />
                    {(outlineRequest || (structurePresentation?.nodes.length ?? 0) > 0) && (
                        <section className="mt-8">
                            <h2 className="mb-3 text-xl font-bold fl-text-text">
                                {__('Contents', 'free-library')}
                            </h2>
                            {/* A work with too many parts for one answer brings them page by page. */}
                            {outlineRequest ? (
                                <ItemOutline request={outlineRequest} />
                            ) : (
                                structurePresentation && (
                                    <StructureRenderer
                                        model={structurePresentation}
                                        shareToken={token}
                                    />
                                )
                            )}
                        </section>
                    )}
                </div>
            </div>
        </article>
    );
}
