import { expect, it } from '@jest/globals';
import { renderToStaticMarkup } from 'react-dom/server';
import KeptBadge from '../KeptBadge';
import { readKeptWork, type KeptWork } from '../../utils/keptWork';

const said = (kept: Partial<KeptWork>) => {
    const host = document.createElement('div');
    host.innerHTML = renderToStaticMarkup(
        <KeptBadge kept={{ mine: true, people: 0, link: false, from: '', ...kept }} />,
    );
    return host.textContent;
};

it('says who sees a private work', () => {
    expect(said({})).toBe('Only you');
    expect(said({ people: 1 })).toBe('You and 1 person');
    expect(said({ people: 3 })).toBe('You and 3 people');
    expect(said({ link: true })).toBe('Only you, and whoever has the link');
    expect(said({ mine: false, from: 'Anna' })).toBe('From Anna');
    expect(said({ mine: false })).toBe('Shared with you');
});

it('says nothing where the server does not, and refuses what it cannot understand', () => {
    expect(readKeptWork(undefined)).toBeNull();
    expect(readKeptWork({ mine: false, people: 0, link: false, from: 'Anna' })).toEqual({
        mine: false,
        people: 0,
        link: false,
        from: 'Anna',
    });
    expect(() => readKeptWork({ mine: true, people: -1, link: false })).toThrow();
    expect(() => readKeptWork({ mine: 'yes', people: 0, link: false })).toThrow();
});
