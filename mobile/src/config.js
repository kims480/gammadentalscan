import Constants from 'expo-constants';

const extra = (Constants.expoConfig && Constants.expoConfig.extra) || (Constants.manifest && Constants.manifest.extra) || {};
const fromBuild = typeof extra.apiUrl === 'string' && /^https?:\/\//.test(extra.apiUrl) ? extra.apiUrl : '';
// Server origin. Set per build with API_URL (see app.config.js); defaults to production.
export const ORIGIN = (fromBuild || 'https://gamma-dental-scan.dandywaves.com').replace(/\/+$/, '');
export const API_URL = ORIGIN + '/api';
export const WEB_DASHBOARD = ORIGIN + '/dashboard';
export const POLL_NOTIFICATIONS_MS = 60000;
