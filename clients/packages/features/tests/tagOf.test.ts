import { expect, test, vi } from 'vitest';
import type { Invitation } from '../src/discover/queries';
import { mainFacts, tagOf } from '../src/discover/invitationTag';

// The map library wants a window, which no tag needs.
vi.mock('leaflet', () => ({ default: {} }));

const slot = { id: 1, starts_at: '2027-01-01T15:00:00Z', any_time: false, any_from: null, any_until: null, capacity: 4, remaining: 4, party_size_max: 1, instant_book: false };
const invitation = (more: object = {}) =>
  ({ slots: [slot], eligibility: { eligible: true, may_request: true }, created_at: '2026-01-01T00:00:00Z', ask: 'fresh', my_collaboration: null, rewards: [], ...more }) as unknown as Invitation;

test('every invitation that can be asked for has one tag, the most important first', () => {
  const full = { slots: [{ ...slot, remaining: 0, instant_book: true }], created_at: new Date().toISOString() };
  expect(tagOf(invitation())).toEqual({ tag: 'Available', tagState: 'accent' });
  expect(tagOf(invitation({ eligibility: null }))).toEqual({ tag: 'Available', tagState: 'accent' });
  expect(tagOf(invitation({ created_at: new Date().toISOString() })).tag).toBe('New');
  expect(tagOf(invitation({ slots: [{ ...slot, instant_book: true }] })).tag).toBe('Instant');
  expect(tagOf(invitation({ early: true })).tag).toBe('Early access');
  expect(tagOf(invitation(full))).toEqual({ tag: 'Waitlist', tagState: 'warning' });
  expect(tagOf(invitation({ ...full, slots: [...full.slots, slot] })).tag).toBe('New');
  expect(tagOf(invitation({ eligibility: { eligible: false, may_request: true } })).tag).toBe('By request');
  expect(tagOf(invitation({ eligibility: { eligible: false, may_request: false } })).tag).toBe('By invitation');
  // Theirs already: how it stands; asked again after a no, it is like any other.
  expect(tagOf(invitation({ ...full, ask: 'open', my_collaboration: { status: 'confirmed' } }))).toEqual({ tag: 'Confirmed', tagState: 'positive' });
  expect(tagOf(invitation({ ask: 'by_request', my_collaboration: { status: 'declined' } })).tag).toBe('Available');
  // Nothing to take yet.
  expect(tagOf(invitation({ opens_at: '2027-01-01T00:00:00Z' }))).toEqual({});
});

test('a full one no longer says so at the foot as well', () => {
  const texts = (remaining: number) => mainFacts(invitation({ slots: [{ ...slot, remaining }] })).map((f) => f.icon);
  expect(texts(0)).not.toContain('users');
  expect(texts(2)).toContain('users');
  expect(texts(4)).not.toContain('users');
});
