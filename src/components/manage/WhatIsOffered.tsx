/** "What this library offers": every switch in one place, each with what it does. */
import { __ } from '@wordpress/i18n';
import { SettingsCard, type SettingsFields, type SettingsForm, fieldClass } from './settingsFields';
import SpeechServer from './SpeechServer';
import SpokenNotes from './SpokenNotes';
import WhoseWork from './WhoseWork';

/** Recommendations, and what belongs to them while the library has any. */
function Recommendations({
    form: { id, draft, change },
    checkbox,
}: {
    form: SettingsForm;
    checkbox: SettingsFields['checkbox'];
}) {
    const recommendations = draft.recommendation_settings;
    const set = (part: Partial<typeof recommendations>) =>
        change('recommendation_settings', { ...recommendations, ...part });
    return (
        <>
            {checkbox(
                'recommendations-used',
                __('Have recommendations in this library', 'free-library'),
                recommendations.used,
                (used) => set({ used }),
                __(
                    'People can recommend what is elsewhere, with a link and a word on why, on a page of its own. Switched off, nothing is lost: a work that was recommended stays in the catalogue.',
                    'free-library',
                ),
            )}
            {recommendations.used && (
                <div className="space-y-5 ps-6">
                    {checkbox(
                        'recommendations-enabled',
                        __('Allow editorial selections', 'free-library'),
                        recommendations.enabled,
                        (enabled) => set({ enabled }),
                        __(
                            'Administrators and curators can then recommend in the name of the library.',
                            'free-library',
                        ),
                    )}
                    <div className="grid gap-5 sm:grid-cols-2">
                        {(['label', 'curator_name'] as const).map((key) => (
                            <label
                                key={key}
                                htmlFor={`${id}-recommendation-${key}`}
                                className="block space-y-1.5 text-sm"
                            >
                                <span className="block font-semibold">
                                    {key === 'label'
                                        ? __('Label of a selection', 'free-library')
                                        : __('Name of the curator', 'free-library')}
                                </span>
                                <input
                                    id={`${id}-recommendation-${key}`}
                                    className={fieldClass}
                                    maxLength={key === 'label' ? 120 : 190}
                                    value={recommendations[key]}
                                    onChange={(event) => set({ [key]: event.target.value })}
                                />
                            </label>
                        ))}
                    </div>
                    {checkbox(
                        'recommendation-show-note',
                        __('Display editorial notes', 'free-library'),
                        recommendations.show_note,
                        (shown) => set({ show_note: shown }),
                    )}
                </div>
            )}
        </>
    );
}

export default function WhatIsOffered({
    form,
    fields: { select, checkbox, toggle },
    nameInBar,
    localizationReady,
}: {
    form: SettingsForm;
    fields: SettingsFields;
    /** Whether the bar carries the library's name, so that only the description stands above the works. */
    nameInBar: boolean;
    /** Whether the tables for translations are there. */
    localizationReady: boolean;
}) {
    const { draft, change } = form;
    return (
        <>
            <SettingsCard title={__('In the catalogue', 'free-library')}>
                {select('catalogue_paging', __('Long lists in the catalogue', 'free-library'), [
                    ['pages', __('In pages', 'free-library')],
                    ['scroll', __('Go on while you scroll', 'free-library')],
                ])}
                {toggle(
                    'hide_catalogue_intro',
                    nameInBar
                        ? __('Leave out the description above the catalogue', 'free-library')
                        : __(
                              'Leave out the heading and description above the catalogue',
                              'free-library',
                          ),
                    nameInBar
                        ? __(
                              'The page then starts with the search box. The name of the library stays in the bar above.',
                              'free-library',
                          )
                        : __(
                              'The page then starts with the search box. The name of the library stays in the title of the browser tab.',
                              'free-library',
                          ),
                )}
            </SettingsCard>
            <SettingsCard title={__('Reading', 'free-library')}>
                {toggle(
                    'reading_apps_enabled',
                    __('Let members connect reading apps', 'free-library'),
                    __(
                        'They can add this library to an app on their phone, tablet or e-reader. Each app gets a password of its own, which opens only the books its owner can read here. Switching this off stops all of them.',
                        'free-library',
                    ),
                )}
                {checkbox(
                    'personal-ratings',
                    __('Let people rate works for themselves', 'free-library'),
                    draft.personal_ratings === 'on',
                    (on) => change('personal_ratings', on ? 'on' : 'off'),
                    __(
                        'One to five stars, without a review. Nobody else sees them, and the catalogue can be sorted by them.',
                        'free-library',
                    ),
                )}
                <SpokenNotes id={`${form.id}-spoken-notes`} />
                <SpeechServer id={`${form.id}-speech-server`} />
            </SettingsCard>
            <SettingsCard title={__('Authors', 'free-library')}>
                <WhoseWork
                    id={`${form.id}-presented-person`}
                    value={draft.presented_person}
                    onChange={(person) => change('presented_person', person)}
                />
                {checkbox(
                    'people-lookup',
                    __('Look authors up in Wikidata', 'free-library'),
                    draft.people_lookup === 'on',
                    (on) => change('people_lookup', on ? 'on' : 'off'),
                    __(
                        'For photographs and the first lines of a biography from Wikimedia Commons and Wikipedia, with credit and licence. It sends names of authors to the Wikimedia Foundation and ISBNs of their books to Open Library, from this server and never from a reader’s browser. You start it under "Authors".',
                        'free-library',
                    ),
                )}
            </SettingsCard>
            <SettingsCard title={__('Talking about works', 'free-library')}>
                {select(
                    'comments',
                    __('Who can comment', 'free-library'),
                    [
                        ['open', __('Everybody who logs in', 'free-library')],
                        [
                            'approval',
                            __(
                                'Everybody who logs in, once an editor has approved it',
                                'free-library',
                            ),
                        ],
                        ['off', __('Nobody', 'free-library')],
                    ],
                    __(
                        'Below each item, people can say what they think of it. Switched off, comments that are already there stay readable.',
                        'free-library',
                    ),
                )}
                <Recommendations form={form} checkbox={checkbox} />
            </SettingsCard>
            {(draft.invitations_enabled ?? draft.own_works) !== undefined && (
                <SettingsCard title={__('People', 'free-library')}>
                    {draft.own_works !== undefined &&
                        checkbox(
                            'own-works',
                            __('Let people keep books of their own', 'free-library'),
                            draft.own_works === 'on',
                            (on) => change('own_works', on ? 'on' : 'off'),
                            __(
                                'Contributors and librarians add books of their own and choose who sees them. A private work is found only by its owner and the people it is shared with, and not by librarians. Administrators see the titles under "People" and could let themselves in, with their name. Above the catalogue, everybody can choose between their own books, those shared with them and the books for all. Switched off, librarians and administrators find every private work again.',
                                'free-library',
                            ),
                        )}
                    {draft.accounts_here !== undefined &&
                        checkbox(
                            'accounts-here',
                            __('Look after accounts in the library', 'free-library'),
                            draft.accounts_here === 'on',
                            (on) => change('accounts_here', on ? 'on' : 'off'),
                            __(
                                'You add people under "People" and give them a password, also without mail. Everybody has a page "My account" in My Library for their picture, name and password. Switched off, this is done in WordPress.',
                                'free-library',
                            ),
                        )}
                    {draft.invitations_enabled !== undefined &&
                        toggle(
                            'invitations_enabled',
                            __('Let administrators invite people', 'free-library'),
                            __(
                                'An invitation is a link with which one person makes one account. You invite somebody under "People", once the page is loaded again. Switched off, no invitation works.',
                                'free-library',
                            ),
                        )}
                </SettingsCard>
            )}
            <SettingsCard title={__('Other languages', 'free-library')}>
                {!localizationReady && (
                    <p className="rounded-lg fl-bg-warning-surface p-3 text-sm fl-text-warning">
                        {__(
                            'Translation features need the localization migration to be applied and verified before they can be enabled.',
                            'free-library',
                        )}
                    </p>
                )}
                {toggle(
                    'localization_enabled',
                    __('Translation workspace', 'free-library'),
                    __(
                        'Titles, descriptions and contents can be translated, and readers see them in their language.',
                        'free-library',
                    ),
                    !localizationReady && !draft.localization_enabled,
                )}
                {toggle(
                    'variant_player_enabled',
                    __('Localized media variants', 'free-library'),
                    __(
                        'A video or recording can have a version for each language.',
                        'free-library',
                    ),
                    !localizationReady && !draft.variant_player_enabled,
                )}
            </SettingsCard>
        </>
    );
}
