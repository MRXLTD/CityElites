import { describe, expect, it } from 'vitest';
import { isoToTyped, typeDate, typedToIso } from '../src/typedDate';

describe('a typed date', () => {
  it('gets its slashes as it is typed, and gives them back', () => {
    expect(['2', '26', '261', '2612', '26122', '26122026', '261220267'].map(typeDate)).toEqual(['2', '26', '26/1', '26/12', '26/12/2', '26/12/2026', '26/12/2026']);
    expect(typeDate('26/')).toBe('26/');
    expect(typeDate('5/1/2027')).toBe('05/01/2027');
    expect(typeDate('1996-04-12')).toBe('12/04/1996');
  });
  it('is a day only when it is whole and in the calendar', () => {
    expect(typedToIso('26/12/2026')).toBe('2026-12-26');
    expect(typedToIso('29/02/2028')).toBe('2028-02-29');
    for (const no of ['', '26/12', '31/02/2026', '12/31/2026', '00/01/2026']) expect(typedToIso(no)).toBe('');
    expect(isoToTyped('2026-12-26')).toBe('26/12/2026');
    expect(isoToTyped('')).toBe('');
  });
});
