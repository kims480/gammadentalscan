// Switches EN <-> AR the same way the auth LangToggle does.
export function toggleLocale(vm) {
    const code = vm.$store.getters.lng === "ar" ? "en" : "ar";
    const rtl = code === "ar";
    vm.$vuetify.lang.current = code;
    vm.$vuetify.rtl = rtl;
    vm.$store.dispatch("changeLang", code);
    // the theme rtl flag is a toggle in the store: only flip when it differs
    const cfg = vm.$store.getters["configM/getThemeMode"];
    if (cfg && !!cfg.rtl !== rtl) vm.$store.dispatch("configM/changeThemeRtl");
    vm.$root.$i18n.locale = code;
}
