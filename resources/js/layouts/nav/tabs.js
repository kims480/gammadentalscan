// "Open pages in tabs" (Administration > Settings): every page visited gets its own closable tab
// in the top bar and keeps its content while another tab is shown.
import Vue from "vue";
import api, { myApiClient } from "@/services/ServicesConst.js";

const MAX_TABS = 15;
const LIST_KEY = "gds.tabs";
const FLAG_KEY = "gds.pageTabs";
const NO_TAB = ["logout", "sign-in", "sign-in-n", "login", "loginclean", "register", "forgot", "reset-password", "404", "full-request"];

export const tabsState = Vue.observable({
    enabled: localStorage.getItem(FLAG_KEY) === "1",
    list: [],
    titles: {}, // key -> name of the record shown, set by the page once it is loaded
    active: null
});

const panes = {}; // key -> mounted TabPane (not reactive on purpose)
let router = null;
let userId = null;

export const registerPane = (key, vm) => (panes[key] = vm);
export const unregisterPane = (key, vm) => {
    if (panes[key] === vm) delete panes[key];
};

// forms that track their changes expose `dirty`
const isDirty = vm => !!vm && (vm.dirty === true || vm.$children.some(isDirty));
export const hasUnsaved = tab => isDirty(panes[tab.key]);

const keyOf = route => route.path.replace(/(.)\/+$/, "$1");

export const titleOf = route => tabsState.titles[keyOf(route)] || "";
export const setTabTitle = (path, title) => {
    if (title) Vue.set(tabsState.titles, keyOf({ path }), title);
};
// the page is about to move to another address of the same record
export const dropTab = path => {
    tabsState.list = tabsState.list.filter(t => t.key !== keyOf({ path }));
};

const make = route => ({
    key: keyOf(route),
    route,
    opened: false, // the page is only created when its tab is first shown
    stale: false, // something was saved since this tab was last entered
    touched: false, // something was typed in it
    version: 0, // bumping it rebuilds the page
    used: 0,
    scroll: 0
});

function persist() {
    try {
        sessionStorage.setItem(LIST_KEY, JSON.stringify({ user: userId, list: tabsState.list.map(t => t.route.fullPath) }));
    } catch (e) {
        /* storage blocked: tabs just do not survive a reload */
    }
}

function restore() {
    try {
        const saved = JSON.parse(sessionStorage.getItem(LIST_KEY) || "null");
        if (!saved || saved.user !== userId) return;
        saved.list.forEach(path => {
            const route = router.resolve(path).route;
            if (route.matched.length && !NO_TAB.includes(route.name) && !tabsState.list.some(t => t.key === keyOf(route))) {
                tabsState.list.push(make(route));
            }
        });
    } catch (e) {
        /* ignore a corrupt list */
    }
}

export function syncTab(route) {
    if (!tabsState.enabled || !route.matched.length || NO_TAB.includes(route.name)) {
        tabsState.active = null;
        return;
    }
    const key = keyOf(route);
    const entering = tabsState.active !== key;
    let tab = tabsState.list.find(t => t.key === key);
    if (!tab) {
        tab = make(route);
        tabsState.list.push(tab);
    } else if (entering && tab.stale && !tab.touched && !hasUnsaved(tab)) {
        tab.version++; // show what was saved elsewhere
    }
    if (entering) {
        const leaving = tabsState.list.find(t => t.key === tabsState.active);
        if (leaving) leaving.scroll = window.pageYOffset;
        tab.stale = false;
    }
    tab.route = route;
    tab.opened = true;
    tab.used = Date.now();
    tabsState.active = key;

    while (tabsState.list.length > MAX_TABS) {
        const old = tabsState.list
            .filter(t => t.key !== key && !hasUnsaved(t))
            .sort((a, b) => a.used - b.used)[0];
        if (!old) break;
        tabsState.list.splice(tabsState.list.indexOf(old), 1);
    }
    persist();
    if (entering) {
        const top = tab.scroll;
        Vue.nextTick(() => setTimeout(() => {
            window.scrollTo(0, top);
            window.dispatchEvent(new Event("resize")); // charts measure themselves again
        }, 60));
    }
}

const confirmDiscard = (vm, text) => vm.$gds.confirm({ title: "Discard changes?", text, confirmText: "Discard", danger: true });

export async function closeTabs(vm, keys) {
    const closing = tabsState.list.filter(t => keys.includes(t.key));
    if (closing.some(hasUnsaved) && !(await confirmDiscard(vm, "Unsaved changes in the closed tab will be lost."))) return;

    const index = tabsState.list.findIndex(t => t.key === tabsState.active);
    const keep = tabsState.list.filter(t => !keys.includes(t.key));
    const activeClosed = keys.includes(tabsState.active);
    // the neighbour that slides into the closed tab's place
    const next = activeClosed ? keep[Math.min(tabsState.list.slice(0, index).filter(t => !keys.includes(t.key)).length, keep.length - 1)] : null;
    tabsState.list = keep;
    persist();
    if (activeClosed) {
        tabsState.active = null;
        router.push(next ? next.route.fullPath : { name: "home" }).catch(() => syncTab(router.currentRoute));
    }
}

export async function reloadTab(vm, key) {
    const tab = tabsState.list.find(t => t.key === key);
    if (!tab) return;
    if (hasUnsaved(tab) && !(await confirmDiscard(vm, "Reloading this tab loses its unsaved changes."))) return;
    tab.touched = false;
    tab.version++;
}

export function setEnabled(on) {
    tabsState.enabled = !!on;
    localStorage.setItem(FLAG_KEY, on ? "1" : "0");
    if (on) {
        if (router) syncTab(router.currentRoute);
    } else {
        clearTabs();
    }
}

export function clearTabs() {
    tabsState.list = [];
    tabsState.active = null;
    sessionStorage.removeItem(LIST_KEY);
}

export function startTabs(appRouter, user) {
    router = appRouter;
    userId = user || null;
    if (tabsState.enabled && !tabsState.list.length) restore();
    syncTab(router.currentRoute);
    myApiClient
        .get("app-settings", { silent: true })
        .then(r => {
            if (!!r.data.page_tabs !== tabsState.enabled) setEnabled(r.data.page_tabs);
        })
        .catch(() => {});
}

// after a save, the other tabs are rebuilt when they are next opened
const NOT_A_SAVE = /pricing\/quote|notification|sanctum|\/test$/i;
const watchSaves = response => {
    const { method, url } = response.config || {};
    if (["post", "put", "patch", "delete"].includes(method) && !NOT_A_SAVE.test(url || "")) {
        tabsState.list.forEach(t => {
            t.stale = true;
            if (t.key === tabsState.active) t.touched = false;
        });
    }
    return response;
};
[myApiClient, api.apiClient].forEach(client => client && client.interceptors.response.use(watchSaves));
