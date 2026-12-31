import { describe, expect, it } from 'vitest';
import { inOneOrder } from '../src/plans/order';

const plan = (included: string) => ({ features: ['a', 'b', 'c', 'd', 'e'].map((key) => ({ key, included: included.includes(key), limit: null, text: key })) });

describe('the features of the plans', () => {
  it('stand in one order, with what a plan leaves out at its foot', () => {
    const plans = inOneOrder([plan('bd'), plan('abd'), plan('abcde')]);
    const keys = plans.map((p) => p.features.map((f) => f.key).join(''));
    expect(new Set(keys)).toEqual(new Set(['bdace']));
    for (const p of plans) expect(p.features.map((f) => (f.included ? 1 : 0)).join('')).toMatch(/^1*0*$/);
  });
});
