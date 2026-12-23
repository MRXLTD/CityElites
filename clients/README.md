# Clients

React 19 + TypeScript + Vite + Tailwind v4, npm workspaces. The backend is the
Laravel app one directory up; the two only meet at `docs/openapi.json`.

```
packages/tokens    design tokens as typed theme objects -> CSS variables + Tailwind mapping (the only place visual values live)
packages/ui        components built only from tokens (headless a11y primitives + thin styling)
packages/i18n      English catalogue, typed keys
packages/api       typed client generated from docs/openapi.json
packages/features  every screen, by area; a brand's own in house/ (use ui + i18n + api, never raw styles)
apps/web           the app shell, routes, and the component gallery at /gallery
apps/ios           the native iPhone app (its own README)
```

## Commands

| | |
| --- | --- |
| `npm run dev` | Vite dev server (API calls need a backend: use the published app instead) |
| `npm run check` | lint, type check, unit and token contrast tests |
| `npm run e2e` | accessibility and screenshot tests per theme (needs `PLAYWRIGHT_BROWSERS_PATH=clients/.browsers`) |
| `npm run api:generate` | regenerate the typed client after `php artisan scramble:export` |
| `bin/publish-app` (repo root) | build with base `/app/` and publish to `public/app` |
| `bin/browse build`, then `bin/browse run creator-v2` | a real-browser journey against the sandbox |

## Rules (enforced)

- Visual values (colours, radii, shadows, fonts) exist only in `packages/tokens`.
- Features and apps use semantic utility classes (`bg-surface`, `text-fg-muted`, `rounded-md`).
  No hex, no `rgb()`, no arbitrary Tailwind values: ESLint fails the build.
- User-facing text lives in `packages/i18n`; icons come from `packages/ui`.
- Tailwind scans `packages/ui` and `packages/features` (see `apps/web/src/app.css`).
  A new package that uses classes must be added there or its styles silently vanish.
- A redesign changes tokens and the UI kit, never features or the API.
