import { myApiClient } from "@/services/ServicesConst";

export const ROLE_META = {
    SUPER_ADMIN: { color: "#b71c1c", bg: "#ffebee", icon: "mdi-shield-crown-outline", label: "Super admin" },
    DEVELOPER: { color: "#4527a0", bg: "#ede7f6", icon: "mdi-code-braces", label: "Developer" },
    ADMIN: { color: "#0b3d0b", bg: "#e8f5e9", icon: "mdi-shield-account-outline", label: "Admin" },
    DOCTOR: { color: "#01579b", bg: "#e1f5fe", icon: "mdi-doctor", label: "Doctor" },
    USER: { color: "#455a64", bg: "#eceff1", icon: "mdi-account-outline", label: "User" }
};

const CASHIER = { color: "#4e342e", bg: "#efebe9", icon: "mdi-cash-register", label: "Cashier" };

export function roleMeta(name) {
    if (name === "CASHIER") return CASHIER;
    return (
        ROLE_META[name] || {
            color: "#37474f",
            bg: "#eceff1",
            icon: "mdi-account-key-outline",
            label: String(name || "").replace(/_/g, " ")
        }
    );
}

export function initials(name) {
    const parts = String(name || "")
        .trim()
        .split(/\s+/)
        .filter(Boolean);
    if (!parts.length) return "?";
    return (parts[0][0] + (parts.length > 1 ? parts[parts.length - 1][0] : "")).toUpperCase();
}

export function slug(name) {
    return String(name || "user").trim().replace(/\s+/g, "-") || "user";
}

export function toNames(list) {
    if (!list) return [];
    const arr = Array.isArray(list) ? list : Object.values(list);
    return arr.map(r => (r && typeof r === "object" ? r.name : r)).filter(Boolean);
}

/** Group permission names by module (the first word of "module_action", "module.action", "module-action" ...). */
export function groupPermissions(names) {
    const groups = {};
    toNames(names).forEach(n => {
        const parts = String(n).split(/[._:\-\s]+/).filter(Boolean);
        const key = parts.length > 1 ? parts[0].toLowerCase() : "general";
        (groups[key] = groups[key] || []).push(n);
    });
    return Object.keys(groups)
        .sort((a, b) => (a === "general") - (b === "general") || a.localeCompare(b))
        .map(key => ({ key, items: groups[key].sort() }));
}

export function passwordStrength(pw) {
    const v = pw || "";
    if (!v) return { score: 0, label: "", color: "grey" };
    let s = 0;
    if (v.length >= 8) s++;
    if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
    if (/\d/.test(v)) s++;
    if (/[^A-Za-z0-9]/.test(v) || v.length >= 12) s++;
    const map = [
        { label: "Too weak", color: "red" },
        { label: "Weak", color: "orange" },
        { label: "Fair", color: "amber" },
        { label: "Good", color: "light-green" },
        { label: "Strong", color: "green" }
    ];
    return Object.assign({ score: s }, map[s]);
}

/** Field errors out of a 406/422 payload: { field: "message" } */
export function fieldErrors(err) {
    const d = err && err.response && err.response.data;
    const raw = d && (d.errors || d.error);
    const out = {};
    if (raw && typeof raw === "object") {
        Object.keys(raw).forEach(k => {
            out[k] = Array.isArray(raw[k]) ? raw[k][0] : String(raw[k]);
        });
    }
    return out;
}

/**
 * Flip a user's active flag without touching anything else. The update endpoint syncs roles and
 * permissions from the payload, so the current ones are fetched first and sent back unchanged.
 */
export async function setUserActive(store, id, active) {
    const res = await myApiClient.get("users/" + id);
    const u = res.data.user || {};
    const entries = [
        ["name", u.name],
        ["email", u.email],
        ["phone", u.phone],
        ["whatsapp", u.whatsapp],
        ["active", active ? "1" : "0"],
        ["userRoles", toNames(res.data.roles)],
        ["userPermissions", toNames(res.data.permissions)]
    ];
    return store.dispatch("users/userUpdate", { id, formData: entries });
}
