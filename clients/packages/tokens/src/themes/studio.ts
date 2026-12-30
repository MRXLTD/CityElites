import type { Theme } from '../types';

/**
 * Proof theme. It looks nothing like the Members Club on purpose: sharper
 * corners, a serif display face, solid surfaces and a blue action colour.
 * If the whole app restyles from this file alone, the skeleton is modular.
 * Not for shipping.
 */
export const studio: Theme = {
  name: 'studio',
  label: 'Studio (proof)',
  colorScheme: 'dark',
  color: {
    bg: '#0b1220',
    surface: '#131c2e',
    surfaceRaised: '#1d2940',
    surfaceGlass: '#131c2e',
    surfaceBar: '#131c2e',
    border: '#24324b',
    borderStrong: '#35476a',
    fg: '#eef2fa',
    fgMuted: '#9fb0cc',
    fgSubtle: '#8090ae',
    action: '#6f9bff',
    actionFg: '#06101f',
    accent: '#9dbaff',
    accentSoft: 'rgba(111,155,255,0.16)',
    positive: '#6fd3a8',
    negative: '#ff8a8a',
    warning: '#f0b45a',
    brand: '#e7f400',
    badge: '#d9202e',
    switchOn: '#30d158',
    focus: '#9dbaff',
    overlay: 'rgba(3,8,16,0.7)',
    scrim: 'rgba(3,8,16,0.7)',
    onPhoto: '#ffffff',
    onMemberCard: '#0b1220',
    memberCardEdge: '#9dbaff',
    qrInk: '#000000',
    qrPaper: '#ffffff',
  },
  gradient: {
    action: 'linear-gradient(180deg,#6f9bff,#6f9bff)',
    memberCard: 'linear-gradient(135deg,#dfe8fb,#9dbaff)',
    backdrop: 'none',
  },
  font: {
    display: "Georgia,'Times New Roman',serif",
    body: "system-ui,-apple-system,'Segoe UI',Roboto,sans-serif",
  },
  type: { displayWeight: '800', controlTransform: 'none', controlTracking: '0', controlWeight: '600' },
  radius: { sm: '2px', md: '4px', lg: '6px', xl: '8px', pill: '4px', control: '4px', round: '4px', member: '8px' },
  shadow: { sm: 'none', md: 'none', lg: 'none', glow: 'none' },
  blur: { sm: '0px', md: '0px', lg: '0px' },
  motion: { fast: '80ms', base: '140ms', slow: '240ms', ease: 'linear' },
};
