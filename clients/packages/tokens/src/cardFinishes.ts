/**
 * Member card finishes (App Settings → Member card). Each one replaces the
 * card's gradient, ink (text, badge) and edge (badge text) on that card only.
 * Every colour stop of the gradient is tested against the ink.
 */
export interface CardFinish {
  name: string;
  label: string;
  background: string;
  ink: string;
  /** Text on an ink-coloured chip (the tier badge). */
  edge: string;
}

export const cardFinishes: readonly CardFinish[] = [
  { name: 'lime', label: 'Lime', background: 'linear-gradient(125deg,#f8ff5c 0%,#f1fc00 45%,#d4de00 100%)', ink: '#000000', edge: '#d4de00' },
  { name: 'noir', label: 'Noir', background: 'linear-gradient(135deg,#2b2b2b 0%,#111111 50%,#000000 100%)', ink: '#f1fc00', edge: '#000000' },
  { name: 'pearl', label: 'Pearl', background: 'linear-gradient(125deg,#ffffff 0%,#f1eee8 45%,#d9d4c9 100%)', ink: '#111111', edge: '#f1eee8' },
  { name: 'champagne', label: 'Champagne', background: 'linear-gradient(125deg,#f7e8c3 0%,#e2c68b 50%,#b9965b 100%)', ink: '#1a1408', edge: '#f7e8c3' },
  { name: 'chrome', label: 'Chrome', background: 'linear-gradient(125deg,#f4f5f7 0%,#bcc0c7 40%,#e8eaed 65%,#8f939b 100%)', ink: '#0b0c0e', edge: '#e8eaed' },
  { name: 'rose', label: 'Rose gold', background: 'linear-gradient(125deg,#f8dcd2 0%,#e4ab9c 50%,#c48272 100%)', ink: '#1c0d09', edge: '#f8dcd2' },
  { name: 'midnight', label: 'Midnight', background: 'linear-gradient(135deg,#1d2544 0%,#0b1026 55%,#05070f 100%)', ink: '#e9ecf5', edge: '#0b1026' },
];

export const defaultCardFinish = cardFinishes[0]!;

/** The moving light on the card. */
export const cardShimmers = ['sheen', 'holo', 'glitter', 'matte'] as const;
export type CardShimmer = (typeof cardShimmers)[number];
