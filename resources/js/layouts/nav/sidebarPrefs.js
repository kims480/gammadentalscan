// Remembers the desktop sidebar mode ("expanded" | "rail") in localStorage.
// Every access is wrapped: storage can throw (private mode, blocked data).
const KEY = "gds.sidebar";

export function loadMode() {
    try {
        const v = window.localStorage.getItem(KEY);
        return v === "expanded" || v === "rail" ? v : null;
    } catch (e) {
        return null;
    }
}

export function saveMode(open) {
    try {
        window.localStorage.setItem(KEY, open ? "expanded" : "rail");
    } catch (e) {
        /* ignore */
    }
}

// default: expanded on >=1264px, rail on 960-1263px, closed drawer on phones
export function initialOpen() {
    const w = typeof window !== "undefined" ? window.innerWidth : 1280;
    // below 1264px the expanded panel would overlay the page: start as a rail
    if (w < 1264) return false;
    const saved = loadMode();
    if (saved) return saved === "expanded";
    return true;
}
