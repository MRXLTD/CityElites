import type { Theme } from '../types';

/**
 * Rawtracks language (Qode Interactive music theme, purchased licence):
  * pure black ground, one electric lime, Plus Jakarta Sans medium headings,
 * Inter body (user decision 2026-11-20, was Heebo), square controls, tracked uppercase labels, hairline borders.
 * Mockups and rationale: design/rawtracks/.
 */
export const rawtracks: Theme = {
  name: 'rawtracks',
  label: 'Rawtracks',
  colorScheme: 'dark',
  color: {
    bg: '#000000',
    surface: '#161616',
    surfaceRaised: '#262626',
    surfaceGlass: 'rgba(28,28,28,0.78)',
    surfaceBar: '#00000080', // black glass, not grey (user decision 2026-11-23)
    border: 'rgba(255,255,255,0.09)',
    borderStrong: 'rgba(255,255,255,0.22)',
    fg: '#f5f5f5',
    fgMuted: '#b4b4b4',
    fgSubtle: '#8a8a8a',
    action: '#e7f400',
    actionFg: '#000000',
    accent: '#e7f400',
    accentSoft: 'rgba(231,244,0,0.14)',
    positive: '#7ee8a4',
    negative: '#ff5d73',
    warning: '#ffb23f',
    brand: '#e7f400',
    badge: '#d9202e',
    switchOn: '#30d158',
    focus: '#e7f400',
    overlay: 'rgba(0,0,0,0.72)',
    scrim: 'rgba(0,0,0,0.78)',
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
      'radial-gradient(70% 38% at 80% 0%,rgba(255,255,255,0.08),transparent 70%),radial-gradient(85% 42% at 0% 100%,color-mix(in srgb,var(--ch-color-action) 26%,transparent),transparent 70%)',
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
    sm: '0 1px 2px rgba(0,0,0,0.6)',
    md: '0 12px 32px -12px rgba(0,0,0,0.8)',
    lg: '0 24px 60px -20px rgba(0,0,0,0.9)',
    // Follows the accent swatch (ThemeProvider overrides --ch-color-action).
    glow: '0 10px 28px -12px color-mix(in srgb,var(--ch-color-action) 45%,transparent)',
  },
  // lg: a photo turned into a soft colour wash (the profile card's backdrop).
  blur: { sm: '12px', md: '24px', lg: '64px' },
  motion: { fast: '120ms', base: '250ms', slow: '420ms', ease: 'ease-out' },
};
