# Members' marketplace for brands and creators

Laravel API, React web app and native iPhone app. The product's name and
address come from the environment (`APP_NAME`, `APP_URL`), never from code.

| Where | What |
| --- | --- |
| `CLAUDE.md` | The project's memory: what exists, the rules, how to work. Start here. |
| `app/`, `routes/api.php` | Laravel backend, `/api/v1`, domain code in `app/Domain` |
| `clients/` | React web app and its packages ([README](clients/README.md)) |
| `clients/apps/ios/` | SwiftUI app ([README](clients/apps/ios/README.md)) |
| `docs/architecture/` | How a collaboration works |
| `docs/openapi.json` | The API, exported from the code |
| `docs/legacy/` | Notes on the retired Blade app, kept as a reference |
| `tools/browser/` | Real-browser checks ([README](tools/browser/scenarios/README.md)) |

```
bin/verify          PHP lint and tests (--clients, --e2e, --browser for more)
bin/browse          a private copy of the app in a real browser
bin/publish-app     build and publish the web app
```
