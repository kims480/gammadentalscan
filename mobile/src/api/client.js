import axios from 'axios';
import { API_URL } from '../config';
import { getItem, setItem, removeItem } from '../storage';

const TOKEN_KEY = 'gds_token';
let token = null;
let onUnauthorized = null;
let branchId = null; // X-Branch header: the branch an owner / main-branch admin is looking at (the server ignores it for everybody else)
export const setBranchHeader = (id) => { branchId = id ? String(id) : null; };

export const api = axios.create({
  baseURL: API_URL,
  timeout: 30000,
  headers: { Accept: 'application/json' },
});

api.interceptors.request.use((config) => {
  if (token) config.headers.Authorization = 'Bearer ' + token;
  if (branchId) config.headers['X-Branch'] = branchId;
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
export const Dashboard = {
  get: () => api.get('/dashboard').then((r) => r.data),
  requests: (ids) => api.get('/dashboard/requests', { params: { ids: ids.join(',') } }).then((r) => r.data.requests || []), // the rows behind a filtered dashboard
};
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
  // q: free text, keywords separated by space/comma; the server ranks by relevance (name, phone, email, address, notes, keywords, clinics)
  list: (q) => api.get('/doctors', { params: q && q.trim() ? { q: q.trim() } : {} }).then((r) => r.data.doctors || []),
  show: (id) => api.get('/doctors/' + id).then((r) => r.data.doctor),
  me: () => api.get('/doctors/me').then((r) => r.data.doctor),
  profile: (id) => api.get('/doctors/' + id + '/profile').then((r) => r.data),
  create: (d) => api.post('/doctors', d).then((r) => r.data),
  update: (id, d) => api.put('/doctors/' + id, d).then((r) => r.data),
};
export const Branches = {
  list: () => api.get('/branches').then((r) => r.data),
  transfer: (body) => api.post('/branches/transfer', body).then((r) => r.data),
};
export const RequestExtras = {
  get: (id) => api.get('/scanrequest/' + id + '/extras').then((r) => r.data),
  addNote: (id, body) => api.post('/scanrequest/' + id + '/notes', body).then((r) => r.data),
  deleteNote: (id, noteId) => api.delete('/scanrequest/' + id + '/notes/' + noteId).then((r) => r.data),
  setPayment: (id, method) => api.put('/scanrequest/' + id + '/payment', { payment_method: method || null }).then((r) => r.data),
  rating: (id) => api.get('/loyalty/requests/' + id + '/rating').then((r) => r.data),
  rate: (id, body) => api.post('/loyalty/requests/' + id + '/rating', body).then((r) => r.data),
};
// Scan room (Radiologist screen). Never returns prices or payments.
export const ScanRoom = {
  rooms: () => api.get('/radiologist/rooms').then((r) => r.data),
  board: (room) => api.get('/radiologist/board', { params: { room } }).then((r) => r.data),
  next: (room) => api.post('/radiologist/next', { room }).then((r) => r.data),
  call: (id, room, park) => api.post('/radiologist/tokens/' + id + '/call', { room, park: !!park }).then((r) => r.data),
  act: (id, what, body) => api.post('/radiologist/tokens/' + id + '/' + what, body || {}).then((r) => r.data), // start | skip | release | complete
};
export const Users = {
  list: () => api.get('/get-users').then((r) => r.data.users || []),
};
export const Notifications = {
  // the signed-in user's own notifications (/notifications/all is the admin-only "everyone's" list and answers 403 to doctors, cashiers and radiologists)
  list: () => api.get('/notifications', { params: { per_page: 50 } }).then((r) => r.data),
  bulk: (action, ids) => api.post('/notifications/bulk', { action, ids }).then((r) => r.data),
  markAllRead: () => api.post('/notifications/mark-all-read').then((r) => r.data),
  deleteRead: () => api.post('/notifications/delete-read').then((r) => r.data),
};
export const Profile = {
  get: () => api.get('/profile').then((r) => r.data),
  update: (d) => api.put('/profile', d).then((r) => r.data),
  password: (d) => api.put('/profile/password', d).then((r) => r.data),
  remove: (currentPassword) => api.post('/profile/delete', { current_password: currentPassword }).then((r) => r.data),
};

// ---- billing, insurance, queue, pricing, rewards, content, sharing (same endpoints as the web dashboard) ----
const d = (r) => r.data;
export const Billing = {
  list: (params) => api.get('/billing', { params }).then(d),
  get: (id) => api.get('/billing/' + id).then(d),
  pay: (id, body) => api.post('/billing/' + id + '/payments', body).then(d),
  voidPayment: (paymentId) => api.delete('/billing/payments/' + paymentId).then(d),
  terms: (id, body) => api.put('/billing/' + id + '/terms', body).then(d),
  invoiceProfile: () => api.get('/billing/invoice-profile').then(d),
};
export const Insurance = {
  list: () => api.get('/insurance').then(d),
  get: (id) => api.get('/insurance/' + id).then(d),
  save: (id, body) => (id ? api.put('/insurance/' + id, body) : api.post('/insurance', body)).then(d),
  createClaim: (id, body) => api.post('/insurance/' + id + '/claims', body).then(d),
  claim: (id) => api.get('/claims/' + id).then(d),
  updateClaim: (id, body) => api.put('/claims/' + id, body).then(d),
  deleteClaim: (id) => api.delete('/claims/' + id).then(d),
  receive: (id, body) => api.post('/claims/' + id + '/payments', body).then(d),
  voidReceipt: (id) => api.delete('/claim-payments/' + id).then(d),
};
export const Queue = {
  list: (params) => api.get('/queue', { params }).then(d),
  add: (body) => api.post('/queue', body).then(d),
  next: (body) => api.post('/queue/next', body || {}).then(d),
  update: (id, body) => api.put('/queue/' + id, body).then(d),
  setStatus: (id, status) => api.put('/queue/' + id + '/status', { status }).then(d),
  notify: (id) => api.post('/queue/' + id + '/notify').then(d),
  remove: (id) => api.delete('/queue/' + id).then(d),
};
export const Pricing = {
  access: () => api.get('/pricing/access').then(d),
  quote: (body) => api.post('/pricing/quote', body).then(d),
  forRequest: (id) => api.get('/pricing/requests/' + id).then(d),
  save: (id, body) => api.post('/pricing/requests/' + id, body).then(d),
  remove: (id) => api.delete('/pricing/requests/' + id).then(d),
};
export const Loyalty = {
  overview: () => api.get('/loyalty').then(d),
  mine: () => api.get('/loyalty/mine').then(d),
  saveRules: (body) => api.put('/loyalty/rules', body).then(d),
  adjust: (body) => api.post('/loyalty/points', body).then(d),
  saveReward: (id, body) => (id ? api.put('/loyalty/rewards/' + id, body) : api.post('/loyalty/rewards', body)).then(d),
  deleteReward: (id) => api.delete('/loyalty/rewards/' + id).then(d),
  redeem: (id, body) => api.post('/loyalty/rewards/' + id + '/redeem', body || {}).then(d),
  publishRating: (id, body) => api.put('/loyalty/ratings/' + id, body).then(d),
};
export const Content = {
  services: () => api.get('/content/services').then(d),
  saveService: (id, body) => (id ? api.put('/content/services/' + id, body) : api.post('/content/services', body)).then(d),
  deleteService: (id) => api.delete('/content/services/' + id).then(d),
  savePrices: (body) => api.put('/content/service-prices', body).then(d),
  packages: () => api.get('/content/packages').then(d),
  savePackage: (id, body) => (id ? api.put('/content/packages/' + id, body) : api.post('/content/packages', body)).then(d),
  deletePackage: (id) => api.delete('/content/packages/' + id).then(d),
  offers: () => api.get('/content/offers').then(d),
  saveOffer: (id, body) => (id ? api.put('/content/offers/' + id, body) : api.post('/content/offers', body)).then(d),
  deleteOffer: (id) => api.delete('/content/offers/' + id).then(d),
  announceOffer: (id) => api.post('/content/offers/' + id + '/announce').then(d),
};
export const Share = {
  info: (params) => api.get('/results/share-info', { params }).then(d),
  share: (body) => api.post('/results/share', body).then(d),
};
export const Dicom = {
  studies: (params) => api.get('/dicom/studies', { params }).then(d),
  viewerUrl: (params) => api.get('/dicom/viewer-url', { params }).then(d),
};
export const AppSettings = { get: () => api.get('/app-settings').then(d) };
export const UserInsights = { get: (id) => api.get('/admin/users/' + id + '/insights').then(d) };

// Laravel reads nested bracket keys from multipart bodies, like the web dashboard does.
export function toFormData(data, form = new FormData(), parent) {
  if (data && typeof data === 'object' && !(data instanceof Date) && !data.uri) {
    Object.keys(data).forEach((k) => toFormData(data[k], form, parent ? `${parent}[${k}]` : k));
  } else if (parent) {
    form.append(parent, data == null ? '' : typeof data === 'object' ? data : String(data));
  }
  return form;
}
