// Data-driven navigation for the sidebar, breadcrumb and quick actions.
//
// Node shape:
//   { id, icon (mdi-*), label (i18n key or plain text), to: {name|path},
//     roles: [...]      -> visible only for these roles (omit = any signed-in role)
//     notRoles: [...]   -> hidden when the user has any of these roles
//     badge: { source: 'notifications' | 'pendingRequests' },
//     match: [routeName, ...]  -> extra route names that keep this link active
//                                 (edit/detail pages that are not in the menu)
//     children: [...] }
// Levels: 1 = group or link, 2 = link or sub-group, 3 = link.

export const ADMIN_ROLES = ["SUPER_ADMIN", "DEVELOPER", "ADMIN"];
export const OWNER_ROLES = ["SUPER_ADMIN", "DEVELOPER"];
export const DOCTOR_ROLES = ["DOCTOR"];
export const RADIOLOGIST_ROLES = ["SUPER_ADMIN", "DEVELOPER", "ADMIN", "RADIOLOGIST"];
export const BILLING_ROLES = [...ADMIN_ROLES, "CASHIER"];
const ROLE_PRIORITY = ["SUPER_ADMIN", "DEVELOPER", "ADMIN", "DOCTOR", "USER"];

export const MENU = [
    {
        id: "dashboard",
        icon: "mdi-view-dashboard-outline",
        label: "nav.item.dashboard",
        to: { name: "home" }
    },

    // ---- admin team --------------------------------------------------------
    {
        id: "requests",
        icon: "mdi-file-document-multiple-outline",
        label: "nav.item.requests",
        roles: ADMIN_ROLES,
        children: [
            {
                id: "requests-all",
                icon: "mdi-format-list-bulleted",
                label: "nav.item.allRequests",
                to: { name: "request-list" },
                match: ["request-view"]
            },
            {
                id: "requests-new",
                icon: "mdi-file-plus-outline",
                label: "nav.item.newRequest",
                to: { name: "request-new" }
            },
            {
                id: "requests-print",
                icon: "mdi-printer",
                label: "nav.item.printForms",
                to: { name: "request-print" }
            }
        ]
    },
    {
        id: "patients",
        icon: "mdi-account-heart-outline",
        label: "nav.item.patients",
        roles: ADMIN_ROLES,
        children: [
            {
                id: "patients-all",
                icon: "mdi-account-multiple-outline",
                label: "nav.item.allPatients",
                to: { name: "patients" },
                match: ["edit-patient", "admin-patients"]
            },
            {
                id: "patients-add",
                icon: "mdi-account-plus-outline",
                label: "nav.item.addPatient",
                to: { name: "add-patient" }
            }
        ]
    },
    {
        id: "doctors",
        icon: "mdi-doctor",
        label: "nav.item.doctors",
        roles: OWNER_ROLES,
        to: { name: "doctors" },
        match: ["doctor-show", "admin-doctors-name"]
    },
    {
        id: "queue",
        icon: "mdi-ticket-confirmation-outline",
        label: "nav.item.queue",
        roles: ADMIN_ROLES,
        to: { name: "queue" }
    },
    {
        id: "branches",
        icon: "mdi-source-branch",
        label: "nav.item.branches",
        roles: OWNER_ROLES,
        to: { name: "branches" }
    },
    {
        id: "radiologist",
        icon: "mdi-radiology-box-outline",
        label: "nav.item.radiologist",
        roles: RADIOLOGIST_ROLES,
        to: { name: "radiologist" }
    },
    {
        id: "billing",
        icon: "mdi-cash-multiple",
        label: "nav.item.billing",
        roles: BILLING_ROLES,
        children: [
            { id: "billing-invoices", icon: "mdi-receipt", label: "nav.item.invoices", to: { name: "billing" } },
            { id: "billing-insurance", icon: "mdi-shield-plus-outline", label: "nav.item.insurance", to: { name: "insurance" } }
        ]
    },
    {
        id: "storage",
        icon: "mdi-database-outline",
        label: "nav.item.resultsStorage",
        roles: RADIOLOGIST_ROLES,
        children: [
            {
                id: "storage-uploads",
                icon: "mdi-cloud-upload-outline",
                label: "nav.item.uploads",
                to: { name: "uploads" }
            },
            {
                id: "storage-file-check",
                icon: "mdi-database-search-outline",
                label: "nav.item.fileStorage",
                roles: ADMIN_ROLES,
                to: { name: "storage-files" }
            },
            {
                id: "storage-files",
                icon: "mdi-folder-multiple-outline",
                label: "nav.item.storage",
                roles: ADMIN_ROLES,
                children: [
                    {
                        id: "storage-browser",
                        icon: "mdi-folder-outline",
                        label: "nav.item.files",
                        to: { name: "storage" }
                    },
                    {
                        id: "storage-drive",
                        icon: "mdi-google-drive",
                        label: "nav.item.googleDrive",
                        to: { name: "gdrive" },
                        match: ["gdrive-test"]
                    }
                ]
            }
        ]
    },
    {
        id: "communication",
        icon: "mdi-message-text-outline",
        label: "nav.item.communication",
        roles: ADMIN_ROLES,
        children: [
            {
                id: "comm-notifications",
                icon: "mdi-bell-outline",
                label: "nav.item.notifications",
                to: { name: "notification" },
                badge: { source: "notifications" }
            },
            {
                id: "comm-messages",
                icon: "mdi-email-outline",
                label: "nav.item.messages",
                to: { name: "messages" }
            }
        ]
    },
    // ---- doctors -----------------------------------------------------------
    {
        id: "my-cases",
        icon: "mdi-file-document-multiple-outline",
        label: "nav.item.myCases",
        roles: DOCTOR_ROLES,
        notRoles: ADMIN_ROLES,
        children: [
            {
                id: "my-cases-new",
                icon: "mdi-file-plus-outline",
                label: "nav.item.newCase",
                to: { name: "doctor-request-new" }
            },
            {
                id: "my-cases-list",
                icon: "mdi-format-list-bulleted",
                label: "nav.item.casesList",
                to: { name: "doctor-request-list" },
                match: ["doctor-request-view", "doctor-request-show"]
            }
        ]
    },
    {
        id: "my-patients",
        icon: "mdi-account-heart-outline",
        label: "nav.item.myPatients",
        roles: DOCTOR_ROLES,
        notRoles: ADMIN_ROLES,
        children: [
            {
                id: "my-patients-list",
                icon: "mdi-account-multiple-outline",
                label: "nav.item.patientList",
                to: { name: "doctor-patients" },
                match: ["doctor-edit-patient"]
            },
            {
                id: "my-patients-add",
                icon: "mdi-account-plus-outline",
                label: "nav.item.addPatient",
                to: { name: "doctor-add-patient" }
            }
        ]
    },
    {
        id: "doctor-rewards",
        icon: "mdi-gift-outline",
        label: "nav.item.myRewards",
        roles: DOCTOR_ROLES,
        notRoles: ADMIN_ROLES,
        to: { name: "doctor-rewards" }
    },
    {
        id: "doctor-notifications",
        icon: "mdi-bell-outline",
        label: "nav.item.notifications",
        roles: DOCTOR_ROLES,
        notRoles: ADMIN_ROLES,
        to: { name: "doctor-notifications" },
        badge: { source: "notifications" }
    },

    // ---- everyone ----------------------------------------------------------
    {
        id: "notifications",
        icon: "mdi-bell-outline",
        label: "nav.item.notifications",
        notRoles: [...ADMIN_ROLES, ...DOCTOR_ROLES],
        to: { name: "notification" },
        badge: { source: "notifications" }
    },
    // not listed in the sidebar (opened from the account icons); kept for the breadcrumb
    {
        id: "profile",
        icon: "mdi-account-circle-outline",
        label: "nav.item.profile",
        hidden: true,
        to: { name: "profile" },
        match: ["user-profile", "admin-user-profile"]
    },

    // ---- administration: always last ---------------------------------------
    {
        id: "access",
        icon: "mdi-shield-account-outline",
        label: "nav.item.administration",
        roles: ADMIN_ROLES,
        children: [
            {
                id: "access-users-list",
                icon: "mdi-account-group-outline",
                label: "nav.item.userList",
                roles: OWNER_ROLES,
                to: { name: "users" },
                match: ["edit-user", "admin-users-name"]
            },
            {
                id: "access-users-add",
                icon: "mdi-account-plus-outline",
                label: "nav.item.addUser",
                roles: OWNER_ROLES,
                to: { name: "add-user" }
            },
            {
                id: "access-roles",
                icon: "mdi-account-key-outline",
                label: "nav.item.roles",
                roles: OWNER_ROLES,
                to: { name: "roles" }
            },
            {
                id: "access-settings",
                icon: "mdi-cog-outline",
                label: "nav.item.settings",
                roles: OWNER_ROLES,
                to: { name: "settings" }
            },
            {
                id: "access-integrations",
                icon: "mdi-connection",
                label: "nav.item.integrations",
                roles: OWNER_ROLES,
                to: { name: "integrations" }
            },
            {
                id: "access-deployment",
                icon: "mdi-rocket-launch-outline",
                label: "nav.item.deployment",
                roles: OWNER_ROLES,
                to: { name: "deployment-guide" }
            },
            {
                id: "content",
                icon: "mdi-bullhorn-outline",
                label: "nav.item.content",
                children: [
                    { id: "content-services", icon: "mdi-tooth-outline", label: "nav.item.services", to: { name: "services" } },
                    { id: "content-offers", icon: "mdi-tag-outline", label: "nav.item.offers", to: { name: "offers" } },
                    { id: "content-rating", icon: "mdi-star-circle-outline", label: "nav.item.points", to: { name: "points" }, match: ["points-crud"] }
                ]
            },
            {
                id: "storage-settings",
                icon: "mdi-swap-horizontal-circle-outline",
                label: "nav.item.storageSettings",
                to: { name: "storage-settings" }
            }
        ]
    }
];

const hasAny = (roles, wanted) => wanted.some(r => roles.includes(r));

function visible(node, roles) {
    if (node.roles && !hasAny(roles, node.roles)) return false;
    if (node.notRoles && hasAny(roles, node.notRoles)) return false;
    return true;
}

// Returns a pruned copy of the tree: hidden nodes are dropped and a group with
// no visible children disappears. Levels and parent ids are attached.
export function buildMenu(roles = [], tree = MENU) {
    const walk = (nodes, level, parentId) =>
        nodes
            .filter(n => visible(n, roles))
            .map(n => {
                const copy = Object.assign({}, n, { level, parentId });
                if (n.children) {
                    copy.children = walk(n.children, level + 1, n.id);
                }
                return copy;
            })
            .filter(n => !n.children || n.children.length > 0);
    return walk(tree, 1, null);
}

// flat list of every node (depth first) with its ancestor chain
export function flatten(tree) {
    const out = [];
    const walk = (nodes, trail) =>
        nodes.forEach(n => {
            const here = trail.concat(n);
            out.push({ node: n, trail: here });
            if (n.children) walk(n.children, here);
        });
    walk(tree, []);
    return out;
}

// Finds the active leaf for a route: a route-name match wins, otherwise the
// link whose path is the longest prefix of the current path.
export function resolveActive(tree, route, router) {
    if (!route) return { leaf: null, trail: [], exact: false };
    let best = null;
    let bestScore = -1;
    flatten(tree).forEach(({ node, trail }) => {
        if (!node.to || node.children) return;
        let score = -1;
        let exact = false;
        if (node.to.name && route.name === node.to.name) {
            score = 100000;
            exact = true;
        } else if (node.match && route.name && node.match.includes(route.name)) {
            score = 90000;
        } else if (router) {
            try {
                const p = router.resolve(node.to).route.path.replace(/\/+$/, "");
                const cur = route.path.replace(/\/+$/, "");
                if (p && (cur === p || cur.startsWith(p + "/"))) score = p.length;
            } catch (e) {
                /* unresolved link: ignore */
            }
        }
        if (score > bestScore) {
            bestScore = score;
            best = { leaf: node, trail, exact };
        }
    });
    return best || { leaf: null, trail: [], exact: false };
}

export function mainRole(roles = []) {
    return ROLE_PRIORITY.find(r => roles.includes(r)) || roles[0] || null;
}

export function isDoctorOnly(roles = []) {
    return roles.includes("DOCTOR") && !hasAny(roles, ADMIN_ROLES);
}

// Primary action of the top bar ("+ New request" / "New case")
export function primaryAction(roles = []) {
    if (hasAny(roles, ADMIN_ROLES)) {
        return { label: "nav.ui.newRequest", to: { name: "request-new" } };
    }
    if (roles.includes("DOCTOR")) {
        return { label: "nav.ui.newCase", to: { name: "doctor-request-new" } };
    }
    return null;
}

// Top bar "quick access" grid
export function quickMenu(roles = []) {
    const home = { label: "nav.ui.home", icon: "mdi-home-outline", to: { name: "home" } };
    if (hasAny(roles, ADMIN_ROLES)) {
        const owner = hasAny(roles, OWNER_ROLES);
        return [
            home,
            owner && { label: "nav.item.userList", icon: "mdi-account-check-outline", to: { name: "users" } },
            owner && { label: "nav.item.doctors", icon: "mdi-doctor", to: { name: "doctors" } },
            { label: "nav.item.patients", icon: "mdi-account-heart-outline", to: { name: "patients" } },
            { label: "nav.item.requests", icon: "mdi-file-document-multiple-outline", to: { name: "request-list" } },
            { label: "nav.item.billing", icon: "mdi-cash-multiple", to: { name: "billing" } },
            { label: "nav.item.storage", icon: "mdi-folder-multiple-outline", to: { name: "storage" } }
        ].filter(Boolean);
    }
    if (roles.includes("DOCTOR")) {
        return [
            home,
            { label: "nav.item.myPatients", icon: "mdi-account-heart-outline", to: { name: "doctor-patients" } },
            { label: "nav.item.casesList", icon: "mdi-file-document-multiple-outline", to: { name: "doctor-request-list" } },
            { label: "nav.item.newCase", icon: "mdi-file-plus-outline", to: { name: "doctor-request-new" } },
            { label: "nav.item.myRewards", icon: "mdi-gift-outline", to: { name: "doctor-rewards" } }
        ];
    }
    if (roles.includes("CASHIER")) {
        return [
            home,
            { label: "nav.item.invoices", icon: "mdi-receipt", to: { name: "billing" } },
            { label: "nav.item.insurance", icon: "mdi-shield-plus-outline", to: { name: "insurance" } }
        ];
    }
    return [home];
}

// Floating speed-dial entries (tooltip = i18n key, target = existing route name)
export function quickActions(roles = []) {
    if (isDoctorOnly(roles)) {
        return [
            { tooltip: "nav.item.dashboard", icon: "mdi-home", target: "home", color: "green" },
            { tooltip: "nav.item.myPatients", icon: "mdi-shield-account", target: "doctor-patients", color: "indigo" },
            { tooltip: "nav.item.casesList", icon: "mdi-file-document-edit", target: "doctor-request-list", color: "indigo" },
            { tooltip: "nav.item.addPatient", icon: "mdi-account-plus", target: "doctor-add-patient", color: "green" },
            { tooltip: "nav.item.newCase", icon: "mdi-file-plus", target: "doctor-request-new", color: "green" }
        ];
    }
    if (hasAny(roles, ADMIN_ROLES)) {
        return [
            { tooltip: "nav.item.dashboard", icon: "mdi-home", target: "home", color: "green" },
            { tooltip: "nav.item.patients", icon: "mdi-shield-account", target: "patients", color: "indigo" },
            { tooltip: "nav.item.requests", icon: "mdi-file-document-edit", target: "request-list", color: "indigo" },
            { tooltip: "nav.item.addPatient", icon: "mdi-account-plus", target: "add-patient", color: "green" },
            { tooltip: "nav.item.newRequest", icon: "mdi-file-plus", target: "request-new", color: "green" }
        ];
    }
    return [{ tooltip: "nav.item.dashboard", icon: "mdi-home", target: "home", color: "green" }];
}
