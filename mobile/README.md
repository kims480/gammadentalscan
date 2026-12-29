# Gamma Dental Scan - mobile app (iOS + Android)

React Native (Expo SDK 54, Android 16 / API 36) app that talks to the existing Laravel API (`/api/*`, Sanctum bearer token).
Every screen, button and tab is driven by the signed-in user's roles - see `src/permissions.js`.

## Roles and what they see

| Capability | Super admin | Developer | Admin | Cashier | Radiologist | Doctor | User |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| Home dashboard (role specific data from the server) | yes | yes | yes | yes | minimal (+ Scan room shortcut) | own patients/cases | minimal |
| Requests: view | all | all | all | - | - | own only | - |
| Requests: create (payment method, scan branch) | yes | yes | yes | - | - | yes | - |
| Requests: change status | yes | yes | yes | - | - | cancel own (dispatched/accepted) | - |
| Requests: doctor's notes always at the top, add a public note | yes | yes | yes | - | - | yes | - |
| Requests: internal notes, edit payment method | yes | yes | yes | - | - | - | - |
| Requests: rate a Done / Delivered request | - | - | - | - | - | own | - |
| Requests: share / print details (plain-text Share sheet) | yes | yes | yes | - | - | own | - |
| Requests: transfer to another branch | yes | yes | yes | - | - | - | - |
| Patients: view / edit (age) / documents | yes | yes | yes | - | - | own only | - |
| Patients: assign doctor / delete | yes | yes | yes | - | - | - | - |
| Doctors: list with ranked search, profile, New doctor, edit | yes | yes | - | - | - | - | - |
| Doctors: New doctor (no login) from the New request form | yes | yes | yes | - | - | - | - |
| Doctors: own contact info and clinics (Profile) | - | - | - | - | - | yes | - |
| Scan room (call / start / complete / no show / back to queue / rescan / transfer) | yes (More) | yes (More) | yes (More) | - | yes (tab) | - | - |
| Branch switcher (one branch or All branches) | yes | yes | main branch only | - | - | - | - |
| Branch label (locked to own branch) | - | - | other branches | yes | yes | - | - |
| Service packages (Services > Service packages) | yes | yes | yes | - | - | - | - |
| Patient queue, billing, insurance, offers, services | see the web menu | | | | | | |
| Users & roles list | yes | yes | - | - | - | - | - |
| Messages, results storage (opens web) | yes | yes | yes | - | - | - | - |
| Home charts that filter each other (tap a day, status, doctor or purpose) | yes | yes | yes | - | - | own cases | - |
| Notifications, profile, language, theme (light, dark, liquid glass) | yes | yes | yes | yes | yes | yes | yes |

Radiologist tabs: Home, Scan room, Notifications, Profile (nothing else). Branch headers: owners and the main-branch admin choose
a branch (sent as the `X-Branch` header, same as the web dashboard); other staff are locked to their branch by the server.

The server enforces the same rules (Laravel `role:` middleware); the app only decides what to show.
`npm test` runs `tests/permissions.test.js` (the whole matrix) and `tests/locale.test.js` (English/Arabic keys).

## Run it

```bash
cd mobile
npm install --legacy-peer-deps
API_URL=http://<your-pc-ip>:8000 npx expo start      # scan the QR code with Expo Go
```
`API_URL` is a build setting (see `app.config.js`); without it the app uses the production site
`https://gamma-dental-scan.dandywaves.com`.

Browser preview (no phone needed): `API_URL=http://127.0.0.1:8000 npx expo start --web`.

## Build store packages

```bash
npm install -g eas-cli
eas login
eas build:configure
API_URL=https://gamma-dental-scan.dandywaves.com eas build -p android --profile production   # .aab for Google Play
API_URL=https://gamma-dental-scan.dandywaves.com eas build -p ios --profile production       # needs an Apple Developer account
```
Bundle ids are `com.dandywaves.gammadentalscan` (change in `app.json` before the first store upload).
Replace `assets/icon.png`, `adaptive-icon.png` and `splash.png` with final artwork.

## Language
English and Arabic. Arabic switches the layout to RTL; on a device the app asks to be reopened once.

## Not included yet
- Remote push notifications (needs Firebase/APNs credentials and a device-token endpoint on the server).
  Today the alerts tab and badge refresh every 60 seconds while the app is open.
- Creating users and editing roles, doctors Excel import / export, the waiting-room display, rooms setup (done on the web dashboard).
- Google Drive results storage (opens the web dashboard).

## CI/CD (GitHub Actions)

Workflow: `.github/workflows/mobile.yml` (repository root). The website deploys separately and is **not**
redeployed by a change that only touches `mobile/`.

| Trigger | What runs |
|---|---|
| push or pull request that changes `mobile/` | `test` job: `npm ci`, `npm test` (roles, languages, share summary), and an Android bundle check |
| tag `mobile-vX.Y.Z`, or **Run workflow** with "Also build the signed APK" ticked | the same tests, then `android` job: builds the signed Google Play bundle (AAB) and APK, runs `scripts/check-play-build.js` (target API, 16 KB pages, unwanted permissions), checks versionName / versionCode / package with `aapt`, uploads them as an artifact (30 days) and, for a tag, attaches both to a **draft** GitHub Release |

### Releasing a new version
1. In `mobile/app.json` raise `expo.version` and `expo.android.versionCode` (always higher than the APK people have installed; never reuse a code) and `expo.ios.buildNumber`. Merge to `upgrade/laravel-12`.
2. `git tag mobile-vX.Y.Z && git push origin mobile-vX.Y.Z` (the tag must equal `expo.version`, otherwise the build stops with a clear message).
3. When the run is green, open the draft release under **Releases**, check the APK, press **Publish release**. For Google Play, upload the `.aab` in Play Console.

### One-time setup: signing secrets
Repository **Settings → Secrets and variables → Actions → New repository secret**:

| Secret | Value |
|---|---|
| `ANDROID_KEYSTORE_BASE64` | the release keystore, base64 encoded (`base64 -w0 gds-release.keystore`, or in PowerShell `[Convert]::ToBase64String([IO.File]::ReadAllBytes("gds-release.keystore"))`) |
| `ANDROID_KEYSTORE_PASSWORD` | keystore password |
| `ANDROID_KEY_ALIAS` | key alias (`gammadental`) |
| `ANDROID_KEY_PASSWORD` | key password |

Use the **same keystore** as the APKs already installed on phones, or Android refuses the update. Keep a copy of the
keystore outside GitHub; the keystore itself is never committed (`*.keystore` is ignored).
