// Role / privilege model. It mirrors the server rules (Laravel `role:` middleware and the
// controllers' own checks) and the web dashboard menu (resources/js/layouts/menuConfig.js).
// The server stays the source of truth: this file only decides what the app SHOWS.

export const ROLES = ['SUPER_ADMIN', 'DEVELOPER', 'ADMIN', 'CASHIER', 'RADIOLOGIST', 'DOCTOR', 'USER'];
export const ADMIN_ROLES = ['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'];
export const BILLING_ROLES = ['SUPER_ADMIN', 'DEVELOPER', 'ADMIN', 'CASHIER'];
export const OWNER_ROLES = ['SUPER_ADMIN', 'DEVELOPER'];
export const SCANROOM_ROLES = ['SUPER_ADMIN', 'DEVELOPER', 'ADMIN', 'RADIOLOGIST']; // same as RADIOLOGIST_ROLES in the web menuConfig

// request status ids -> value sent to PUT /accept-request/{id} (same as the web dashboard)
export const STATUS = {
  1: { key: 'dispatched', action: 'Dispatched', color: '#1e88e5', icon: 'send' },
  2: { key: 'accepted', action: 'Accepted', color: '#00897b', icon: 'checkmark-circle' },
  3: { key: 'processing', action: 'On-Process', color: '#fb8c00', icon: 'time' },
  4: { key: 'done', action: 'Done', color: '#43a047', icon: 'flag' },
  5: { key: 'delivered', action: 'Delivered', color: '#1b5e20', icon: 'cube' },
  9: { key: 'rejected', action: 'Rejected', color: '#e53935', icon: 'close-circle' },
  10: { key: 'canceled', action: 'Canceled', color: '#757575', icon: 'ban' },
};
export const FLOW = [1, 2, 3, 4, 5];

const has = (roles, list) => (roles || []).some((r) => list.includes(r));

/** Highest role first (SUPER_ADMIN > DEVELOPER > ADMIN > CASHIER > RADIOLOGIST > DOCTOR > USER). */
export const primaryRole = (roles) => ROLES.find((r) => (roles || []).includes(r)) || 'USER';

export const isAdminTeam = (roles) => has(roles, ADMIN_ROLES);
export const isOwner = (roles) => has(roles, OWNER_ROLES);
export const isDoctor = (roles) => has(roles, ['DOCTOR']) && !isAdminTeam(roles);

/**
 * can(roles, capability) - every screen, button and tab asks this single function.
 * Capabilities are named after the thing the user wants to do.
 */
export function can(roles, capability) {
  const admin = isAdminTeam(roles);
  const owner = isOwner(roles);
  const doctor = has(roles, ['DOCTOR']);
  switch (capability) {
    case 'dashboard':
    case 'notifications':
    case 'profile':
      return true; // every signed-in role
    case 'requests.view': // admins see all, doctors only their own cases
    case 'patients.view':
    case 'patients.edit':
    case 'patients.documents':
    case 'requests.create':
      return admin || doctor;
    case 'requests.allScope': // all doctors' requests (not only own)
      return admin;
    case 'requests.status': // move a request through the workflow
      return admin;
    case 'requests.cancelOwn':
      return doctor && !admin;
    case 'patients.assignDoctor':
    case 'patients.delete':
      return admin;
    case 'doctors.view': // web menu: owners (the API also allows ADMIN to read)
    case 'doctors.manage': // edit a doctor, and New doctor on the Doctors page (web: owners)
      return owner;
    case 'doctors.quickCreate': // New doctor (no login) from the New request form: the API allows the whole admin team
      return admin;
    case 'requests.notes': // add notes tied to the request (doctors: public only)
      return admin || doctor;
    case 'requests.notes.internal': // internal notes are never shown to doctors
    case 'requests.payment.edit':
      return admin;
    case 'requests.rate': // the referring doctor rates a Done / Delivered request
      return doctor && !admin;
    case 'requests.transfer': // send a request to another branch (web request view)
      return admin;
    case 'scanroom': // Scan room screen
      return has(roles, SCANROOM_ROLES);
    case 'scanroom.transfer': // transfer the patient being scanned (API: owners, ADMIN, RADIOLOGIST)
      return has(roles, SCANROOM_ROLES);
    case 'users.view':
      return owner;
    case 'users.create':
    case 'users.delete':
      return has(roles, ['SUPER_ADMIN']);
    case 'messages':
    case 'storage':
      return admin;
    case 'billing': // invoices, payments, discounts, insurance companies and claims
      return has(roles, BILLING_ROLES);
    case 'billing.manage': // edit insurance companies, reopen claims (cashiers only collect and discount)
      return admin;
    case 'billing.void': // cancel a recorded payment
      return owner;
    case 'pricing.view': // prices are hidden from doctors
      return has(roles, BILLING_ROLES);
    case 'queue':
    case 'loyalty.admin':
    case 'content':
    case 'results.share':
      return admin;
    case 'loyalty.mine':
      return doctor && !admin;
    case 'insights':
      return admin;
    default:
      return false;
  }
}

/** Which statuses the signed-in role may set on a request that currently has `current`. */
export function allowedStatusChanges(roles, current) {
  if (can(roles, 'requests.status')) {
    const next = [];
    const i = FLOW.indexOf(current);
    if (i >= 0 && i < FLOW.length - 1) next.push(FLOW[i + 1]);
    if (i > 0) next.push(FLOW[i - 1]);
    if (current === 1 || current === 2 || current === 3) next.push(9);
    if (current !== 10 && current !== 5) next.push(10);
    if (current === 9 || current === 10) next.push(1);
    return [...new Set(next)];
  }
  if (can(roles, 'requests.cancelOwn') && [1, 2].includes(current)) return [10];
  return [];
}

/** Bottom tabs per role. `more` always exists and holds the rest. */
export function tabsFor(roles) {
  if (has(roles, ['CASHIER']) && !isAdminTeam(roles)) return ['home', 'billing', 'notifications', 'more'];
  // radiologist: Dashboard, Scan room, Notifications, Profile (nothing else; theme/language/logout live in Profile)
  if (has(roles, ['RADIOLOGIST']) && !isAdminTeam(roles) && !has(roles, ['DOCTOR'])) return ['home', 'scanroom', 'notifications', 'profile'];
  if (can(roles, 'requests.view')) {
    return ['home', 'requests', 'patients', 'notifications', 'more'];
  }
  return ['home', 'notifications', 'profile', 'more'];
}

/** Entries of the "More" screen for this role. */
export function moreItemsFor(roles) {
  const items = [];
  if (can(roles, 'requests.create')) items.push({ id: 'newRequest', icon: 'add-circle', to: 'NewRequest' });
  if (can(roles, 'patients.edit')) items.push({ id: 'addPatient', icon: 'person-add', to: 'PatientForm' });
  if (can(roles, 'queue')) items.push({ id: 'queue', icon: 'ticket', to: 'Queue' });
  if (can(roles, 'scanroom') && !tabsFor(roles).includes('scanroom')) items.push({ id: 'scanRoom', icon: 'scan', to: 'ScanRoom' });
  if (can(roles, 'billing') && can(roles, 'requests.view')) items.push({ id: 'billing', icon: 'receipt', to: 'Billing' });
  if (can(roles, 'billing')) items.push({ id: 'insurance', icon: 'shield-checkmark', to: 'Insurance' });
  if (can(roles, 'loyalty.mine')) items.push({ id: 'rewards', icon: 'gift', to: 'Loyalty' });
  if (can(roles, 'loyalty.admin')) items.push({ id: 'loyalty', icon: 'gift', to: 'Loyalty' });
  if (can(roles, 'content')) items.push({ id: 'offers', icon: 'pricetag', to: 'Offers' }, { id: 'services', icon: 'medkit', to: 'Services' });
  if (can(roles, 'doctors.view')) items.push({ id: 'doctors', icon: 'medkit', to: 'Doctors' });
  if (can(roles, 'users.view')) items.push({ id: 'users', icon: 'people', to: 'Users' });
  if (can(roles, 'messages')) items.push({ id: 'messages', icon: 'chatbubbles', to: 'Messages' });
  if (can(roles, 'storage')) items.push({ id: 'storage', icon: 'cloud', web: '/dashboard/admin/storage' });
  items.push({ id: 'profile', icon: 'person-circle', to: 'Profile' });
  return items;
}
