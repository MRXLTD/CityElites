import type { Theme } from '../types';

/** Light variant of the Members Club direction. */
export const clubLight: Theme = {
  name: 'club-light',
  label: 'Club Light',
  colorScheme: 'light',
  color: {
    bg: '#f4f3f0',
    surface: '#ffffff',
    surfaceRaised: '#eae8e3',
    surfaceGlass: 'rgba(255,255,255,0.78)',
    surfaceBar: 'rgba(255,255,255,0.78)',
    border: 'rgba(20,22,31,0.08)',
    borderStrong: 'rgba(20,22,31,0.16)',
    fg: '#14161f',
    fgMuted: '#5c5d69',
    fgSubtle: '#8a8b96',
    action: '#dcb870',
    actionFg: '#1c1405',
    accent: '#80601f',
    accentSoft: 'rgba(185,138,62,0.12)',
    positive: '#1f5fbf',
    negative: '#a8321f',
    warning: '#8a5610',
    brand: '#e7f400',
    badge: '#d9202e',
    switchOn: '#34c759',
    focus: '#80601f',
    overlay: 'rgba(20,22,31,0.45)',
    scrim: 'rgba(10,6,4,0.6)',
    onPhoto: '#ffffff',
    onMemberCard: '#15130c',
    memberCardEdge: '#d3def5',
    qrInk: '#000000',
    qrPaper: '#ffffff',
  },
  gradient: {
    action: 'linear-gradient(120deg,#f1deaf,#dcb870 55%,#c4954c)',
    memberCard:
      'radial-gradient(circle at var(--ch-shimmer-x,72%) var(--ch-shimmer-y,0%),rgba(255,255,255,0.85),transparent 42%),linear-gradient(125deg,#fbf3df 0%,#ecdcb2 24%,#d3def5 48%,#eceef4 68%,#f3dfc2 100%)',
    backdrop:
      'radial-gradient(70% 34% at 92% 0%,rgba(224,190,120,0.34),transparent 72%),radial-gradient(60% 28% at 0% 6%,rgba(150,185,255,0.2),transparent 72%)',
  },
  font: {
    display: "'Plus Jakarta Sans Variable','Plus Jakarta Sans',system-ui,sans-serif",
    body: "'Plus Jakarta Sans Variable','Plus Jakarta Sans',system-ui,sans-serif",
  },
  type: { displayWeight: '800', controlTransform: 'none', controlTracking: '0', controlWeight: '600' },
  radius: { sm: '10px', md: '16px', lg: '24px', xl: '32px', pill: '9999px', control: '9999px', round: '9999px', member: '32px' },
  shadow: {
    sm: '0 1px 2px rgba(20,22,40,0.05),0 16px 36px -20px rgba(30,30,60,0.24)',
    md: '0 20px 40px -22px rgba(30,30,60,0.3)',
    lg: '0 44px 80px -40px rgba(60,50,30,0.42)',
    glow: '0 12px 26px -14px rgba(196,149,76,0.7)',
  },
  // lg: a photo turned into a soft colour wash (the profile card's backdrop).
  blur: { sm: '12px', md: '24px', lg: '64px' },
  motion: { fast: '120ms', base: '220ms', slow: '420ms', ease: 'cubic-bezier(0.2,0.7,0.2,1)' },
};
