import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import type { Dispatch, SetStateAction } from 'react';
import type { Author } from './AuthorRepeater';
import type { FileFormat } from './FileFormats';
import type { ContentCover } from '../wizard/ContentStep';
import type { ExtractedDocumentMetadata, SmartUploadResult } from '../../utils/uploadRecords';
import { readImportedAuthor } from '../../utils/importedAuthor';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';
import type { ItemFormState } from './useItemSave';

/** Details-page EPUB import and its staged-file cleanup, owned by one route scope. */
export function useEpubImport({
    currentInitial,
    currentEditorScope,
    editorScope,
    setFileFormats,
    setFormData,
    setAuthors,
    setThumbnail,
    onDirty,
}: {
    currentInitial: () => boolean;
    currentEditorScope: { current: string | null };
    editorScope: string;
    setFileFormats: Dispatch<SetStateAction<FileFormat[]>>;
    setFormData: Dispatch<SetStateAction<ItemFormState>>;
    setAuthors: Dispatch<SetStateAction<Author[]>>;
    setThumbnail: Dispatch<SetStateAction<ContentCover | undefined>>;
    onDirty: () => void;
}) {
    const [lastEpubExtraction, setLastEpubExtraction] = useState<ExtractedDocumentMetadata | null>(
        null,
    );
    const [importedEpubFileId, setImportedEpubFileId] = useState<number | null>(null);
    const epubImportGenerationRef = useRef(0);
    useLayoutEffect(
        () => () => {
            epubImportGenerationRef.current += 1;
        },
        [],
    );
    const importedEpubCoverPathRef = useRef<string | null>(null);

    const mapImportedAuthorRole = (role?: string) => {
        const normalizedRole =
            String(role || '')
                .trim()
                .toLowerCase()
                .split(/[\\/#:]/)
                .pop() || '';
        if (['edt', 'editor'].includes(normalizedRole)) return 'Editor';
        if (['trl', 'translator'].includes(normalizedRole)) return 'Translator';
        if (['ill', 'illustrator'].includes(normalizedRole)) return 'Illustrator';
        return 'Author';
    };

    const resolveImportedAuthors = async (
        rawAuthors: NonNullable<ExtractedDocumentMetadata['metadata']>['authors'],
        ownsImport: () => boolean,
    ): Promise<Author[] | null> => {
        const session = readEditorSession(window.freeLibrarySettings);
        const current = () => ownsImport() && isCurrentEditorSession(session);
        const resolvedAuthors: Author[] = [];
        for (const rawAuthor of rawAuthors || []) {
            if (!current()) return null;
            const name = rawAuthor.name.trim();
            if (!name) continue;
            const role = mapImportedAuthorRole(rawAuthor.role);
            let author: Author = { name, role, type: 'custom' };
            try {
                const params = new URLSearchParams({ search: name, per_page: '100', page: '1' });
                const reply: unknown = await apiFetch({
                    path: `authors?${params.toString()}`,
                    parse: false,
                    headers: { 'X-WP-Nonce': session.nonce },
                });
                if (!current()) return null;
                author = await readImportedAuthor(reply, name);
            } catch {
                // Failed, incomplete or ambiguous lookups retain the embedded name, without an ID.
            }
            if (!current()) return null;
            resolvedAuthors.push({ ...author, display_name: author.name, role });
        }
        return resolvedAuthors;
    };

    const handleEpubUploadComplete = async (result: SmartUploadResult) => {
        if (!currentInitial() || currentEditorScope.current !== editorScope) return;
        onDirty();
        const session = readEditorSession(window.freeLibrarySettings);
        const importGeneration = ++epubImportGenerationRef.current;
        const ownsImport = () =>
            currentInitial() &&
            currentEditorScope.current === editorScope &&
            importGeneration === epubImportGenerationRef.current;
        const extraction = result.extracted_metadata || {
            status: 'unavailable' as const,
            warnings: [
                {
                    code: 'metadata_unavailable',
                    message: __(
                        'The EPUB was uploaded, but its details could not be extracted.',
                        'free-library',
                    ),
                },
            ],
        };
        const metadata = extraction.metadata || {};
        const normalizedIsbn = metadata.isbn || '';

        setFileFormats((previousFormats) => {
            if (previousFormats.some((format) => format.id === result.file_id))
                return previousFormats;
            return [
                ...previousFormats,
                {
                    id: result.file_id,
                    format: 'epub',
                    source_type: 'file',
                    source_value: '',
                    original_filename: result.original_filename,
                    language_code: metadata.language || '',
                    version_role: 'main',
                    readiness_status: 'ready',
                },
            ];
        });
        setImportedEpubFileId(result.file_id);

        setFormData((previousData) => ({
            ...previousData,
            title: previousData.title || metadata.title || '',
            language: previousData.language || metadata.language || '',
            identifier_1: previousData.identifier_1 || normalizedIsbn,
            publisher: previousData.publisher || metadata.publisher || '',
            date_display: previousData.date_display || metadata.publication_date || '',
            description: previousData.description || metadata.description || '',
        }));

        if (Array.isArray(metadata.authors) && metadata.authors.length > 0) {
            const importedAuthors = await resolveImportedAuthors(metadata.authors, ownsImport);
            if (!ownsImport()) return;
            if (importedAuthors && importedAuthors.length > 0) {
                setAuthors((previousAuthors) =>
                    ownsImport() && previousAuthors.length === 0
                        ? importedAuthors
                        : previousAuthors,
                );
            }
        }

        if (!ownsImport()) return;

        const firstPreview = result.previews?.[0];
        const selectedCover = result.thumbnail_path
            ? {
                  id: result.thumbnail_path,
                  url: result.thumbnail_url || '',
                  path: result.thumbnail_path,
              }
            : firstPreview
              ? {
                    id: firstPreview.id,
                    url: firstPreview.url,
                    path: firstPreview.path,
                }
              : null;
        if (selectedCover) {
            setThumbnail((currentThumbnail) => {
                if (!ownsImport() || currentThumbnail) return currentThumbnail;
                importedEpubCoverPathRef.current = selectedCover.path || String(selectedCover.id);
                return selectedCover;
            });
            if (!result.thumbnail_path && result.previews?.length) {
                apiFetch({
                    path: 'uploads/previews',
                    method: 'DELETE',
                    headers: { 'X-WP-Nonce': session.nonce },
                    data: {
                        all_ids: result.previews.map((preview) => preview.id),
                        selected_id: selectedCover.id,
                    },
                }).catch(() => undefined);
            }
        }

        setLastEpubExtraction(extraction);
    };

    const removeImportedEpub = async () => {
        if (!currentInitial() || currentEditorScope.current !== editorScope) return;
        onDirty();
        const session = readEditorSession(window.freeLibrarySettings);
        const fileId = importedEpubFileId;
        const importedCoverPath = importedEpubCoverPathRef.current;
        const cancellationGeneration = ++epubImportGenerationRef.current;
        importedEpubCoverPathRef.current = null;
        setFileFormats((previousFormats) =>
            previousFormats.filter((format) => format.id !== fileId),
        );
        setImportedEpubFileId(null);
        setLastEpubExtraction(null);
        setThumbnail((currentThumbnail) => {
            const currentPath =
                currentThumbnail?.path ||
                (typeof currentThumbnail?.id === 'string' ? currentThumbnail.id : '');
            return importedCoverPath && currentPath === importedCoverPath
                ? undefined
                : currentThumbnail;
        });

        if (!fileId || !currentInitial() || currentEditorScope.current !== editorScope) return;
        try {
            const receipt: unknown = await apiFetch({
                path: `uploads/staged-file/${fileId}`,
                method: 'DELETE',
                headers: { 'X-WP-Nonce': session.nonce },
            });
            if (
                !receipt ||
                typeof receipt !== 'object' ||
                Array.isArray(receipt) ||
                !('deleted' in receipt) ||
                receipt.deleted !== true ||
                !('file_id' in receipt) ||
                receipt.file_id !== fileId
            )
                throw new Error();
        } catch (error) {
            if (
                !currentInitial() ||
                currentEditorScope.current !== editorScope ||
                cancellationGeneration !== epubImportGenerationRef.current
            )
                return;
            setLastEpubExtraction({
                status: 'unavailable',
                warnings: [
                    {
                        code: 'staged_file_cleanup_failed',
                        message:
                            typeof error === 'object' &&
                            error !== null &&
                            'message' in error &&
                            typeof error.message === 'string' &&
                            error.message.trim()
                                ? error.message
                                : __(
                                      'The EPUB was removed from the form, but its temporary server copy could not be cleaned up yet.',
                                      'free-library',
                                  ),
                    },
                ],
            });
        }
    };

    return {
        importedEpubFileId,
        lastEpubExtraction,
        handleEpubUploadComplete,
        removeImportedEpub,
    };
}
