/**
 * The only place visual values are allowed to exist.
 * Every theme must define every key below. Names are semantic (what a value
 * is FOR), never literal (what it looks like): `action`, not `gold`.
 */
export const COLOR_KEYS = [
  'bg', // app ground
  'surface', // cards and fields
  'surfaceRaised', // pressed, selected, segmented track
  'surfaceGlass', // translucent chrome: toasts, glass cards, tags
  'surfaceBar', // sticky menus: top bar, tab bar, rail, sidebar
  'border',
  'borderStrong',
  'fg', // primary text
  'fgMuted', // secondary text
  'fgSubtle', // placeholders, disabled
  'action', // the one colour for the next step
  'actionFg', // text on `action`
  'accent', // accent used as text or an icon on `bg`
  'accentSoft', // tinted accent background
  'positive',
  'negative',
  'warning',
  'brand', // our own lime, whatever accent a member chose (the New tag)
  'badge', // how many wait, on a menu item; its digits are `onPhoto`
  'switchOn', // a switch that is on: the system's green, never the accent
  'focus', // keyboard focus ring
  'overlay', // behind sheets
  'scrim', // gradient base under text on photos
  'onPhoto', // text on photos and scrims
  'onMemberCard', // text on the member card
  'memberCardEdge', // darkest part of the member card, for contrast checks
  'qrInk', // QR codes must scan: fixed dark on light in every theme
  'qrPaper',
] as const;

export const GRADIENT_KEYS = ['action', 'memberCard', 'backdrop'] as const;
export const RADIUS_KEYS = ['sm', 'md', 'lg', 'xl', 'pill', 'control', 'round', 'member'] as const; // control: buttons, chips, tags, nav items; round: circles (icon buttons, dots), round even when pills are square; member: the member card, rounded like a real card even when everything else is square
export const SHADOW_KEYS = ['sm', 'md', 'lg', 'glow'] as const;
export const BLUR_KEYS = ['sm', 'md', 'lg'] as const;

export type ColorKey = (typeof COLOR_KEYS)[number];
export type GradientKey = (typeof GRADIENT_KEYS)[number];
export type RadiusKey = (typeof RADIUS_KEYS)[number];
export type ShadowKey = (typeof SHADOW_KEYS)[number];
export type BlurKey = (typeof BLUR_KEYS)[number];

export interface Theme {
  /** Value of the `data-theme` attribute. */
  name: string;
  /** Shown in the theme switcher. */
  label: string;
  colorScheme: 'light' | 'dark';
  color: Record<ColorKey, string>;
  gradient: Record<GradientKey, string>;
  font: { display: string; body: string };
  radius: Record<RadiusKey, string>;
  /** Typographic character of headings and controls. */
  type: { displayWeight: string; controlTransform: string; controlTracking: string; controlWeight: string };
  shadow: Record<ShadowKey, string>;
  blur: Record<BlurKey, string>;
  motion: { fast: string; base: string; slow: string; ease: string };
}
