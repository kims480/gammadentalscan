// Light (green) and dark (red) dashboard themes. The choice is per browser; the signed-out
// pages keep their own look, so the theme is applied only while the app shell is on screen.
import Vue from "vue";

const KEY = "gds-theme";

const saved = () => {
    try {
        return localStorage.getItem(KEY) === "dark";
    } catch (e) {
        return false;
    }
};

export const themeState = Vue.observable({ dark: saved() });

export function applyTheme(vm, on = true) {
    const dark = on && themeState.dark;
    vm.$vuetify.theme.dark = dark;
    document.documentElement.setAttribute("data-theme", dark ? "dark" : "light");
}

export function setDark(vm, dark) {
    themeState.dark = !!dark;
    try {
        localStorage.setItem(KEY, dark ? "dark" : "light");
    } catch (e) {
        // storage blocked: the choice lasts until reload
    }
    applyTheme(vm);
}
