import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { count, size } from '../sources/sourceWords';
import type { FilesSummary } from './filesClient';
import { filesNumber, placeLabel } from './fileWords';

/** How much is stored in each place. */
export function Totals({ places, linked }: FilesSummary) {
    const files = places.reduce((sum, place) => sum + place.files, 0);
    const bytes = places.reduce((sum, place) => sum + place.bytes, 0);
    const unsized = places.reduce((sum, place) => sum + place.unsized, 0);
    const cell = 'whitespace-nowrap py-2 ps-4 text-end tabular-nums sm:ps-6';
    return (
        <div className="mt-6 max-w-xl text-sm fl-text-text">
            <table className="w-full border-collapse">
                <caption className="sr-only">
                    {__('Stored files and their size, by place', 'free-library')}
                </caption>
                <thead className="sr-only">
                    <tr>
                        <th scope="col">{__('Place', 'free-library')}</th>
                        <th scope="col">{__('Files', 'free-library')}</th>
                        <th scope="col">{__('Size', 'free-library')}</th>
                    </tr>
                </thead>
                <tbody>
                    {places.map((place) => (
                        <tr key={place.place} className="border-b fl-border-border">
                            <th scope="row" className="py-2 text-start font-normal">
                                {placeLabel(place.place)}
                            </th>
                            <td className={cell}>{filesNumber(place.files)}</td>
                            <td className={cell}>
                                {place.files > 0 && place.unsized === place.files
                                    ? _x('not known', 'size of files', 'free-library')
                                    : size(place.bytes)}
                            </td>
                        </tr>
                    ))}
                    {places.length > 1 && (
                        <tr className="font-bold">
                            <th scope="row" className="py-2 text-start">
                                {__('Together', 'free-library')}
                            </th>
                            <td className={cell}>{filesNumber(files)}</td>
                            <td className={cell}>{size(bytes)}</td>
                        </tr>
                    )}
                </tbody>
            </table>
            {unsized > 0 && (
                <p className="m-0 mt-2 fl-text-muted">
                    {sprintf(
                        /* translators: %s: number of files. */
                        _n(
                            'The size of %s file is not known and not counted.',
                            'The sizes of %s files are not known and not counted.',
                            unsized,
                            'free-library',
                        ),
                        count(unsized),
                    )}
                </p>
            )}
            {linked > 0 && (
                <p className="m-0 mt-2 fl-text-muted">
                    {sprintf(
                        /* translators: %s: number of files. */
                        _n(
                            '%s more file is read from a source. It stays there and is not listed here.',
                            '%s more files are read from sources. They stay there and are not listed here.',
                            linked,
                            'free-library',
                        ),
                        count(linked),
                    )}
                </p>
            )}
        </div>
    );
}
