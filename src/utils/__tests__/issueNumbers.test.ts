import { describe, expect, it } from '@jest/globals';
import examples from '../../../tests/fixtures/issue-numbers.json';
import {
    compareNaturalText,
    normalizeSortText,
    parseIssueDesignation,
    parsePublicationYear,
} from '../periodicalLabels';

// The server tells two issues apart with the same rules (class-free-library-issue-number.php),
// so both read one file of examples.

type Issue = { volume: string; number: string; date: string };

// Volume, number and year as the chronology sort of sorting.ts compares them.
const parts = ({ volume, number, date }: Issue): [string, string, string] => {
    const read = (value: string) => {
        const issue = parseIssueDesignation(value);
        return { text: issue.sequence ?? issue.label, year: issue.year };
    };
    const issue = read(number);
    const within = read(volume);
    const year = normalizeSortText(date) ? parsePublicationYear(date) : (issue.year ?? within.year);
    return [within.text, issue.text, String(year ?? '')];
};

const sameIssue = (a: Issue, b: Issue) => {
    const theirs = parts(b);
    return parts(a).every((part, index) => compareNaturalText(part, theirs[index] ?? '') === 0);
};

describe('issue numbers shared with the server', () => {
    it.each(examples.designations)('reads the designation "$input"', ({ input, ...expected }) => {
        expect(parseIssueDesignation(input)).toMatchObject(expected);
    });

    it.each(examples.years)('reads the year of "$input"', ({ input, year }) => {
        expect(parsePublicationYear(input)).toBe(year);
    });

    it.each(examples.same)('takes these for one issue: %j', (...group: Issue[]) => {
        group.forEach((issue) => expect(sameIssue(issue, group[0] as Issue)).toBe(true));
    });

    it.each(examples.different)('tells apart %j and %j', (a: Issue, b: Issue) => {
        expect(sameIssue(a, b)).toBe(false);
    });
});
