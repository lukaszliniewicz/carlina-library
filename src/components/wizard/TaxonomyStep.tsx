import type { CategoryRegistry } from '../../utils/categoryRegistry';
import { __ } from '@wordpress/i18n';
import { useId } from '@wordpress/element';
import CategorySelector from '../form/CategorySelector';
import CollectionSelector from '../form/CollectionSelector';

interface TaxonomyStepProps {
    tags: string;
    onTagsChange: (tags: string) => void;
    categories: CategoryRegistry;
    selectedCategories: number[];
    setSelectedCategories: (ids: number[]) => void;
    selectedCollections: number[];
    setSelectedCollections: (ids: number[]) => void;
    isForcedPrivate?: boolean;
    lockedCollectionIds?: number[];
}

const TaxonomyStep = ({
    tags,
    onTagsChange,
    categories,
    selectedCategories,
    setSelectedCategories,
    selectedCollections,
    setSelectedCollections,
    isForcedPrivate = false,
    lockedCollectionIds = [],
}: TaxonomyStepProps) => {
    const tagsId = useId();
    return (
        <div className="space-y-8">
            <h3 className="text-xl font-bold">{__('Classification', 'free-library')}</h3>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-8">
                <div>
                    <div className="block font-bold mb-2">{__('Categories', 'free-library')}</div>
                    <div className="fl-bg-sunken p-4 rounded border">
                        <CategorySelector
                            categories={categories}
                            selectedCategories={selectedCategories}
                            onChange={setSelectedCategories}
                        />
                    </div>
                </div>
                <div>
                    <div className="block font-bold mb-2">{__('Collections', 'free-library')}</div>
                    <div className="fl-bg-sunken p-4 rounded border">
                        {isForcedPrivate && (
                            <p className="mb-3 text-sm fl-text-warning">
                                {__(
                                    'This item is being added to a group library. Its group collection is locked and cannot be removed here.',
                                    'free-library',
                                )}
                            </p>
                        )}
                        <CollectionSelector
                            selectedCollections={selectedCollections}
                            onChange={setSelectedCollections}
                            lockedCollectionIds={lockedCollectionIds}
                            hideCreate={isForcedPrivate}
                        />
                    </div>
                </div>
            </div>

            <div>
                <label htmlFor={tagsId} className="block font-bold mb-1">
                    {__('Tags (Comma separated)', 'free-library')}
                </label>
                <input
                    id={tagsId}
                    type="text"
                    value={tags}
                    onChange={(e) => onTagsChange(e.target.value)}
                    className="w-full p-2 border rounded"
                    placeholder="tag1, tag2"
                />
            </div>
        </div>
    );
};

export default TaxonomyStep;
