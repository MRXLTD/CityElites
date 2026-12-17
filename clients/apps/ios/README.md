# iOS app

Native SwiftUI app (iOS 17 and later) on the same `/api/v1` as the web app.
No Mac needed: GitHub's Macs build it (`.github/workflows/ios.yml`).

- `project.yml`: XcodeGen spec; the Xcode project is generated on each build.
- `Packages/DesignSystem`: theme, glass, type and components. Its
  `Generated/Tokens.swift` comes from `clients/packages/tokens`
  (`npm --prefix clients run tokens:build`); never edit it by hand.
- `App/Sources`: the app (screens use sample data until wired to the API).
- `scripts/screenshots.sh`: screenshots of every tab, dark and light.

Each push to `master` that touches this folder builds an unsigned IPA
(artifact `ipa`, installed with iLoader under a free Apple ID) and the
screenshots (artifact `screenshots`). The name and server come from the
repository variables `APP_NAME` and `API_BASE_URL`.
