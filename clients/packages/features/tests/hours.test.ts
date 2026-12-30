import { describe, expect, it } from 'vitest';
import { hoursNotices, hoursOn, placesNotices, usualHours, type Week } from '../src/house/hours';

const week = (opens: string, closes: string, closed: number[] = []): Week =>
  [1, 2, 3, 4, 5, 6, 7].map((day) => (closed.includes(day) ? { day, opens: null, closes: null } : { day, opens, closes }));
// 05.01.2027 is a Tuesday, 04.01.2027 a Monday.
const TUESDAY = '2027-01-05';
const MONDAY = '2027-01-04';

describe('any time between two hours', () => {
  const brand = week('10:00', '18:00', [1]);
  it('begins with the opening hours of the chosen day', () => {
    expect(hoursOn(brand, TUESDAY)).toEqual({ from: '10:00', until: '18:00' });
    expect(hoursOn(brand, MONDAY)).toBeNull();
    expect(usualHours([], brand, TUESDAY)).toEqual({ from: '10:00', until: '18:00' });
    expect(usualHours([{ label: 'A', hours: week('12:00', '20:00') }], brand, TUESDAY)).toEqual({ from: '12:00', until: '20:00' });
    expect(usualHours([], null, TUESDAY)).toBeUndefined();
  });
  it('says so when a chosen place has other hours, or is closed', () => {
    const range = { from: '10:00', until: '18:00' };
    expect(hoursNotices([{ label: 'A', hours: brand }], brand, TUESDAY, range)).toEqual([]);
    expect(hoursNotices([{ label: 'A', hours: brand }, { label: 'B', hours: week('12:00', '20:00') }], brand, TUESDAY, range)).toEqual(['B is open 12:00 – 20:00 that day.']);
    expect(hoursNotices([{ label: 'A', hours: brand }], brand, MONDAY, range)).toEqual(['A is closed that day.']);
  });
  it('says it once for each place and its hours, with the dates', () => {
    const range = { from: '10:00', until: '18:00' };
    const other = [{ label: 'B', hours: week('12:00', '20:00', [1]) }];
    expect(placesNotices(other, brand, [{ day: TUESDAY, range }, { day: '2027-01-06', range }, { day: MONDAY, range }])).toEqual(['B is open 12:00 – 20:00 on 05.01.2027, 06.01.2027.', 'B is closed on 04.01.2027.']);
    expect(placesNotices([{ label: 'A', hours: brand }], brand, [{ day: TUESDAY, range }])).toEqual([]);
  });
  it('knows that a bar closes after midnight', () => {
    const bar = [{ label: 'Bar', hours: week('18:00', '02:00') }];
    expect(hoursNotices(bar, week('18:00', '02:00'), TUESDAY, null, '23:30')).toEqual([]);
    expect(hoursNotices(bar, week('18:00', '02:00'), TUESDAY, null, '15:00')).toHaveLength(1);
    expect(hoursNotices(bar, week('18:00', '02:00'), TUESDAY, { from: '20:00', until: '01:00' })).toEqual([]);
  });
});
