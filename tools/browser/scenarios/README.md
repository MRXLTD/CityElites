# Browser scenarios

Run with `bin/browse run <name> [--width mobile|tablet|desktop] [--video]`, after
`bin/browse build` (the sandbox has its own build) and `bin/browse seed`.

A scenario is an ES module whose default export receives:

| helper | what it does |
|---|---|
| `as(role, {width})` | new isolated browser context, logged in as `brand`, `influencer`, `influencer2`, `admin` or `guest`. Call it twice for a two-party flow. |
| `go(page, path?)` | navigate (optional) and wait until visually settled (network idle, fonts, icon fade-in) |
| `shot(page, name, {full})` | PNG into `tools/browser/out/` |
| `step(msg)` | progress line |
| `expect(cond, msg)` | throw (fail the run) unless `cond` |

`page` is a regular Playwright `Page` with `baseURL` set, so relative paths work
(`page.goto('/bookings')`, `page.getByRole('button', { name: 'Accept' }).click()`).

Every page is watched automatically: console errors, uncaught exceptions and
same-origin 4xx/5xx/failed requests are reported at the end and make the run
exit 1. `--video` records one WEBM per context into `out/video/`.

Scenarios that change data (accepting, completing, messaging) leave the
sandbox changed — `bin/browse seed` resets it. Fixture world:
`app/Console/Commands/BrowserSeed.php`.
