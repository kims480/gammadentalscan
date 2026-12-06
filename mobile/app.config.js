// Server URL is a build setting: API_URL=http://192.168.1.10:8000 npx expo start
// (defaults to the production site when unset).
const { withAndroidManifest } = require('@expo/config-plugins');

// Layout direction must follow the language chosen inside the app, not the phone's system language,
// so native auto-RTL is switched off (the app sets `direction` itself, see App.js).
const noNativeRtl = (config) =>
  withAndroidManifest(config, (c) => {
    c.modResults.manifest.application[0].$['android:supportsRtl'] = 'false';
    return c;
  });

module.exports = ({ config }) => {
  const apiUrl = process.env.API_URL || process.env.EXPO_PUBLIC_API_URL;
  return noNativeRtl({ ...config, extra: { ...(config.extra || {}), ...(apiUrl ? { apiUrl } : {}) } });
};
