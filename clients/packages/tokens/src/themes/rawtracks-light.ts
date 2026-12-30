import type { Theme } from '../types';

/**
 * Light variant of the Rawtracks language (App Settings → Light).
 * Rawtracks language (Qode Interactive music theme, purchased licence):
 * pure black ground, one electric lime, Plus Jakarta Sans light headings,
 * Inter body (user decision 2026-11-20, was Heebo), square controls, tracked uppercase labels, hairline borders.
 * Mockups and rationale: design/rawtracks/.
 */
export const rawtracksLight: Theme = {
  name: 'rawtracks-light',
  label: 'Rawtracks Light',
  colorScheme: 'light',
  color: {
    bg: '#f2f2ef',
    surface: '#ffffff',
    surfaceRaised: '#e6e6e1',
    surfaceGlass: 'rgba(250,250,248,0.8)',
    surfaceBar: 'rgba(250,250,248,0.8)',
    border: 'rgba(0,0,0,0.08)',
    borderStrong: 'rgba(0,0,0,0.2)',
    fg: '#0b0b0b',
    fgMuted: '#575757',
    fgSubtle: '#767676',
    action: '#e7f400',
    actionFg: '#000000',
    accent: '#5a6100',
    accentSoft: 'rgba(170,180,0,0.18)',
    positive: '#086b33',
    negative: '#c21f3a',
    warning: '#8f5300',
    brand: '#e7f400',
    badge: '#d9202e',
    switchOn: '#34c759',
    focus: '#5a6100',
    overlay: 'rgba(0,0,0,0.35)',
    scrim: 'rgba(0,0,0,0.7)',
    onPhoto: '#ffffff',
    onMemberCard: '#000000',
    memberCardEdge: '#cbd700',
    qrInk: '#000000',
    qrPaper: '#ffffff',
  },
  gradient: {
    action: 'linear-gradient(#e7f400,#e7f400)',
    memberCard: 'linear-gradient(125deg,#eeff5c 0%,#e7f400 45%,#cbd700 100%)',
    backdrop:
      'radial-gradient(70% 38% at 80% 0%,color-mix(in srgb,var(--ch-color-action) 10%,transparent),transparent 70%)',
  },
  font: {
    display: "'Plus Jakarta Sans Variable','Plus Jakarta Sans',system-ui,sans-serif",
    body: "'Inter Variable','Inter',system-ui,sans-serif",
  },
  type: { displayWeight: '500', controlTransform: 'uppercase', controlTracking: '0.1em', controlWeight: '500' },
  // Apple's iOS shapes (user decision 2026-12-18): controls (buttons,
  // single-line fields, segmented controls, chips) are capsules; containers
  // (cards, sheets, lists) and multi-line text are rounded rectangles, nested
  // ones concentric. iOS draws these as continuous corners.
  radius: { sm: '10px', md: '14px', lg: '20px', xl: '28px', pill: '9999px', control: '9999px', round: '9999px', member: '28px' },
  shadow: {
    sm: '0 1px 2px rgba(0,0,0,0.06)',
    md: '0 12px 32px -14px rgba(0,0,0,0.18)',
    lg: '0 24px 60px -24px rgba(0,0,0,0.28)',
    // Follows the accent swatch (ThemeProvider overrides --ch-color-action).
    glow: '0 10px 28px -12px color-mix(in srgb,var(--ch-color-action) 45%,transparent)',
  },
  // lg: a photo turned into a soft colour wash (the profile card's backdrop).
  blur: { sm: '12px', md: '24px', lg: '64px' },
  motion: { fast: '120ms', base: '250ms', slow: '420ms', ease: 'ease-out' },
};
