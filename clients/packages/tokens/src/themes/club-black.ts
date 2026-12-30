import type { Theme } from '../types';

/** Black Members Club: the current design direction. Not final. */
export const clubBlack: Theme = {
  name: 'club-black',
  label: 'Club Black',
  colorScheme: 'dark',
  color: {
    bg: '#050506',
    surface: 'rgba(255,255,255,0.065)',
    surfaceRaised: 'rgba(255,255,255,0.12)',
    surfaceGlass: 'rgba(22,22,26,0.7)',
    surfaceBar: 'rgba(22,22,26,0.7)',
    border: 'rgba(255,255,255,0.10)',
    borderStrong: 'rgba(255,255,255,0.20)',
    fg: '#f6f5f1',
    fgMuted: '#a2a2aa',
    fgSubtle: '#7d7d88',
    action: '#dcb76f',
    actionFg: '#1a1306',
    accent: '#ecd29b',
    accentSoft: 'rgba(224,189,124,0.16)',
    positive: '#8ec5ff',
    negative: '#ef8070',
    warning: '#e8a850',
    brand: '#e7f400',
    badge: '#d9202e',
    switchOn: '#30d158',
    focus: '#ecd29b',
    overlay: 'rgba(0,0,0,0.58)',
    scrim: 'rgba(10,6,4,0.72)',
    onPhoto: '#ffffff',
    onMemberCard: '#15130c',
    memberCardEdge: '#d3def5',
    qrInk: '#000000',
    qrPaper: '#ffffff',
  },
  gradient: {
    action: 'linear-gradient(120deg,#f6e6bc,#dcb76f 55%,#bb8b3e)',
    memberCard:
      'radial-gradient(circle at var(--ch-shimmer-x,72%) var(--ch-shimmer-y,0%),rgba(255,255,255,0.85),transparent 42%),linear-gradient(125deg,#fbf3df 0%,#ecdcb2 24%,#d3def5 48%,#eceef4 68%,#f3dfc2 100%)',
    backdrop:
      'radial-gradient(80% 40% at 96% 0%,rgba(255,160,60,0.42),transparent 70%),radial-gradient(70% 36% at 0% 10%,rgba(40,90,255,0.4),transparent 70%),radial-gradient(90% 30% at 50% 108%,rgba(70,190,255,0.22),transparent 70%)',
  },
  font: {
    display: "'Plus Jakarta Sans Variable','Plus Jakarta Sans',system-ui,sans-serif",
    body: "'Plus Jakarta Sans Variable','Plus Jakarta Sans',system-ui,sans-serif",
  },
  type: { displayWeight: '800', controlTransform: 'none', controlTracking: '0', controlWeight: '600' },
  radius: { sm: '10px', md: '16px', lg: '24px', xl: '32px', pill: '9999px', control: '9999px', round: '9999px', member: '32px' },
  shadow: {
    sm: '0 1px 2px rgba(0,0,0,0.5),0 14px 34px -18px rgba(0,0,0,0.8)',
    md: '0 20px 40px -20px rgba(0,0,0,0.7)',
    lg: '0 44px 100px -36px rgba(255,150,60,0.35)',
    glow: '0 12px 26px -14px rgba(217,183,121,0.8)',
  },
  // lg: a photo turned into a soft colour wash (the profile card's backdrop).
  blur: { sm: '12px', md: '24px', lg: '64px' },
  motion: { fast: '120ms', base: '220ms', slow: '420ms', ease: 'cubic-bezier(0.2,0.7,0.2,1)' },
};
