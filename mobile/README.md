# Gamma Dental Scan - mobile app (iOS + Android)

React Native (Expo SDK 49) app that talks to the existing Laravel API (`/api/*`, Sanctum bearer token).
Every screen, button and tab is driven by the signed-in user's roles - see `src/permissions.js`.

## Roles and what they see

| Capability | Super admin | Developer | Admin | Doctor | User |
|---|:-:|:-:|:-:|:-:|:-:|
| Home dashboard (role specific data from the server) | yes | yes | yes | own patients/cases | minimal |
| Requests: view | all | all | all | own only | - |
| Requests: create | yes | yes | yes | yes | - |
| Requests: change status | yes | yes | yes | cancel own (dispatched/accepted) | - |
| Patients: view / edit / documents | yes | yes | yes | own only | - |
| Patients: assign doctor / delete | yes | yes | yes | - | - |
| Doctors list + profile | yes | yes | - | - | - |
| Users & roles list | yes | yes | - | - | - |
| Messages, results storage (opens web) | yes | yes | yes | - | - |
| Notifications, profile, language | yes | yes | yes | yes | yes |

The server enforces the same rules (Laravel `role:` middleware); the app only decides what to show.
`node tests/permissions.test.js` checks the whole matrix.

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
- Creating users/doctors and editing roles (done on the web dashboard).
- Google Drive results storage (opens the web dashboard).
