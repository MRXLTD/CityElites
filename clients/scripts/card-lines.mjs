// The Holo card's engraved lines (user decision 2026-12-25): fine contours that
// flow across the card. Writes packages/ui/src/assets/card-lines.svg, a square of
// 1.586 times the card's short side: an upright card shows its left part, a
// landscape one its top. The iPhone draws the same formula (CardShimmer.swift).
//   node clients/scripts/card-lines.mjs
import { writeFileSync } from 'node:fs';
import { URL } from 'node:url';

const LONG = 1.586;
const STEP = 1 / 58;
const PARTS = 12;
const from = -0.05;
const to = LONG + 0.05;
/** How far down (in short sides) the line that starts at `c` runs, and how steeply. */
const at = (u, c) => c - 0.55 * u - 0.1 * Math.sin(4.4 * u + 2.3 * c) - 0.05 * Math.sin(8.5 * u - 3.1 * c);
const slope = (u, c) => -0.55 - 0.44 * Math.cos(4.4 * u + 2.3 * c) - 0.425 * Math.cos(8.5 * u - 3.1 * c);
const n = (v) => String(Math.round(v * 10000) / 100);

let d = '';
for (let c = -0.25; c < LONG + 0.55 * LONG + 0.2; c += STEP) {
  const h = (to - from) / PARTS;
  d += `M${n(from)} ${n(at(from, c))}`;
  for (let i = 0; i < PARTS; i++) {
    const a = from + i * h;
    const b = a + h;
    d += `C${n(a + h / 3)} ${n(at(a, c) + (slope(a, c) * h) / 3)} ${n(b - h / 3)} ${n(at(b, c) - (slope(b, c) * h) / 3)} ${n(b)} ${n(at(b, c))}`;
  }
}
const size = LONG * 100;
writeFileSync(new URL('../packages/ui/src/assets/card-lines.svg', import.meta.url), `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${size} ${size}"><path d="${d}" fill="none" stroke="#000" stroke-width=".3"/></svg>\n`);
