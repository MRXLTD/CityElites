import { describe, expect, it } from 'vitest';
import { pageNumbers } from '../src/profile/pageNumbers';

describe('pages of past collaborations', () => {
  it('shows every number while there are few', () => {
    expect(pageNumbers(1, 2)).toEqual([1, 2]);
    expect(pageNumbers(2, 4)).toEqual([1, 2, 3, 4]);
  });
  it('leaves a gap only where numbers are missing', () => {
    expect(pageNumbers(5, 12)).toEqual([1, 0, 4, 5, 6, 0, 12]);
    expect(pageNumbers(4, 6)).toEqual([1, 2, 3, 4, 5, 6]);
  });
});
