import { clubBlack } from './themes/club-black';
import { clubLight } from './themes/club-light';
import { rawtracks } from './themes/rawtracks';
import { rawtracksLight } from './themes/rawtracks-light';
import { studio } from './themes/studio';
import type { Theme } from './types';

export * from './types';
export { clubBlack, clubLight, rawtracks, rawtracksLight, studio };
export * from './accents';
export * from './cardFinishes';

/** Every theme the app can load. The first one is the default. */
export const themes: readonly Theme[] = [rawtracks, rawtracksLight, clubBlack, clubLight, studio];
export const defaultTheme = rawtracks;
export type ThemeName = (typeof themes)[number]['name'];

export const kebab = (s: string): string => s.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase();
