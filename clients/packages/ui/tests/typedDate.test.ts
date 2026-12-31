import { describe, expect, it } from 'vitest';
import { isoToTyped, monthDays, monthOn, typeDate, typeTime, typedToIso, typedToTime, wholeTime } from '../src/typedDate';

describe('a typed date', () => {
  it('gets its dots as it is typed, and gives them back', () => {
    expect(['2', '26', '261', '2612', '26122', '26122026', '261220267'].map(typeDate)).toEqual(['2', '26', '26.1', '26.12', '26.12.2', '26.12.2026', '26.12.2026']);
    expect(typeDate('26/')).toBe('26.');
    expect(typeDate('5/1/2027')).toBe('05.01.2027');
    expect(typeDate('1996-04-12')).toBe('12.04.1996');
  });
  it('is a day only when it is whole and in the calendar', () => {
    expect(typedToIso('26.12.2026')).toBe('2026-12-26');
    expect(typedToIso('29.02.2028')).toBe('2028-02-29');
    for (const no of ['', '26.12', '31.02.2026', '12.31.2026', '00.01.2026']) expect(typedToIso(no)).toBe('');
    expect(isoToTyped('2026-12-26')).toBe('26.12.2026');
    expect(isoToTyped('')).toBe('');
  });
});

describe('a typed time', () => {
  it('gets its colon as it is typed, and gives it back', () => {
    expect(['1', '18', '183', '1830', '18301', '9', '930', '9:', '9.30', '18:'].map(typeTime)).toEqual(['1', '18', '18:3', '18:30', '18:30', '09', '09:30', '09:', '09:30', '18:']);
    expect(['18:30', '00:00', '24:00', '18:60', '18:3', ''].map(typedToTime)).toEqual(['18:30', '00:00', '', '', '', '']);
    expect(['18', '18:', '18:30', '25', '18:3'].map(wholeTime)).toEqual(['18:00', '18:00', '18:30', '25', '18:3']);
  });
});

describe('the calendar', () => {
  it('begins its weeks on Monday and knows how long a month is', () => {
    // 1 December 2026 is a Tuesday, 1 February 2027 a Monday.
    expect(monthDays('2026-12').slice(0, 2)).toEqual([null, '2026-12-01']);
    expect(monthDays('2027-02')).toHaveLength(28);
    expect(monthDays('2028-02').at(-1)).toBe('2028-02-29');
    expect([monthOn('2026-12', 1), monthOn('2027-01', -1)]).toEqual(['2027-01', '2026-12']);
  });
});
