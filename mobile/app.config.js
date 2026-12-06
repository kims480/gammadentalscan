// Server URL is a build setting: API_URL=http://192.168.1.10:8000 npx expo start
// (defaults to the production site when unset).
const { withAndroidManifest } = require('@expo/config-plugins');

// RTL must be supported so Arabic can mirror natively; the phone's own language is ignored in
// src/i18n.js (allowRTL(false) + forceRTL only for Arabic).
const noNativeRtl = (config) =>
  withAndroidManifest(config, (c) => {
    c.modResults.manifest.application[0].$['android:supportsRtl'] = 'true';
    return c;
  });

module.exports = ({ config }) => {
  const apiUrl = process.env.API_URL || process.env.EXPO_PUBLIC_API_URL;
  return noNativeRtl({ ...config, extra: { ...(config.extra || {}), ...(apiUrl ? { apiUrl } : {}) } });
};
