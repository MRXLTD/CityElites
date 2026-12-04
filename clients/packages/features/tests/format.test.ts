import { describe, expect, it } from 'vitest';
import { shortCount } from '../src/format';

describe('shortCount (follower counts on profiles)', () => {
  it.each([
    [0, '<1K'],
    [999, '<1K'],
    [1_000, '<2K'],
    [1_999, '<2K'],
    [2_000, '2K'],
    [2_099, '2K'],
    [2_100, '2.1K'],
    [4_136, '4.1K'],
    [19_880, '19.8K'],
    [89_677, '89.6K'],
    [999_999, '999.9K'],
    [1_000_000, '1M'],
    [15_900_811, '15.9M'],
    [267_132_354, '267.1M'],
    [1_500_000_000, '1.5B'],
  ])('%i → %s', (n, out) => {
    expect(shortCount(n)).toBe(out);
  });
});
