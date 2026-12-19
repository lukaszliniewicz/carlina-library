import { describe, expect, test } from '@jest/globals';
import { typeLabel, typePluralLabel } from '../typeLabels';

describe('resource type labels', () => {
    test('translates a seeded slug to its literal name and plural', () => {
        expect(typeLabel({ slug: 'book', name: 'Book' })).toBe('Book');
        expect(typePluralLabel({ slug: 'book', name: 'Book' })).toBe('Books');
    });

    test('translates a multi-word seeded slug', () => {
        expect(typeLabel({ slug: 'event-recording', name: 'Event recording' })).toBe(
            'Event recording',
        );
        expect(typePluralLabel({ slug: 'event-recording', name: 'Event recording' })).toBe(
            'Event recordings',
        );
    });

    test('keeps the stored name for an editor-created slug', () => {
        expect(typeLabel({ slug: 'magazine', name: 'Magazine' })).toBe('Magazine');
        expect(typePluralLabel({ slug: 'magazine', name: 'Magazine' })).toBe('Magazine');
    });

    test('keeps whatever is known when the slug is missing', () => {
        expect(typeLabel({ name: 'Custom' })).toBe('Custom');
        expect(typePluralLabel({ name: 'Custom' })).toBe('Custom');
        expect(typeLabel({})).toBe('');
        expect(typePluralLabel({})).toBe('');
    });
});
