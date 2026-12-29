// Dashboard themes: light (green), dark (red) and liquid glass. The choice is saved on the
// user's account, with a copy in the browser so the page opens in the right theme. The signed-out
// pages keep their own look: the theme is applied only while the app shell is on screen.
import Vue from "vue";
import UserServices from "@/services/UserServices.js";

const KEY = "gds-theme";

// The names are also listed in ProfileController@theme. `label` is a translation key. Glass is built on the light palette (see sass/globals/_theme-glass.scss).
export const THEMES = [
    { name: "light", icon: "mdi-white-balance-sunny", label: "nav.ui.themeLight" },
    { name: "dark", icon: "mdi-weather-night", label: "nav.ui.themeDark" },
    { name: "glass", icon: "mdi-blur", label: "nav.ui.themeGlass" }
];

const known = name => (THEMES.some(t => t.name === name) ? name : "light");

const saved = () => {
    try {
        return known(localStorage.getItem(KEY));
    } catch (e) {
        return "light";
    }
};

export const themeState = Vue.observable({ name: saved() });

export function applyTheme(vm, on = true) {
    const name = on ? themeState.name : "light";
    vm.$vuetify.theme.dark = name === "dark";
    document.documentElement.setAttribute("data-theme", name);
}

// The app shell watches themeState and repaints.
function show(name) {
    themeState.name = known(name);
    try {
        localStorage.setItem(KEY, themeState.name);
    } catch (e) {
        // storage blocked: the account still has it
    }
}

let picks = 0; // choices made in this window
let saving = Promise.resolve();

// The user picked a theme: show it now, save it on the account. Rejects when it could not be saved.
export function setTheme(name) {
    picks++;
    show(name);
    const save = () => UserServices.saveTheme(themeState.name);
    saving = saving.then(save, save); // one at a time, so the last choice is the one that stays
    return saving;
}

// The account's theme, from GET /user. Empty = never chosen: use what this browser has stored
// (nothing after a sign-out, so the next person does not get the last one's theme).
export function adoptTheme(name) {
    if (name) show(name);
    else themeState.name = saved();
}

// A page that is opened while already signed in: the theme may have been changed on another device.
export function syncTheme() {
    const before = picks;
    return UserServices.user()
        .then(r => {
            // a choice made meanwhile wins, and an answer that arrives after signing out is dropped
            if (picks === before && localStorage.getItem("token")) adoptTheme(r.data.user.theme);
        })
        .catch(() => {});
}
