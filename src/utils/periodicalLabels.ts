const MAX_INPUT_LENGTH = 4096;

const COMMON_DASHES =
    /[\u2010\u2011\u2012\u2013\u2014\u2015\u2053\u2212\u2e3a\u2e3b\ufe31\ufe32\ufe58\ufe63\uff0d]/gu;

type NormalizedInput = string | null;

type NaturalToken = {
    digit: boolean;
    text: string;
};

type YearCandidate = {
    value: number;
    start: number;
};

const ROMAN_VALUES: ReadonlyArray<readonly [string, number]> = [
    ['M', 1000],
    ['CM', 900],
    ['D', 500],
    ['CD', 400],
    ['C', 100],
    ['XC', 90],
    ['L', 50],
    ['XL', 40],
    ['X', 10],
    ['IX', 9],
    ['V', 5],
    ['IV', 4],
    ['I', 1],
];

function normalizeInput(value: unknown): NormalizedInput {
    let text: string;

    if (typeof value === 'string') {
        if (value.length > MAX_INPUT_LENGTH) return null;
        text = value;
    } else if (typeof value === 'number' && Number.isFinite(value)) {
        text = String(value);
    } else {
        return null;
    }

    if (text.length > MAX_INPUT_LENGTH) return null;

    return text
        .normalize('NFKC')
        .replace(COMMON_DASHES, '-')
        .replace(/[\u0660-\u0669\u06f0-\u06f9]/gu, (character) => {
            const codePoint = character.codePointAt(0) ?? 0;
            if (codePoint >= 0x0660 && codePoint <= 0x0669) {
                return String(codePoint - 0x0660);
            }
            return String(codePoint - 0x06f0);
        })
        .toLowerCase()
        .replace(/\s+/gu, ' ')
        .trim();
}

export function normalizeSortText(value: unknown): string {
    return normalizeInput(value) ?? '';
}

function isAsciiDigit(character: string | undefined): boolean {
    return character !== undefined && character >= '0' && character <= '9';
}

function tokenizeNaturalText(text: string): NaturalToken[] {
    const tokens: NaturalToken[] = [];
    let current = '';
    let currentIsDigit: boolean | null = null;

    for (const character of text) {
        const digit = isAsciiDigit(character);
        if (currentIsDigit !== null && currentIsDigit !== digit) {
            tokens.push({ digit: currentIsDigit, text: current });
            current = '';
        }
        currentIsDigit = digit;
        current += character;
    }

    if (currentIsDigit !== null) {
        tokens.push({ digit: currentIsDigit, text: current });
    }

    return tokens;
}

function compareCodePointText(a: string, b: string): number {
    const aCharacters = Array.from(a);
    const bCharacters = Array.from(b);
    let index = 0;

    for (const aCharacter of aCharacters) {
        const bCharacter = bCharacters[index++];
        if (bCharacter === undefined) return 1;
        const aCodePoint = aCharacter.codePointAt(0) ?? 0;
        const bCodePoint = bCharacter.codePointAt(0) ?? 0;
        if (aCodePoint !== bCodePoint) return aCodePoint < bCodePoint ? -1 : 1;
    }

    if (aCharacters.length === bCharacters.length) return 0;
    return aCharacters.length < bCharacters.length ? -1 : 1;
}

function compareDigitRuns(a: string, b: string): number {
    const aSignificant = a.replace(/^0+/u, '');
    const bSignificant = b.replace(/^0+/u, '');
    const normalizedA = aSignificant || '0';
    const normalizedB = bSignificant || '0';

    if (normalizedA.length !== normalizedB.length) {
        return normalizedA.length < normalizedB.length ? -1 : 1;
    }

    return compareCodePointText(normalizedA, normalizedB);
}

export function compareNaturalText(a: string, b: string): number {
    const aTokens = tokenizeNaturalText(normalizeSortText(a));
    const bTokens = tokenizeNaturalText(normalizeSortText(b));
    let index = 0;

    for (const aToken of aTokens) {
        const bToken = bTokens[index++];
        if (bToken === undefined) return 1;

        if (aToken.digit && bToken.digit) {
            const comparison = compareDigitRuns(aToken.text, bToken.text);
            if (comparison !== 0) return comparison;
            continue;
        }

        if (aToken.digit !== bToken.digit) return aToken.digit ? -1 : 1;

        const comparison = compareCodePointText(aToken.text, bToken.text);
        if (comparison !== 0) return comparison;
    }

    if (aTokens.length === bTokens.length) return 0;
    return aTokens.length < bTokens.length ? -1 : 1;
}

function isValidYear(value: number): boolean {
    return Number.isInteger(value) && value >= 1000 && value <= 2999;
}

function daysInMonth(year: number, month: number): number {
    if (month === 2) {
        const leapYear = year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0);
        return leapYear ? 29 : 28;
    }
    return [4, 6, 9, 11].includes(month) ? 30 : 31;
}

function isValidDate(year: number, month: number, day: number): boolean {
    return (
        isValidYear(year) &&
        month >= 1 &&
        month <= 12 &&
        day >= 1 &&
        day <= daysInMonth(year, month)
    );
}

function parseYearDigits(value: string): number | null {
    if (!/^\d{4}$/u.test(value)) return null;
    const year = Number(value);
    return isValidYear(year) ? year : null;
}

function isAlphaNumeric(character: string | undefined): boolean {
    return character !== undefined && /^[\p{L}\p{N}]$/u.test(character);
}

function findYearCandidates(text: string): YearCandidate[] {
    const candidates: YearCandidate[] = [];

    for (let index = 0; index <= text.length - 4; index += 1) {
        const yearText = text.slice(index, index + 4);
        if (!/^\d{4}$/u.test(yearText)) continue;
        if (isAsciiDigit(text[index - 1]) || isAsciiDigit(text[index + 4])) continue;
        if (isAlphaNumeric(text[index - 1]) || isAlphaNumeric(text[index + 4])) continue;
        candidates.push({ value: Number(yearText), start: index });
        index += 3;
    }

    return candidates;
}

function parseExactPublicationDate(text: string): number | null | undefined {
    const iso = /^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$/u.exec(text);
    if (iso) {
        const year = Number(iso[1]);
        const month = Number(iso[2]);
        const day = Number(iso[3]);
        return isValidDate(year, month, day) ? year : null;
    }

    const dayMonthYear = /^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$/u.exec(text);
    if (dayMonthYear) {
        const day = Number(dayMonthYear[1]);
        const month = Number(dayMonthYear[2]);
        const year = Number(dayMonthYear[3]);
        // Only the year is needed. D/M and M/D conventions agree on that year;
        // accept either valid interpretation without choosing a month or day.
        return isValidDate(year, month, day) || isValidDate(year, day, month) ? year : null;
    }

    return undefined;
}

function parseExactYearRange(text: string): number | null | undefined {
    const range = /^(\d{4})\s*([/-])\s*(\d{2}|\d{4})$/u.exec(text);
    if (!range) return undefined;

    const [, openingDigits = '', , closingDigits = ''] = range;
    const openingYear = parseYearDigits(openingDigits);
    if (openingYear === null) return null;

    if (closingDigits.length === 2) return openingYear;

    const closingYear = parseYearDigits(closingDigits);
    if (closingYear === null || closingYear < openingYear) return null;
    return openingYear;
}

export function parsePublicationYear(value: unknown): number | null {
    const text = normalizeInput(value);
    if (text === null || text === '') return null;

    const exactRange = parseExactYearRange(text);
    if (exactRange !== undefined) return exactRange;

    const exactDate = parseExactPublicationDate(text);
    if (exactDate !== undefined) return exactDate;

    const candidates = findYearCandidates(text);
    const [first, second] = candidates;
    if (!first) return null;
    if (candidates.some((candidate) => !isValidYear(candidate.value))) return null;

    const distinctYears = new Set(candidates.map((candidate) => candidate.value));
    if (
        candidates.length === 2 &&
        second &&
        /^[/-]$/u.test(text.slice(first.start + 4, second.start).trim())
    ) {
        return second.value >= first.value ? first.value : null;
    }
    return distinctYears.size === 1 ? first.value : null;
}

function stripSurroundingBrackets(text: string): string {
    let result = text.trim();
    let changed = true;

    while (changed && result.length >= 2) {
        changed = false;
        const first = result[0];
        const last = result[result.length - 1];
        if ((first === '[' && last === ']') || (first === '(' && last === ')')) {
            result = result.slice(1, -1).trim();
            changed = true;
        }
    }

    return result;
}

function stripIssuePrefixes(text: string): string {
    let result = text.trim();
    const prefix =
        /^(?:#|nos?\.?|number\.?|issues?\.?|nr\.?|numer(?:os|ów)?\.?|n°\.?|vol(?:ume)?\.?|band\.?|bd\.?|heft\.?)\s*(?=$|[\divxlcdm()[\]{}./&+\-])/u;

    for (let count = 0; count < 4; count += 1) {
        const match = prefix.exec(result);
        if (!match) break;
        result = result.slice(match[0].length).trim();
    }

    return result;
}

function romanToArabic(value: string): number | null {
    const upper = value.toUpperCase();
    if (!/^[IVXLCDM]+$/u.test(upper)) return null;

    let remaining = upper;
    let total = 0;
    for (const [symbol, amount] of ROMAN_VALUES) {
        while (remaining.startsWith(symbol)) {
            total += amount;
            remaining = remaining.slice(symbol.length);
        }
    }

    if (remaining !== '' || total < 1 || total > 3999) return null;

    let canonical = '';
    let canonicalRemaining = total;
    for (const [symbol, amount] of ROMAN_VALUES) {
        while (canonicalRemaining >= amount) {
            canonical += symbol;
            canonicalRemaining -= amount;
        }
    }

    return canonical === upper ? total : null;
}

function canonicalIssueComponent(component: string): string | null {
    const trimmed = component.trim();
    if (trimmed === '' || /\s/u.test(trimmed)) return null;

    const decimal = /^(\d+)([a-z]+)?$/u.exec(trimmed);
    if (decimal) return `${decimal[1]}${decimal[2] ?? ''}`;

    const roman = romanToArabic(trimmed);
    return roman === null ? null : String(roman);
}

function canonicalIssueSequence(text: string): string | null {
    if (text === '') return null;
    const components = text.split(/[.\/&+\-]/u);
    if (components.length === 0 || components.some((component) => component.trim() === ''))
        return null;

    const sequence: string[] = [];
    for (const component of components) {
        const canonical = canonicalIssueComponent(component);
        if (canonical === null) return null;
        sequence.push(canonical);
    }

    // Separator typography must not outrank the next numeric component:
    // 2/3 precedes 2-10, and 2–3 and 2/3 have the same ordering key.
    return sequence.join('/');
}

function isYearComponent(text: string): boolean {
    return /^\d{4}$/u.test(text) && parseYearDigits(text) !== null;
}

function extractTrailingIssueYear(text: string): { base: string; year: number | null } {
    const match = /^(.*?)\s*\(\s*(\d{4})\s*\)$/u.exec(text);
    if (!match) return { base: text, year: null };

    const [, base = '', yearText = ''] = match;
    const year = parseYearDigits(yearText);
    return year === null ? { base: text, year: null } : { base: base.trim(), year };
}

function extractCombinedIssueYear(text: string): { base: string; year: number } | null {
    const leading = /^(\d{4})\s*[/-]\s*(.+)$/u.exec(text);
    const trailing = /^(.+?)\s*[/-]\s*(\d{4})$/u.exec(text);
    if (leading && trailing) return null;
    const yearText = leading?.[1] ?? trailing?.[2];
    const issueText = (leading?.[2] ?? trailing?.[1])?.trim();
    if (!yearText || !issueText || isYearComponent(issueText)) return null;
    const year = parseYearDigits(yearText);
    if (year === null || canonicalIssueSequence(issueText) === null) return null;
    return { base: issueText, year };
}

export function parseIssueDesignation(value: unknown): {
    year: number | null;
    sequence: string | null;
    label: string;
} {
    const normalized = normalizeInput(value);
    const label = normalized ?? '';
    if (normalized === null || normalized === '') {
        return { year: null, sequence: null, label };
    }

    let working = stripSurroundingBrackets(normalized);
    working = stripIssuePrefixes(working);
    working = stripSurroundingBrackets(working);

    const trailingYear = extractTrailingIssueYear(working);
    working = trailingYear.base;
    let year = trailingYear.year;

    const combined = extractCombinedIssueYear(working);
    if (combined) {
        working = combined.base;
        if (year !== null && year !== combined.year) return { year: null, sequence: null, label };
        year = combined.year;
    }

    const sequence = canonicalIssueSequence(working);
    if (sequence !== null) return { year, sequence, label };

    if (year === null) year = parsePublicationYear(normalized);
    return { year, sequence: null, label };
}
