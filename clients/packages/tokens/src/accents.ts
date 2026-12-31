/**
 * Accent swatches (App Settings → Accent colour). Each swatch overrides the
 * theme's action/accent tokens at runtime. `fill` is a button or selected
 * background with `onFill` text; `text` is the accent used as text/icons on
 * the ground, one per colour scheme so it stays readable (tested). On black it is the fill itself,
 * never a paler one (user decision 2026-12-30). Lime words cannot be read
 * on white: they are black there, never olive (user decision 2026-12-30), and what is not a
 * word (an edge, a dot, the logo's crown) takes the fill.
 */
export interface Accent {
  name: string;
  label: string;
  /** The swatch shown in settings. */
  swatch: string;
  dark: { fill: string; onFill: string; text: string; soft: string };
  light: { fill: string; onFill: string; text: string; soft: string };
}

const a = (name: string, label: string, swatch: string, dark: Accent['dark'], light: Accent['light']): Accent => ({ name, label, swatch, dark, light });

export const accents: readonly Accent[] = [
  a('lime', 'Lime', '#e7f400', { fill: '#e7f400', onFill: '#000000', text: '#e7f400', soft: 'rgba(231,244,0,0.14)' }, { fill: '#e7f400', onFill: '#000000', text: '#0b0b0b', soft: 'rgba(231,244,0,0.42)' }),
  a('blue', 'Blue', '#0a84ff', { fill: '#0a84ff', onFill: '#000000', text: '#0a84ff', soft: 'rgba(10,132,255,0.18)' }, { fill: '#0062d1', onFill: '#ffffff', text: '#0058bd', soft: 'rgba(0,122,255,0.14)' }),
  a('purple', 'Purple', '#bf5af2', { fill: '#bf5af2', onFill: '#000000', text: '#bf5af2', soft: 'rgba(191,90,242,0.18)' }, { fill: '#8e32c4', onFill: '#ffffff', text: '#7f2bb0', soft: 'rgba(175,82,222,0.14)' }),
  a('pink', 'Pink', '#ff375f', { fill: '#ff375f', onFill: '#000000', text: '#ff375f', soft: 'rgba(255,55,95,0.18)' }, { fill: '#c8103a', onFill: '#ffffff', text: '#b80f35', soft: 'rgba(255,45,85,0.14)' }),
  a('red', 'Red', '#ff453a', { fill: '#ff453a', onFill: '#000000', text: '#ff453a', soft: 'rgba(255,69,58,0.18)' }, { fill: '#c4231a', onFill: '#ffffff', text: '#b31f17', soft: 'rgba(255,59,48,0.14)' }),
  a('orange', 'Orange', '#ff9f0a', { fill: '#ff9f0a', onFill: '#000000', text: '#ff9f0a', soft: 'rgba(255,159,10,0.18)' }, { fill: '#ff9500', onFill: '#000000', text: '#9a5600', soft: 'rgba(255,149,0,0.16)' }),
  a('yellow', 'Yellow', '#ffd60a', { fill: '#ffd60a', onFill: '#000000', text: '#ffd60a', soft: 'rgba(255,214,10,0.16)' }, { fill: '#ffcc00', onFill: '#000000', text: '#7a6000', soft: 'rgba(255,204,0,0.18)' }),
  a('green', 'Green', '#30d158', { fill: '#30d158', onFill: '#000000', text: '#30d158', soft: 'rgba(48,209,88,0.16)' }, { fill: '#1f9e40', onFill: '#000000', text: '#16732f', soft: 'rgba(52,199,89,0.16)' }),
  a('teal', 'Teal', '#64d2ff', { fill: '#64d2ff', onFill: '#000000', text: '#64d2ff', soft: 'rgba(100,210,255,0.16)' }, { fill: '#4fb8e8', onFill: '#000000', text: '#006a94', soft: 'rgba(90,200,250,0.18)' }),
  a('indigo', 'Indigo', '#5e5ce6', { fill: '#7d7aff', onFill: '#000000', text: '#7d7aff', soft: 'rgba(94,92,230,0.2)' }, { fill: '#4b49c9', onFill: '#ffffff', text: '#4442b8', soft: 'rgba(88,86,214,0.14)' }),
  // The user's choice of six, 2026-12-31: twelve, two full rows on a phone.
  a('champagne', 'Champagne', '#e3c598', { fill: '#e3c598', onFill: '#000000', text: '#e3c598', soft: 'rgba(227,197,152,0.16)' }, { fill: '#d2ab70', onFill: '#000000', text: '#735219', soft: 'rgba(210,171,112,0.22)' }),
  a('gray', 'Graphite', '#8e8e93', { fill: '#aeaeb2', onFill: '#000000', text: '#aeaeb2', soft: 'rgba(142,142,147,0.2)' }, { fill: '#5c5c60', onFill: '#ffffff', text: '#545458', soft: 'rgba(142,142,147,0.18)' }),
];

export const defaultAccent = accents[0]!;
