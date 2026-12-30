import { describe, expect, it } from 'vitest';
import { collaborationsLine, countLine, datesLine, figure, formatMonth, nextDay, isCardNumber, replyShort, shortCount } from '../src/format';

describe('datesLine (when an invitation takes place)', () => {
  const now = Date.parse('2026-12-30T10:00:00Z');
  const past = { starts_at: '2026-12-01T19:00:00Z' };
  const one = { starts_at: '2027-01-05T19:00:00Z' };
  const two = { starts_at: '2027-01-09T19:00:00Z' };
  it('says its one date still ahead', () => expect(datesLine([past, one], true, now)).toBe('05.01.2027'));
  it('counts several', () => expect(datesLine([two, one], false, now)).toBe('2 dates from 05.01.2027'));
  it('says the next one alone on a narrow card', () => expect(datesLine([two, one], true, now)).toBe('05.01.2027'));
  it('says nothing when all are over', () => expect(datesLine([past], true, now)).toBeNull());
});

describe('shortCount (follower counts, one decimal rounded half up)', () => {
  it.each([
    [0, '<1K'],
    [945, '<1K'],
    [949, '<1K'],
    [950, '1K'],
    [1_000, '1K'],
    [1_049, '1K'],
    [1_050, '1.1K'],
    [1_949, '1.9K'],
    [1_950, '2K'],
    [4_136, '4.1K'],
    [9_949, '9.9K'],
    [9_950, '10K'],
    [11_550, '11.6K'],
    [19_880, '19.9K'],
    [89_677, '89.7K'],
    [999_949, '999.9K'],
    [999_950, '1M'],
    [15_900_811, '15.9M'],
    [267_132_354, '267.1M'],
    [999_950_000, '1B'],
  ])('%i → %s', (n, out) => {
    expect(shortCount(n)).toBe(out);
  });
});

describe('replyShort', () => {
  it('gives a short upper bound', () => {
    expect([null, 20, 90, 300, 2000, 5000, 25000, 40000].map((m) => replyShort(m))).toEqual([
      'Not yet',
      '<1 hour',
      '<2 hours',
      '<1 day',
      '<3 days',
      '<1 week',
      '<3 weeks',
      '3 weeks+',
    ]);
  });
});

describe('isCardNumber (mirrors User::isCardNumber)', () => {
  it.each(['12123451', '1212 3451', '33330002', '77881233', '90909094'])('accepts %s', (n) => expect(isCardNumber(n)).toBe(true));
  it.each(['12123452', '1234 5678', '02123451', '1212345', '121234510', 'abcd1234'])('refuses %s', (n) => expect(isCardNumber(n)).toBe(false));
});

describe('formatMonth (Member since)', () => {
  it('is a short month and the year', () => expect([formatMonth('2026-08-14T12:00:00Z'), formatMonth('2026-09-14T12:00:00Z')]).toEqual(['Aug 2026', 'Sep 2026']));
});

describe('nextDay', () => {
  const now = Date.parse('2026-12-23T12:00:00Z');
  it('skips dates that have passed, whatever their order', () => {
    const slots = [{ starts_at: '2027-01-08T19:00:00+00:00' }, { starts_at: '2026-12-20T19:00:00+00:00' }, { starts_at: '2026-12-28T12:00:00+00:00' }];
    expect(nextDay(slots, now)).toBe('28.12.2026');
  });
  it('reads an any-time day in UTC and answers null when nothing is ahead', () => {
    expect(nextDay([{ starts_at: '2026-12-24T23:59:00+00:00', any_time: true }], now)).toBe('24.12.2026');
    expect(nextDay([{ starts_at: '2026-12-20T19:00:00+00:00' }], now)).toBeNull();
  });
});

describe('counts are always digits', () => {
  it('never spells a number out', () => {
    expect(figure(3)).toBe('3');
    expect(figure(1_200)).toBe('1,200');
    expect(collaborationsLine(0)).toBe('Collaborations to come');
    expect(collaborationsLine(1)).toBe('1 collaboration');
    expect(collaborationsLine(9)).toBe('9 collaborations');
    expect(countLine(1, 'invitations.requestsCountOne', 'invitations.requestsCount')).toBe('1 request');
    expect(countLine(3, 'invitations.requestsCountOne', 'invitations.requestsCount')).toBe('3 requests');
  });
});
