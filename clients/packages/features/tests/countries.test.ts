import { describe, expect, it } from 'vitest';
import { COUNTRIES, joinPhone, splitPhone } from '../src/account/countries';

const by = (iso: string) => COUNTRIES.find((c) => c.iso === iso)!;

describe('phone numbers with a country', () => {
  it('knows every country once, with a name', () => {
    expect(new Set(COUNTRIES.map((c) => c.iso)).size).toBe(COUNTRIES.length);
    expect(COUNTRIES.every((c) => /^\d{1,4}$/.test(c.dial) && c.name.length > 2)).toBe(true);
    expect([by('LV').dial, by('GB').dial, by('UA').dial]).toEqual(['371', '44', '380']);
  });
  it('takes a saved number apart and puts it together again', () => {
    for (const phone of ['+37120001234', '+447700900123', '+12025550123', '+18095550123', '+380441234567']) {
      const { country, rest } = splitPhone(phone);
      expect(joinPhone(country!, rest)).toBe(phone);
    }
    expect(splitPhone('+37120001234').country?.iso).toBe('LV');
    expect(splitPhone('+447700900123', 'JE').country?.iso).toBe('JE');
  });
  it('leaves out what is not dialled, and saves nothing without a number', () => {
    expect(joinPhone(by('GB'), '07700 900 123')).toBe('+447700900123');
    expect(joinPhone(by('IT'), '06 1234567')).toBe('+39061234567');
    expect(joinPhone(by('LV'), ' ')).toBe('');
    expect(splitPhone('20001234')).toEqual({ country: null, rest: '20001234' });
  });
});
