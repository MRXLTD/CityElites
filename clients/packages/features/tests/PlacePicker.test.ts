import { describe, expect, it } from 'vitest';
import { togglePlace } from '../src/house/PlacePicker';

const own = [1, 2, 3];

describe('the locations of an invitation', () => {
  it('ticks All locations once every place is picked by hand', () => {
    expect(togglePlace(own, { all: false, ids: [1, 3] }, 2)).toEqual({ all: true, ids: [1, 3, 2] });
  });
  it('takes one out when All locations is on', () => {
    expect(togglePlace(own, { all: true, ids: own }, 2)).toEqual({ all: false, ids: [1, 3] });
  });
  it('turns every place on with All locations', () => {
    expect(togglePlace(own, { all: false, ids: [1] }, 'all')).toEqual({ all: true, ids: own });
  });
  it('keeps the last one', () => {
    const last = { all: false, ids: [2] };
    expect(togglePlace(own, last, 2)).toBe(last);
  });
});
