#!/usr/bin/env bash
# Takes screenshots of the simulator build: each tab, App Settings, My Card
# (upright and turned) and the login,
# in dark and light. Usage: scripts/screenshots.sh <App.app> <output dir>
# Runs on GitHub's macOS runners (see .github/workflows/ios.yml).
set -euo pipefail

APP="$1"
OUT="$2"
# The site's own picture, for a member with a photo.
PHOTO="file://$(cd "$(dirname "$0")/../../../.." && pwd)/public/gfx/images/site/face-4.webp"
mkdir -p "$OUT"

BUNDLE_ID=$(/usr/libexec/PlistBuddy -c 'Print :CFBundleIdentifier' "$APP/Info.plist")

# The newest iOS runtime and an iPhone Pro on it.
RUNTIME=$(xcrun simctl list runtimes -j | python3 -c '
import json, sys
rs = [r for r in json.load(sys.stdin)["runtimes"] if r["platform"] == "iOS" and r["isAvailable"]]
rs.sort(key=lambda r: [int(p) for p in r["version"].split(".")])
print(rs[-1]["identifier"])')
DEVICE_TYPE=$(xcrun simctl list devicetypes -j | python3 -c '
import json, sys
names = [d["identifier"] for d in json.load(sys.stdin)["devicetypes"] if d["name"].startswith("iPhone") and d["name"].endswith("Pro")]
print(sorted(names)[-1])')
echo "Runtime: $RUNTIME  Device: $DEVICE_TYPE"

UDID=$(xcrun simctl create "Screenshots" "$DEVICE_TYPE" "$RUNTIME")
trap 'xcrun simctl shutdown "$UDID" >/dev/null 2>&1 || true; xcrun simctl delete "$UDID" >/dev/null 2>&1 || true' EXIT
xcrun simctl boot "$UDID"
xcrun simctl bootstatus "$UDID" -b
xcrun simctl status_bar "$UDID" override --time "9:41" --batteryState charged --batteryLevel 100 --cellularBars 4 --wifiBars 3
xcrun simctl install "$UDID" "$APP"
# Answered beforehand: iOS's question would stand on every picture after Discover.
xcrun simctl privacy "$UDID" grant location "$BUNDLE_ID" || true
xcrun simctl location "$UDID" set 38.7223,-9.1393 || true

shot() {
  local name="$1"; shift
  xcrun simctl terminate "$UDID" "$BUNDLE_ID" >/dev/null 2>&1 || true
  xcrun simctl launch "$UDID" "$BUNDLE_ID" "$@" >/dev/null
  sleep "${WAIT:-4}"
  xcrun simctl io "$UDID" screenshot --type=png "$OUT/$name.png" >/dev/null
  echo "  $name"
}

for mode in dark light; do
  xcrun simctl ui "$UDID" appearance "$mode"
  for tab in home discover bookings inbox me; do
    shot "$mode-$tab" -appearance.mode "$mode" -screenshot.tab "$tab"
  done
  shot "$mode-settings" -appearance.mode "$mode" -screenshot.tab me -screenshot.settings YES
  shot "$mode-settings-ticks" -appearance.mode "$mode" -screenshot.tab me -screenshot.settings YES -screenshot.scrolled 700
  shot "$mode-settings-languages" -appearance.mode "$mode" -screenshot.tab me -screenshot.settings YES -screenshot.languages YES
  shot "$mode-card" -appearance.mode "$mode" -screenshot.card YES
  shot "$mode-card-landscape" -appearance.mode "$mode" -screenshot.card YES -screenshot.landscape YES
  shot "$mode-login" -appearance.mode "$mode" -screenshot.login YES
  shot "$mode-login-code" -appearance.mode "$mode" -screenshot.login YES -screenshot.loginStep code
  shot "$mode-login-password" -appearance.mode "$mode" -screenshot.login YES -screenshot.loginStep password
  shot "$mode-forgot" -appearance.mode "$mode" -screenshot.login YES -screenshot.auth forgot
  shot "$mode-suspended" -appearance.mode "$mode" -screenshot.door suspended
  shot "$mode-suspended-support" -appearance.mode "$mode" -screenshot.door suspended -screenshot.doorStep write
  shot "$mode-suspended-sent" -appearance.mode "$mode" -screenshot.door suspended -screenshot.doorStep sent
  shot "$mode-welcome-back" -appearance.mode "$mode" -screenshot.door welcomeBack
  shot "$mode-welcome" -appearance.mode "$mode" -screenshot.door welcome
  shot "$mode-declined" -appearance.mode "$mode" -screenshot.door declined
  shot "$mode-pending" -appearance.mode "$mode" -screenshot.door pending
  shot "$mode-away" -appearance.mode "$mode" -screenshot.door away
  for step in password photo name socials birthday phone logo location contact; do
    shot "$mode-setup-$step" -appearance.mode "$mode" -screenshot.door setup -screenshot.doorStep "$step"
  done
  shot "$mode-activate" -appearance.mode "$mode" -screenshot.login YES -screenshot.auth activate
  for page in access creator brand; do
    shot "$mode-join-$page" -appearance.mode "$mode" -screenshot.login YES -screenshot.auth "$page"
  done
  shot "$mode-booking" -appearance.mode "$mode" -screenshot.tab bookings -screenshot.booking CSPAM
  shot "$mode-invitation" -appearance.mode "$mode" -screenshot.tab discover -screenshot.invitation ETAST
  # What passes behind a header.
  shot "$mode-discover-scrolled" -appearance.mode "$mode" -screenshot.tab discover -screenshot.scrolled 420
  shot "$mode-discover-grid" -appearance.mode "$mode" -screenshot.tab discover -screenshot.grid YES -screenshot.scrolled 420
  shot "$mode-discover-saved" -appearance.mode "$mode" -screenshot.tab discover -screenshot.show saved -screenshot.scrolled 420
  shot "$mode-invitation-scrolled" -appearance.mode "$mode" -screenshot.tab discover -screenshot.invitation ETAST -screenshot.scrolled 420
  shot "$mode-my-profile-scrolled" -appearance.mode "$mode" -screenshot.tab me -screenshot.me profile -screenshot.scrolled 420
  shot "$mode-card-settings-perks" -appearance.mode "$mode" -screenshot.tab me -screenshot.me card-settings -screenshot.scrolled 700
  shot "$mode-inbox-scrolled" -appearance.mode "$mode" -screenshot.tab inbox -screenshot.scrolled 205
  shot "$mode-home-scrolled" -appearance.mode "$mode" -screenshot.tab home -screenshot.scrolled 150
  shot "$mode-thread" -appearance.mode "$mode" -screenshot.tab inbox -screenshot.thread CSPAM
  shot "$mode-profile" -appearance.mode "$mode" -screenshot.tab discover -screenshot.profile old-town-wine-room
  shot "$mode-profile-work" -appearance.mode "$mode" -screenshot.tab discover -screenshot.profile old-town-wine-room -screenshot.work YES
  shot "$mode-my-profile" -appearance.mode "$mode" -screenshot.tab me -screenshot.me profile
  shot "$mode-my-profile-work" -appearance.mode "$mode" -screenshot.tab me -screenshot.me profile -screenshot.work YES
  WAIT=6 shot "$mode-my-profile-photo" -appearance.mode "$mode" -screenshot.tab me -screenshot.me profile -screenshot.photo "$PHOTO"
  WAIT=6 shot "$mode-my-profile-photo-scrolled" -appearance.mode "$mode" -screenshot.tab me -screenshot.me profile -screenshot.photo "$PHOTO" -screenshot.scrolled 260
  WAIT=6 shot "$mode-account" -appearance.mode "$mode" -screenshot.tab me -screenshot.me account -screenshot.photo "$PHOTO"
  shot "$mode-about" -appearance.mode "$mode" -screenshot.tab me -screenshot.me about
  shot "$mode-notifications" -appearance.mode "$mode" -screenshot.tab home -screenshot.notifications YES
  shot "$mode-card-settings" -appearance.mode "$mode" -screenshot.tab me -screenshot.me card-settings
  for page in privacy password terms; do
    shot "$mode-$page" -appearance.mode "$mode" -screenshot.tab me -screenshot.me "$page"
  done
  shot "$mode-support" -appearance.mode "$mode" -screenshot.tab me -screenshot.me support
  shot "$mode-support-thread" -appearance.mode "$mode" -screenshot.tab me -screenshot.me support-thread
  shot "$mode-leave" -appearance.mode "$mode" -screenshot.tab me -screenshot.me leave
  # Opened with a slide, as a tap does, then moved up under the header.
  for page in account card-settings privacy support server; do
    WAIT=6 shot "$mode-$page-slid" -appearance.mode "$mode" -screenshot.tab me -screenshot.me "$page" -screenshot.slidesIn YES -screenshot.scrolled 90
  done
  WAIT=6 shot "$mode-settings-slid" -appearance.mode "$mode" -screenshot.tab me -screenshot.settings YES -screenshot.slidesIn YES -screenshot.scrolled 60
  for list in now upcoming requests; do
    shot "$mode-bookings-$list" -appearance.mode "$mode" -screenshot.tab bookings -screenshot.bookings "$list"
  done
  # A web link in its drawer, and the end of a payment in it.
  WAIT=8 shot "$mode-link" -appearance.mode "$mode" -screenshot.tab discover -screenshot.link https://en.wikipedia.org/wiki/Riga
  shot "$mode-link-paid" -appearance.mode "$mode" -screenshot.tab discover -screenshot.link "https://example.com/settings/plan?paid=1"
  shot "$mode-booking-past" -appearance.mode "$mode" -screenshot.tab bookings -screenshot.booking CBRUN
done

# Pages that are still waiting for their answer: their own layout in grey.
shot "dark-loading-start" -appearance.mode dark -screenshot.loading start
shot "dark-loading-desk" -appearance.mode dark -screenshot.loading brand
for tab in home discover bookings inbox; do
  shot "dark-loading-$tab" -appearance.mode dark -screenshot.loading creator -screenshot.tab "$tab"
done
shot "light-loading-home" -appearance.mode light -screenshot.loading creator -screenshot.tab home
shot "dark-loading-booking" -appearance.mode dark -screenshot.loading creator -screenshot.tab bookings -screenshot.booking CSPAM
shot "dark-loading-thread" -appearance.mode dark -screenshot.loading creator -screenshot.tab inbox -screenshot.thread CSPAM
shot "dark-loading-profile" -appearance.mode dark -screenshot.loading creator -screenshot.tab discover -screenshot.profile old-town-wine-room
shot "dark-loading-account" -appearance.mode dark -screenshot.loading creator -screenshot.tab me -screenshot.me account
shot "dark-loading-notifications" -appearance.mode dark -screenshot.loading creator -screenshot.tab home -screenshot.notifications YES

# The splash, which every other picture skips.
shot "dark-splash" -appearance.mode dark -screenshot.splash YES

# One accent other than lime, to see the swatch carry through.
shot "dark-home-blue" -appearance.mode dark -appearance.accent blue -screenshot.tab home

# Card Settings and My Card at each status (sample card; -screenshot.status).
for status in member insider club city_elite; do
  shot "dark-card-settings-$status" -appearance.mode dark -screenshot.tab me -screenshot.me card-settings -screenshot.status "$status"
  shot "dark-card-$status" -appearance.mode dark -screenshot.card YES -screenshot.status "$status"
done

# The light on all ten finishes, held at one place, and My Card itself in the two busiest.
for shimmer in sheen holo glitter; do
  shot "dark-cards-$shimmer" -appearance.mode dark -screenshot.door cards -screenshot.shimmer "$shimmer" -screenshot.light 0.36
done
shot "dark-cards-holo-later" -appearance.mode dark -screenshot.door cards -screenshot.shimmer holo -screenshot.light 0.62
shot "dark-card-holo" -appearance.mode dark -screenshot.card YES -screenshot.status city_elite -screenshot.finish rose -screenshot.shimmer holo -screenshot.light 0.36
shot "dark-card-glitter" -appearance.mode dark -screenshot.card YES -screenshot.status city_elite -screenshot.finish gold -screenshot.shimmer glitter -screenshot.light 0.36
shot "dark-card-glitter-landscape" -appearance.mode dark -screenshot.card YES -screenshot.landscape YES -screenshot.status city_elite -screenshot.finish sapphire -screenshot.shimmer glitter -screenshot.light 0.36
