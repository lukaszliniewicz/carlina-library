const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const CopyWebpackPlugin = require('copy-webpack-plugin');
const path = require('path');

const pdfjsDistPath = path.dirname(require.resolve('pdfjs-dist/package.json'));
const pdfjsWasmPath = path.join(pdfjsDistPath, 'wasm');

module.exports = {
    ...defaultConfig,
    entry: {
        index: path.resolve(process.cwd(), 'src', 'index.tsx'),
        setup: path.resolve(process.cwd(), 'src', 'setup.css'),
        display: path.resolve(process.cwd(), 'src', 'display', 'bootstrap.ts'),
    },
    output: {
        ...defaultConfig.output,
        path: path.resolve(process.cwd(), 'free-library/build'),
        filename: '[name].js',
        // [contenthash] is recomputed from the emitted bytes (optimization.realContentHash), so the
        // ?ver= value depends on content alone. wp-scripts would use [chunkhash].
        chunkFilename: '[name].js?ver=[contenthash]',
    },
    module: {
        ...defaultConfig.module,
        rules: [
            {
                test: /pdf\.worker\.min\.mjs$/,
                type: 'asset/resource',
                generator: {
                    filename: 'pdf.worker.[contenthash].js',
                },
            },
            ...defaultConfig.module.rules,
            // Last: webpack names modules after the position of their rule, and chunks after the modules.
            {
                test: /pdfjs-dist[\\/]build[\\/]pdf\.mjs$/,
                loader: path.resolve(__dirname, 'scripts', 'pdfjs-build-path-loader.cjs'),
            },
            // The program that writes speech down, and the part that runs beside the browser's sound, go out as they are.
            {
                test: /[\\/]src[\\/](?:vendor[\\/]tinyasr[\\/]tinyasr\.wasm|speech[\\/]listener\.worklet\.js)$/,
                type: 'asset/resource',
                generator: { filename: 'speech/[name].[contenthash][ext]' },
            },
        ],
    },
    // Catalogue cards, native image pickers and their interaction helpers are
    // reused by several lazy pages. Keep one on-demand copy, without changing
    // WordPress's initial script enqueue contract.
    optimization: {
        ...defaultConfig.optimization,
        splitChunks: {
            ...defaultConfig.optimization.splitChunks,
            cacheGroups: {
                ...defaultConfig.optimization.splitChunks.cacheGroups,
                librarySetupUI: {
                    test: /[\\/]src[\\/]setup[\\/](?:SetupAssistant\.tsx|(?:types|usePublicPresentation|useAdoptionCandidates)\.ts)$/,
                    chunks: 'async',
                    name: 'library-setup',
                    minChunks: 2,
                    minSize: 0,
                    priority: 20,
                    reuseExistingChunk: true,
                },
                // Author editing and its result/session admission are reused by
                // several lazy pages. Keep one async copy, as for other shared UI.
                libraryAuthorEditorUI: {
                    test: /[\\/]src[\\/](?:components[\\/](?:modals[\\/](?:EditAuthorModal|useAuthorProfileEditor|authorProfileDraft)|form[\\/]UserAutocomplete)|utils[\\/](?:authorUtils|editorSession|networkUserResults|authorRecords))\.tsx?$/,
                    chunks: 'async',
                    name: 'library-author-editor',
                    minChunks: 2,
                    minSize: 0,
                    minRemainingSize: 0,
                    priority: 25,
                    reuseExistingChunk: true,
                },
                // Creation is shared by three authoring surfaces, outside public card loading.
                libraryCollectionCreationUI: {
                    test: /[\\/]src[\\/](?:hooks[\\/]useCollectionCreation|services[\\/]collectionCreation)\.ts$/,
                    chunks: 'async',
                    name: 'library-collection-creation',
                    minChunks: 2,
                    minSize: 0,
                    minRemainingSize: 0,
                    priority: 25,
                    reuseExistingChunk: true,
                },
                // Saved places, their labels and the saved-book state: one copy for the
                // catalogue cards, the item page, the reader and My Library (the bookmark
                // modules had been copied into eight lazy chunks).
                libraryReadingRecords: {
                    test: /[\\/]src[\\/](?:services[\\/](?:readingRecords|bookmarks)|hooks[\\/]useBookmarkState|components[\\/]my-library[\\/]readingLocator)\.ts$/,
                    chunks: 'async',
                    name: 'library-reading-records',
                    minChunks: 2,
                    minSize: 0,
                    minRemainingSize: 0,
                    priority: 25,
                    reuseExistingChunk: true,
                },
                // The card's own helpers (actions menu, covers, deletion, editorial note)
                // travel with it: left to webpack they were copied into seven lazy chunks.
                librarySharedUI: {
                    test: /[\\/]src[\\/](?:components[\\/](?:Modal|ui[\\/](?:Skeleton|LoadingStatus)|ItemCard|ItemCardActions|ActionPopover|FauxCover|cover[\\/](?:CoverImage|coverFit)|form[\\/]ImageUploader|highlights[\\/](?:HighlightButton|useHighlightOwner)|appearance[\\/]AppearanceControl|reader[\\/]ReaderFormatChooser|item-view[\\/](?:EditorialRecommendationInfo|itemManagement|contentLanguageChoice|itemActionFiles|itemActionPresentation|rootDownloads|itemFileLinks|itemPlayback|languagePresentation))|services[\\/]highlights|utils[\\/](?:itemPath|libraryFiles|libraryReadRequest|libraryRestTransport|mediaDeliveryUrl|recommendations|catalogueNavigation|cataloguePageRead|itemListRecords|itemCardPresentation|highlightRecords|records|typeLabels|contributorRoles)|hooks[\\/](?:useCarouselDrag|useCopyFeedback|useLibraryRegistryRead|useTaxonomyRegistry|useCatalogueItemDeletion))\.tsx?$/,
                    chunks: 'async',
                    name: 'library-ui-shared',
                    minChunks: 2,
                    minSize: 0,
                    minRemainingSize: 0,
                    priority: 20,
                    reuseExistingChunk: true,
                },
            },
        },
    },
    plugins: [
        ...defaultConfig.plugins,
        new CopyWebpackPlugin({
            patterns: [
                {
                    from: path.resolve(process.cwd(), 'src/assets/reader-fonts'),
                    to: 'reader-fonts',
                },
                {
                    from: pdfjsWasmPath,
                    to: 'pdfjs-wasm',
                    transform(content, absoluteFrom) {
                        if (path.basename(absoluteFrom).startsWith('LICENSE_')) {
                            return Buffer.from(content.toString('utf8').replace(/[\t ]+$/gm, ''));
                        }
                        return content;
                    },
                },
            ],
        }),
    ],
    // Force React to use the global WordPress variable
    externals: {
        ...defaultConfig.externals,
        react: 'React',
        'react-dom': 'ReactDOM',
    },
};

// The expanded share dialog is reused by several lazy pages. Keep one
// on-demand copy rather than embedding it in every catalogue/reader chunk.
const sharingSplitChunks = module.exports.optimization.splitChunks;
module.exports.optimization = {
    ...module.exports.optimization,
    splitChunks: {
        ...sharingSplitChunks,
        cacheGroups: {
            ...sharingSplitChunks.cacheGroups,
            librarySharingUI: {
                test: /[\\/]src[\\/]components[\\/](?:modals[\\/]ShareModal|sharing[\\/](?:ShareLinks|NewAddress|linkWords|shareLinksClient)|reader[\\/](?:readerShareLinks|locatorUtils))\.tsx?$/,
                chunks: 'async',
                name: 'library-sharing',
                minChunks: 2,
                minSize: 0,
                minRemainingSize: 0,
                priority: 25,
                reuseExistingChunk: true,
            },
        },
    },
};
