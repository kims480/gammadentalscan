// Server URL is a build setting: API_URL=http://192.168.1.10:8000 npx expo start
// (defaults to the production site when unset).
module.exports = ({ config }) => {
  const apiUrl = process.env.API_URL || process.env.EXPO_PUBLIC_API_URL;
  return { ...config, extra: { ...(config.extra || {}), ...(apiUrl ? { apiUrl } : {}) } };
};
