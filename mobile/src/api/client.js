import axios from 'axios';
import { API_URL } from '../config';
import { getItem, setItem, removeItem } from '../storage';

const TOKEN_KEY = 'gds_token';
let token = null;
let onUnauthorized = null;

export const api = axios.create({
  baseURL: API_URL,
  timeout: 30000,
  headers: { Accept: 'application/json' },
});

api.interceptors.request.use((config) => {
  if (token) config.headers.Authorization = 'Bearer ' + token;
  return config;
});

api.interceptors.response.use(
  (res) => res,
  (err) => {
    // an expired/revoked token on any call except login signs the user out
    const url = (err.config && err.config.url) || '';
    if (err.response && err.response.status === 401 && token && !/\/login$/.test(url)) {
      if (onUnauthorized) onUnauthorized();
    }
    return Promise.reject(err);
  }
);

export const setUnauthorizedHandler = (fn) => {
  onUnauthorized = fn;
};

export async function loadToken() {
  token = await getItem(TOKEN_KEY);
  return token;
}
export async function saveToken(t) {
  token = t;
  await setItem(TOKEN_KEY, t);
}
export async function clearToken() {
  token = null;
  await removeItem(TOKEN_KEY);
}
export const hasToken = () => !!token;

// ---- endpoints -------------------------------------------------------------------
export const Auth = {
  login: (email, password) => api.post('/login', { email, password }).then((r) => r.data),
  register: (d) => api.post('/register', d).then((r) => r.data),
  forgot: (email) => api.post('/forgot', { email }).then((r) => r.data),
  me: () => api.get('/user').then((r) => r.data),
  logout: () => api.post('/logout').catch(() => null),
};
export const Dashboard = { get: () => api.get('/dashboard').then((r) => r.data) };
export const Requests = {
  list: () => api.get('/scanrequests').then((r) => r.data.requests || []),
  get: (id) => api.get('/scanrequest/' + id).then((r) => r.data),
  setStatus: (id, action) => api.put('/accept-request/' + id, { status: action }).then((r) => r.data),
  options: () => api.post('/doctors-patients-list').then((r) => r.data),
  dispatch: (payload) => api.post('/dispatch-request', toFormData(payload)).then((r) => r.data),
};
export const Patients = {
  list: () => api.get('/patient').then((r) => (Array.isArray(r.data) ? r.data : r.data.patients || r.data.data || [])),
  mine: () => api.post('/getPatientListOfDoctor').then((r) => (Array.isArray(r.data) ? r.data : r.data.list || r.data.patients || [])),
  profile: (id) => api.get('/patient/' + id + '/profile').then((r) => r.data),
  create: (d) => api.post('/patient', toFormData(d)).then((r) => r.data),
  update: (id, d) => api.post('/patient/' + id, toFormData({ ...d, _method: 'PUT' })).then((r) => r.data),
  remove: (id) => api.delete('/patient/' + id).then((r) => r.data),
  uploadDocument: (id, form) => api.post('/patient/' + id + '/documents', form, { headers: { 'Content-Type': 'multipart/form-data' } }).then((r) => r.data),
  removeDocument: (docId) => api.delete('/patient-documents/' + docId).then((r) => r.data),
};
export const Doctors = {
  list: () => api.get('/doctors').then((r) => r.data.doctors || []),
  profile: (id) => api.get('/doctors/' + id + '/profile').then((r) => r.data),
  create: (d) => api.post('/doctors', d).then((r) => r.data),
};
export const Users = {
  list: () => api.get('/get-users').then((r) => r.data.users || []),
};
export const Notifications = {
  list: () => api.get('/notifications/all').then((r) => r.data),
  bulk: (action, ids) => api.post('/notifications/bulk', { action, ids }).then((r) => r.data),
  markAllRead: () => api.post('/notifications/mark-all-read').then((r) => r.data),
  deleteRead: () => api.post('/notifications/delete-read').then((r) => r.data),
};
export const Profile = {
  get: () => api.get('/profile').then((r) => r.data),
  update: (d) => api.put('/profile', d).then((r) => r.data),
  password: (d) => api.put('/profile/password', d).then((r) => r.data),
};

// Laravel reads nested bracket keys from multipart bodies, like the web dashboard does.
export function toFormData(data, form = new FormData(), parent) {
  if (data && typeof data === 'object' && !(data instanceof Date) && !data.uri) {
    Object.keys(data).forEach((k) => toFormData(data[k], form, parent ? `${parent}[${k}]` : k));
  } else if (parent) {
    form.append(parent, data == null ? '' : typeof data === 'object' ? data : String(data));
  }
  return form;
}
