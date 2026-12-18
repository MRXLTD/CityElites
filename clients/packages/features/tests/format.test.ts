import { describe, expect, it } from 'vitest';
import { replyShort, shortCount } from '../src/format';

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
