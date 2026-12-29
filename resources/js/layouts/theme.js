// Dashboard themes: light (green), dark (red) and liquid glass. The choice is per browser; the
// signed-out pages keep their own look, so the theme is applied only while the app shell is on screen.
import Vue from "vue";

const KEY = "gds-theme";

// `label` is a translation key. Glass is built on the light palette (see sass/globals/_theme-glass.scss).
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

export function setTheme(vm, name) {
    themeState.name = known(name);
    try {
        localStorage.setItem(KEY, themeState.name);
    } catch (e) {
        // storage blocked: the choice lasts until reload
    }
    applyTheme(vm);
}
