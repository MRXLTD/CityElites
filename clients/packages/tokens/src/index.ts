import { clubBlack } from './themes/club-black';
import { clubLight } from './themes/club-light';
import { studio } from './themes/studio';
import type { Theme } from './types';

export * from './types';
export { clubBlack, clubLight, studio };

/** Every theme the app can load. The first one is the default. */
export const themes: readonly Theme[] = [clubBlack, clubLight, studio];
export const defaultTheme = clubBlack;
export type ThemeName = (typeof themes)[number]['name'];

export const kebab = (s: string): string => s.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase();
