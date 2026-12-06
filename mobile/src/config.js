import Constants from 'expo-constants';

const fromBuild = (Constants.expoConfig && Constants.expoConfig.extra && Constants.expoConfig.extra.apiUrl) || null;
// Server origin. Set per build with API_URL (see app.config.js); defaults to production.
export const ORIGIN = (fromBuild || 'https://gamma-dental-scan.dandywaves.com').replace(/\/+$/, '');
export const API_URL = ORIGIN + '/api';
export const WEB_DASHBOARD = ORIGIN + '/dashboard';
export const POLL_NOTIFICATIONS_MS = 60000;
