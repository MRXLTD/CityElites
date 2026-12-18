/**
 * Member card finishes (Card Settings), unlocked by status (user decision
 * 2026-12-18): each status keeps everything below it, and City Elite alone
 * has Black, Gold and Platinum. Each finish replaces the card's gradient,
 * ink (text, QR) and edge (text on an ink chip) on that card only. Every
 * colour stop of the gradient, and a glow over its last stop, is tested
 * against the ink. Mirrored in the server's CardStyle and User::CARD_FINISHES.
 */
export const cardStatuses = ['member', 'insider', 'club', 'city_elite'] as const;
export type CardStatus = (typeof cardStatuses)[number];

export interface CardFinish {
  name: string;
  label: string;
  /** The status that unlocks it. */
  status: CardStatus;
  background: string;
  /** Optional radial glow from the bottom right corner (an rgba() colour). */
  glow?: string;
  ink: string;
  /** Text on an ink-coloured chip. */
  edge: string;
}

export const cardFinishes: readonly CardFinish[] = [
  { name: 'standard', label: 'Standard', status: 'member', background: 'linear-gradient(125deg,#f8ff5c 0%,#f1fc00 45%,#d4de00 100%)', ink: '#000000', edge: '#d4de00' },
  { name: 'rose', label: 'Rose gold', status: 'insider', background: 'linear-gradient(125deg,#f8dcd2 0%,#e4ab9c 50%,#c48272 100%)', ink: '#1c0d09', edge: '#f8dcd2' },
  { name: 'desert', label: 'Desert', status: 'insider', background: 'linear-gradient(125deg,#efe2cc 0%,#d6bf98 55%,#b39a72 100%)', ink: '#1e170c', edge: '#efe2cc' },
  { name: 'glacier', label: 'Glacier', status: 'insider', background: 'linear-gradient(125deg,#cdeefa 0%,#7cc4e2 48%,#4f9ec6 100%)', ink: '#03131d', edge: '#cdeefa' },
  { name: 'emerald', label: 'Emerald', status: 'club', background: 'linear-gradient(135deg,#2a7a5b 0%,#0f3d2e 55%,#06201a 100%)', ink: '#eef5f0', edge: '#0f3d2e' },
  { name: 'bordeaux', label: 'Bordeaux', status: 'club', background: 'linear-gradient(135deg,#8a2235 0%,#4a0c19 55%,#24040b 100%)', ink: '#f6e7dc', edge: '#4a0c19' },
  { name: 'sapphire', label: 'Sapphire', status: 'club', background: 'linear-gradient(135deg,#2f56c9 0%,#163a9c 45%,#0a1d5c 100%)', ink: '#f1f4ff', edge: '#163a9c' },
  { name: 'black', label: 'Black', status: 'city_elite', background: 'linear-gradient(135deg,#222222 0%,#0b0b0b 55%,#000000 100%)', glow: 'rgba(241,252,0,0.45)', ink: '#ffffff', edge: '#000000' },
  { name: 'gold', label: 'Gold', status: 'city_elite', background: 'linear-gradient(125deg,#fbefc6 0%,#e6c87c 35%,#c49438 68%,#f0d68e 100%)', ink: '#1a1204', edge: '#fbefc6' },
  { name: 'platinum', label: 'Platinum', status: 'city_elite', background: 'linear-gradient(125deg,#f4f5f7 0%,#bcc0c7 40%,#e8eaed 65%,#8f939b 100%)', ink: '#0b0c0e', edge: '#e8eaed' },
];

export const defaultCardFinish = cardFinishes[0]!;

/** The moving light on the card, in the order statuses unlock them (one each). */
export const cardShimmers = ['matte', 'sheen', 'holo', 'glitter'] as const;
export type CardShimmer = (typeof cardShimmers)[number];

export const shimmerStatus: Record<CardShimmer, CardStatus> = { matte: 'member', sheen: 'insider', holo: 'club', glitter: 'city_elite' };

/** True when a member of `status` may use something unlocked at `needs`. */
export const statusAllows = (status: string, needs: CardStatus): boolean =>
  cardStatuses.indexOf((cardStatuses as readonly string[]).includes(status) ? (status as CardStatus) : 'member') >= cardStatuses.indexOf(needs);

/** The CSS background of a finish, glow included. */
export const cardFinishBackground = (f: CardFinish): string =>
  f.glow ? `radial-gradient(circle at 100% 100%,${f.glow} 0%,transparent 60%),${f.background}` : f.background;
