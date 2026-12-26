/** What the screens for editors say about an edition made by machine. */
import { __, sprintf } from '@wordpress/i18n';
import type { EditionAct, EditionRecord } from '../../editions/edition';
import { formatDate } from '../../utils/date';

/** What it is, and of which file. */
export const whatItIs = (format: string, sourceName: string): string =>
    sourceName
        ? sprintf(
              /* translators: 1: file format such as PDF, 2: file name. */
              __('E-book made from the %1$s “%2$s”', 'free-library'),
              format.toUpperCase(),
              sourceName,
          )
        : sprintf(
              /* translators: %s: file format such as PDF. */
              __('E-book made from the %s', 'free-library'),
              format.toUpperCase(),
          );

/** The program with its version and the model it used. */
export const madeWith = ({ tool, version, model }: EditionRecord['made_with']): string => {
    const program = [tool, version].filter(Boolean).join(' ');
    return model
        ? sprintf(
              /* translators: 1: name of a program, 2: name of a language or vision model. */
              __('Made with %1$s, model %2$s.', 'free-library'),
              program,
              model,
          )
        : /* translators: %s: name of a program. */
          sprintf(__('Made with %s.', 'free-library'), program);
};

const person = ({ by }: EditionAct): string =>
    by.name || __('somebody whose account is gone', 'free-library');

export const whoBroughtIt = (act: EditionAct): string =>
    act.through === 'agent'
        ? sprintf(
              /* translators: 1: person, 2: date. */
              __('Added by an agent for %1$s on %2$s.', 'free-library'),
              person(act),
              formatDate(act.at),
          )
        : /* translators: 1: person, 2: date. */
          sprintf(__('Added by %1$s on %2$s.', 'free-library'), person(act), formatDate(act.at));

export const whoPublishedIt = (act: EditionAct): string =>
    act.through === 'agent'
        ? sprintf(
              /* translators: 1: person, 2: date. */
              __('Published by an agent for %1$s on %2$s.', 'free-library'),
              person(act),
              formatDate(act.at),
          )
        : sprintf(
              /* translators: 1: person, 2: date. */
              __('Published by %1$s on %2$s.', 'free-library'),
              person(act),
              formatDate(act.at),
          );
