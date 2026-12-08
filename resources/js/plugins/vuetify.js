import Vue from "vue";
import Vuetify from "vuetify";

import { TiptapVuetifyPlugin } from "tiptap-vuetify";
import "tiptap-vuetify/dist/main.css";
import "@mdi/font/css/materialdesignicons.css"; // Ensure you are using css-loader
// Translation provided by Vuetify (typescript)
import ar from "vuetify/src/locale/ar";
import en from "vuetify/src/locale/en";
// import  from 'vuetify/src/locale/ar'
Vue.use(Vuetify);

// start in the saved language, so a reload in Arabic stays right-to-left
let saved = "en";
try {
    saved = localStorage.getItem("lang") === "ar" ? "ar" : "en";
} catch (e) {
    // storage blocked: English
}

const opts = {
    rtl: saved === "ar",
    // one green palette for every "primary" button, field focus and switch
    theme: {
        options: { customProperties: true },
        themes: {
            light: {
                primary: "#10762f",
                secondary: "#455a4d",
                accent: "#2e7d50",
                success: "#2e7d32",
                info: "#1769aa",
                warning: "#ef8b00",
                error: "#c62828"
            },
            // dark theme: red accent on near-black
            dark: {
                primary: "#c71f2d",
                secondary: "#6b6f7c",
                accent: "#e8404c",
                success: "#2e7d32",
                info: "#1769d0",
                warning: "#ef7b00",
                error: "#ff5252"
            }
        }
    },
    icons: {
        iconfont: "mdi" // default - only for display purposes
    },
    lang: {
        locales: { en, ar },
        current: saved
    }
};
Vue.use(TiptapVuetifyPlugin, {
    // the next line is important! You need to provide the Vuetify Object to this place.
    vuetify: Vuetify, // import { ar } from 'vuetify/src/locale/ar.ts';

    // optional, default to 'md' (default vuetify icons before v2.0.0)
    iconsGroup: "md"
});
export default new Vuetify(opts);
