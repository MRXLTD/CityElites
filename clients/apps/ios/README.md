# iOS app

Native SwiftUI app (iOS 17 and later) on the same `/api/v1` as the web app.
No Mac needed: GitHub's Macs build it (`.github/workflows/ios.yml`).

- `project.yml`: XcodeGen spec; the Xcode project is generated on each build.
- `Packages/DesignSystem`: theme, glass, type and components. Its
  `Generated/Tokens.swift` comes from `clients/packages/tokens`
  (`npm --prefix clients run tokens:build`); never edit it by hand.
- `App/Sources`: the app. `Core` talks to the API, `Screens` are the pages (a
  brand's own in `Screens/House`). Built without a server, it shows sample data.
- `UITests`: both sides tapped through in the simulator against a throwaway
  server on the Mac, a picture per step (artifacts `journey-Creator`,
  `journey-Brand`).
- `scripts/screenshots.sh`: screenshots of every tab, dark and light.
- `scripts/accent-icons.php`: the app icon in every accent colour.

Each push to `master` that touches this folder builds an unsigned IPA
(artifact `ipa`, installed with iLoader under a free Apple ID) and the
screenshots (artifact `screenshots`). The name and server come from the
repository variables `APP_NAME` and `API_BASE_URL`. A push to a branch named
`ios-check/…` compiles and runs the tests without making an IPA.
