/**
 * Global fallback: gives every icon-only Vuetify button a native tooltip
 * (title attribute) so users always see what a button does.
 *
 * Usage (app.js): import autoTooltips from "@/plugins/autoTooltips"; Vue.use(autoTooltips);
 *
 * Order of the label: existing title (untouched) -> aria-label -> data-tip
 * -> mapped from the icon class (mdi-* / iconsmind i-*) -> visible text.
 * Works the same in RTL (native title tooltips follow the page direction).
 */
const MDI_LABELS = [
    [/(pencil|-edit|edit-|square-edit|file-edit)/, "Edit"],
    [/(delete|trash|-remove|remove-|close-circle|minus-circle)/, "Delete"],
    [/(plus|-add|add-|file-plus|folder-plus)/, "Add"],
    [/magnify|search/, "Search"],
    [/printer/, "Print"],
    [/(^|-)eye/, "View"],
    [/download|tray-arrow-down/, "Download"],
    [/upload|tray-arrow-up/, "Upload"],
    [/^close$|-close$|close-/, "Close"],
    [/check/, "Confirm"],
    [/^menu$|hamburger/, "Menu"],
    [/bell/, "Notifications"],
    [/translate/, "Change language"],
    [/home/, "Home"],
    [/account-circle|account-box/, "Profile / quick actions"],
    [/(^|-)account($|-)/, "Account"],
    [/content-save|floppy/, "Save"],
    [/refresh|reload|sync/, "Refresh"],
    [/cog|settings/, "Settings"],
    [/chevron-left|arrow-left/, "Previous"],
    [/chevron-right|arrow-right/, "Next"],
    [/chevron-up|arrow-up/, "Up"],
    [/chevron-down|arrow-down/, "Down"],
    [/dots-vertical|dots-horizontal/, "More options"],
    [/filter/, "Filter"],
    [/share/, "Share"],
    [/content-copy|clipboard/, "Copy"],
    [/send|email|mail/, "Send"],
    [/logout|exit/, "Logout"],
    [/cube|package-variant|apps|view-grid/, "Apps"],
    [/fullscreen|full-screen/, "Full screen"],
    [/information|help/, "Info"],
    [/image|camera/, "Image"],
    [/file/, "File"],
    [/star|heart/, "Favorite"],
    [/lock/, "Lock"]
];

const ICONSMIND_LABELS = [
    [/trash|delete|remove/i, "Delete"],
    [/pen|edit/i, "Edit"],
    [/^i-add|plus/i, "Add"],
    [/magnifi|search/i, "Search"],
    [/print/i, "Print"],
    [/eye/i, "View"],
    [/download/i, "Download"],
    [/close|x-?mark/i, "Close"],
    [/power/i, "Logout"],
    [/full-screen/i, "Full screen"],
    [/email|mail/i, "Email"],
    [/lock-user|user/i, "Profile"]
];

const SELECTOR = ".v-btn--icon, .v-btn--fab, .v-btn--round";

function labelFromIcon(btn) {
    const icons = btn.querySelectorAll("i, svg");
    for (let k = 0; k < icons.length; k++) {
        const cls = (icons[k].getAttribute("class") || "").split(/\s+/);
        for (let c = 0; c < cls.length; c++) {
            const name = cls[c];
            if (name.indexOf("mdi-") === 0) {
                const short = name.slice(4);
                for (let i = 0; i < MDI_LABELS.length; i++) {
                    if (MDI_LABELS[i][0].test(short)) return MDI_LABELS[i][1];
                }
            } else if (/^i-[A-Z]/.test(name)) {
                for (let i = 0; i < ICONSMIND_LABELS.length; i++) {
                    if (ICONSMIND_LABELS[i][0].test(name))
                        return ICONSMIND_LABELS[i][1];
                }
            }
        }
        // ligature icons: <i class="material-icons">edit</i>
        const text = (icons[k].textContent || "").trim();
        if (text && /^[a-z_]+$/.test(text)) {
            for (let i = 0; i < MDI_LABELS.length; i++) {
                if (MDI_LABELS[i][0].test(text)) return MDI_LABELS[i][1];
            }
        }
    }
    return null;
}

function applyTo(btn) {
    if (btn.hasAttribute("title")) return;
    let label =
        btn.getAttribute("aria-label") ||
        btn.getAttribute("data-tip") ||
        labelFromIcon(btn);
    if (!label) {
        const text = (btn.textContent || "").replace(/\s+/g, " ").trim();
        if (text && text.length <= 40) label = text;
    }
    if (label) btn.setAttribute("title", label);
}

function scan(root) {
    if (!root || root.nodeType !== 1) return;
    if (root.matches && root.matches(SELECTOR)) applyTo(root);
    const found = root.querySelectorAll ? root.querySelectorAll(SELECTOR) : [];
    for (let i = 0; i < found.length; i++) applyTo(found[i]);
}

export default {
    install(Vue) {
        if (typeof window === "undefined" || typeof document === "undefined") {
            return;
        }
        if (typeof MutationObserver === "undefined") return;
        let pending = false;
        const queue = new Set();
        const flush = () => {
            pending = false;
            queue.forEach(node => scan(node));
            queue.clear();
        };
        const schedule = () => {
            if (pending) return;
            pending = true;
            setTimeout(flush, 200);
        };
        const start = () => {
            scan(document.body);
            const observer = new MutationObserver(mutations => {
                for (let i = 0; i < mutations.length; i++) {
                    const m = mutations[i];
                    for (let j = 0; j < m.addedNodes.length; j++) {
                        if (m.addedNodes[j].nodeType === 1) {
                            queue.add(m.addedNodes[j]);
                        }
                    }
                }
                if (queue.size) schedule();
            });
            observer.observe(document.body, { childList: true, subtree: true });
        };
        if (document.body) start();
        else document.addEventListener("DOMContentLoaded", start);
    }
};
