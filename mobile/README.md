# Gamma Dental Scan - mobile app (iOS + Android)

React Native (Expo SDK 49) app that talks to the existing Laravel API (`/api/*`, Sanctum bearer token).
Every screen, button and tab is driven by the signed-in user's roles - see `src/permissions.js`.

## Roles and what they see

| Capability | Super admin | Developer | Admin | Cashier | Radiologist | Doctor | User |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| Home dashboard (role specific data from the server) | yes | yes | yes | yes | minimal (+ Scan room shortcut) | own patients/cases | minimal |
| Requests: view | all | all | all | - | - | own only | - |
| Requests: create (payment method, scan branch) | yes | yes | yes | - | - | yes | - |
| Requests: change status | yes | yes | yes | - | - | cancel own (dispatched/accepted) | - |
| Requests: notes (public) | yes | yes | yes | - | - | yes | - |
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
| Patient queue, billing, insurance, offers, services | see the web menu | | | | | | |
| Users & roles list | yes | yes | - | - | - | - | - |
| Messages, results storage (opens web) | yes | yes | yes | - | - | - | - |
| Notifications, profile, language, theme | yes | yes | yes | yes | yes | yes | yes |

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
