import { describe, expect, it } from 'vitest';
import { groupBookings } from '../src/bookings/groups';

const now = Date.parse('2026-12-30T10:00:00Z');
const at = (starts_at: string, any_time = false) => ({ status: 'confirmed', slot: { starts_at, any_time } });
const heads = (list: ReturnType<typeof groupBookings>) => list.map((g) => [g.title, g.note, g.items.length]);

describe('groupBookings', () => {
  it('puts what is ahead under its days, an any-time day read in UTC', () => {
    const list = [at('2026-12-30T12:00:00Z'), at('2026-12-31T12:00:00Z'), at('2026-12-31T23:59:00Z', true), at('2027-01-05T12:00:00Z')];
    expect(heads(groupBookings(list, 'upcoming', false, now))).toEqual([['Today', '30.12.2026', 1], ['Tomorrow', '31.12.2026', 2], ['05.01.2027', undefined, 1]]);
  });
  it('has no headings while there is one day only', () => {
    expect(heads(groupBookings([at('2026-12-31T12:00:00Z'), at('2026-12-31T13:00:00Z')], 'upcoming', false, now))).toEqual([[undefined, undefined, 2]]);
  });
  it('says how it stands with what is going on, also when there is one kind only', () => {
    const list = ['happening', 'delivery', 'delivery', 'completed'].map((stage) => ({ status: 'checked_in', stage }));
    expect(heads(groupBookings(list, 'now')).map(([title, , n]) => [title, n])).toEqual([['Happening now', 1], ['In delivery', 2], ['Completed', 1]]);
    expect(heads(groupBookings(list.slice(0, 1), 'now'))).toEqual([['Happening now', undefined, 1]]);
  });
  it('puts requests under Incoming and Sent, as each side sees them', () => {
    const list = [{ status: 'requested', initiated_by: 'influencer' }, { status: 'requested', initiated_by: 'brand' }];
    expect(groupBookings(list, 'requests', true).map((g) => [g.title, g.items[0]?.initiated_by])).toEqual([['Incoming', 'influencer'], ['Sent', 'brand']]);
    expect(groupBookings(list, 'requests', false).map((g) => [g.title, g.items[0]?.initiated_by])).toEqual([['Incoming', 'brand'], ['Sent', 'influencer']]);
  });
  it('puts what is over under how it ended, in the server’s order', () => {
    const list = ['completed', 'completed', 'no_show', 'cancelled'].map((status) => ({ status }));
    expect(heads(groupBookings(list, 'past', true, now)).map(([title, , n]) => [title, n])).toEqual([['Completed', 2], ['No-show', 1], ['Cancelled', 1]]);
  });
  it('leaves the other lists as they are, and an empty one empty', () => {
    expect(groupBookings([{ status: 'requested' }, { status: 'waitlisted' }], 'requests')).toHaveLength(1);
    expect(groupBookings([], 'past')).toEqual([]);
  });
});
