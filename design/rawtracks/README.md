# CollabHub × Rawtracks design language
Source theme: Rawtracks (Qode Interactive), zip kept OUT of git/public. Extracted: Space Grotesk 300 headings, Heebo 300 body, #000 page, #1a1a1a/#202020 surfaces, #373737 hairlines, #f5f5f5 / #ccc text, #f1fc00 accent, underline fields, uppercase tracked nav, round arrow CTAs, accent footer bar.
- `collabhub.css` tokens + components; `build.mjs` generates `mockups/*.html`; `shoot.mjs` screenshots (desktop 1440 / mobile 390) into `shots/`.
- `ref-*.mjs` capture the live Rawtracks demo into `ref/` (gitignored).
Run: `PATH=/opt/plesk/node/24/bin:$PATH node build.mjs && node shoot.mjs`
