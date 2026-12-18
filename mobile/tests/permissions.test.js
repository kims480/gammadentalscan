// Role / privilege matrix. Run: node tests/permissions.test.js
// permissions.js is an ES module used by Metro; load it here without a bundler.
const fs = require('fs');
const path = require('path');
const src = fs.readFileSync(path.join(__dirname, '../src/permissions.js'), 'utf8').replace(/^export /gm, '');
const P = new Function(src + '\nreturn { can, allowedStatusChanges, tabsFor, moreItemsFor, primaryRole };')();

const Y = true, N = false;
// capability -> [SUPER_ADMIN, DEVELOPER, ADMIN, CASHIER, RADIOLOGIST, DOCTOR, USER]
const MATRIX = {
  dashboard: [Y, Y, Y, Y, Y, Y, Y], notifications: [Y, Y, Y, Y, Y, Y, Y], profile: [Y, Y, Y, Y, Y, Y, Y],
  'requests.view': [Y, Y, Y, N, N, Y, N], 'requests.create': [Y, Y, Y, N, N, Y, N], 'requests.allScope': [Y, Y, Y, N, N, N, N],
  'requests.status': [Y, Y, Y, N, N, N, N], 'requests.cancelOwn': [N, N, N, N, N, Y, N],
  'requests.notes': [Y, Y, Y, N, N, Y, N], 'requests.notes.internal': [Y, Y, Y, N, N, N, N], 'requests.payment.edit': [Y, Y, Y, N, N, N, N],
  'requests.rate': [N, N, N, N, N, Y, N], 'requests.transfer': [Y, Y, Y, N, N, N, N],
  'patients.view': [Y, Y, Y, N, N, Y, N], 'patients.edit': [Y, Y, Y, N, N, Y, N], 'patients.documents': [Y, Y, Y, N, N, Y, N],
  'patients.assignDoctor': [Y, Y, Y, N, N, N, N], 'patients.delete': [Y, Y, Y, N, N, N, N],
  'doctors.view': [Y, Y, N, N, N, N, N], 'doctors.manage': [Y, Y, N, N, N, N, N], 'doctors.quickCreate': [Y, Y, Y, N, N, N, N],
  'users.view': [Y, Y, N, N, N, N, N], 'users.create': [Y, N, N, N, N, N, N], 'users.delete': [Y, N, N, N, N, N, N],
  messages: [Y, Y, Y, N, N, N, N], storage: [Y, Y, Y, N, N, N, N],
  billing: [Y, Y, Y, Y, N, N, N], 'billing.manage': [Y, Y, Y, N, N, N, N], 'billing.void': [Y, Y, N, N, N, N, N], 'pricing.view': [Y, Y, Y, Y, N, N, N],
  queue: [Y, Y, Y, N, N, N, N], 'loyalty.admin': [Y, Y, Y, N, N, N, N], 'loyalty.mine': [N, N, N, N, N, Y, N], content: [Y, Y, Y, N, N, N, N],
  'results.share': [Y, Y, Y, N, N, N, N], insights: [Y, Y, Y, N, N, N, N],
  scanroom: [Y, Y, Y, N, Y, N, N], 'scanroom.transfer': [Y, Y, Y, N, Y, N, N],
  'unknown.capability': [N, N, N, N, N, N, N],
};
const ROLES = ['SUPER_ADMIN', 'DEVELOPER', 'ADMIN', 'CASHIER', 'RADIOLOGIST', 'DOCTOR', 'USER'];

let fail = 0;
const check = (ok, name) => { if (!ok) { fail++; console.log('FAIL', name); } };

Object.entries(MATRIX).forEach(([cap, row]) => ROLES.forEach((r, i) => check(P.can([r], cap) === row[i], `${r} can ${cap} = ${row[i]}`)));

// multi-role users get the union
check(P.can(['USER', 'DOCTOR'], 'requests.create'), 'USER+DOCTOR can create');
check(!P.can(['USER', 'DOCTOR'], 'users.view'), 'USER+DOCTOR cannot see users');
check(P.can(['DOCTOR', 'ADMIN'], 'requests.status') && !P.can(['DOCTOR', 'ADMIN'], 'requests.cancelOwn'), 'admin+doctor uses admin rules');
check(!P.can([], 'dashboard') === false, 'dashboard open to signed-in');
check(!P.can(undefined, 'requests.view'), 'no roles -> nothing');

// status workflow
check(P.allowedStatusChanges(['DOCTOR'], 1).join() === '10', 'doctor can only cancel a dispatched request');
check(P.allowedStatusChanges(['DOCTOR'], 2).join() === '10', 'doctor can cancel an accepted request');
check(P.allowedStatusChanges(['DOCTOR'], 3).length === 0, 'doctor cannot cancel once processing');
check(P.allowedStatusChanges(['DOCTOR'], 4).length === 0, 'doctor cannot touch a done request');
check(P.allowedStatusChanges(['USER'], 1).length === 0, 'user never changes status');
check(P.allowedStatusChanges(['ADMIN'], 1).includes(2) && P.allowedStatusChanges(['ADMIN'], 1).includes(9), 'admin: dispatched -> accept / reject');
check(P.allowedStatusChanges(['ADMIN'], 5).join() === '4', 'admin: delivered can only step back');
check(P.allowedStatusChanges(['ADMIN'], 10).join() === '1', 'admin can reopen a canceled request');

// tabs and More menu per role
check(P.tabsFor(['SUPER_ADMIN']).join() === 'home,requests,patients,notifications,more', 'admin tabs');
check(P.tabsFor(['DOCTOR']).join() === 'home,requests,patients,notifications,more', 'doctor tabs');
check(P.tabsFor(['USER']).join() === 'home,notifications,profile,more', 'user tabs have no requests/patients');
const ids = (r) => P.moreItemsFor(r).map((i) => i.id).join();
check(ids(['SUPER_ADMIN']) === 'newRequest,addPatient,queue,scanRoom,billing,insurance,loyalty,offers,services,doctors,users,messages,storage,profile', 'super admin more menu: ' + ids(['SUPER_ADMIN']));
check(ids(['ADMIN']) === 'newRequest,addPatient,queue,scanRoom,billing,insurance,loyalty,offers,services,messages,storage,profile', 'admin more menu: ' + ids(['ADMIN']));
check(ids(['DOCTOR']) === 'newRequest,addPatient,rewards,profile', 'doctor more menu: ' + ids(['DOCTOR']));
check(ids(['USER']) === 'profile', 'user more menu: ' + ids(['USER']));
// cashier: billing and insurance only, no clinical screens
check(P.tabsFor(['CASHIER']).join() === 'home,billing,notifications,more', 'cashier tabs');
check(ids(['CASHIER']) === 'insurance,profile', 'cashier more menu: ' + ids(['CASHIER']));
['billing', 'pricing.view'].forEach((c) => check(P.can(['CASHIER'], c) && P.can(['ADMIN'], c) && !P.can(['DOCTOR'], c) && !P.can(['USER'], c), c + ' for billing roles only'));
['billing.manage', 'queue', 'content', 'loyalty.admin', 'results.share', 'requests.view', 'patients.view'].forEach((c) => check(!P.can(['CASHIER'], c), 'cashier cannot ' + c));
check(P.can(['ADMIN'], 'billing.manage') && !P.can(['ADMIN'], 'billing.void') && P.can(['DEVELOPER'], 'billing.void'), 'only owners void payments');
check(P.can(['DOCTOR'], 'loyalty.mine') && !P.can(['ADMIN'], 'loyalty.mine') && P.can(['ADMIN'], 'loyalty.admin'), 'doctor sees own rewards, admin sees the programme');
check(P.primaryRole(['USER', 'ADMIN']) === 'ADMIN' && P.primaryRole([]) === 'USER', 'primary role');

// radiologist: Dashboard, Scan room, Notifications, Profile - nothing else
check(P.tabsFor(['RADIOLOGIST']).join() === 'home,scanroom,notifications,profile', 'radiologist tabs: ' + P.tabsFor(['RADIOLOGIST']));
check(ids(['RADIOLOGIST']) === 'profile', 'radiologist more menu: ' + ids(['RADIOLOGIST']));
check(P.allowedStatusChanges(['RADIOLOGIST'], 1).length === 0, 'radiologist never changes request status');
check(P.primaryRole(['USER', 'RADIOLOGIST']) === 'RADIOLOGIST' && P.primaryRole(['RADIOLOGIST', 'DOCTOR']) === 'RADIOLOGIST', 'radiologist ranks above doctor and user');
// admins reach the scan room from More; a doctor who is also a radiologist keeps the doctor tabs and gets it in More
check(P.tabsFor(['ADMIN']).join() === 'home,requests,patients,notifications,more' && ids(['ADMIN']).includes('scanRoom'), 'admin: scan room in More');
check(P.tabsFor(['DOCTOR', 'RADIOLOGIST']).join() === 'home,requests,patients,notifications,more' && ids(['DOCTOR', 'RADIOLOGIST']).includes('scanRoom'), 'doctor+radiologist');
check(!ids(['DOCTOR']).includes('scanRoom') && !ids(['CASHIER']).includes('scanRoom'), 'no scan room for doctor / cashier');
// notes: staff add internal notes, a doctor only public ones; only the referring doctor rates; owners (not admins) manage doctors
check(P.can(['ADMIN', 'DOCTOR'], 'requests.rate') === false, 'admin+doctor rates nothing (admin rules)');
check(P.can(['ADMIN'], 'doctors.quickCreate') && !P.can(['ADMIN'], 'doctors.manage'), 'admin can quick-create a doctor but not manage the list');

console.log(fail ? `${fail} FAILED` : 'all permission checks passed');
process.exit(fail ? 1 : 0);
