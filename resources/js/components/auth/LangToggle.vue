<template>
  <div class="gs-lang" role="group" :aria-label="$t('login.language')">
    <button
      v-for="l in options"
      :key="l.code"
      type="button"
      class="gs-lang__btn"
      :class="{ 'gs-lang__btn--on': current === l.code }"
      :aria-pressed="current === l.code ? 'true' : 'false'"
      :lang="l.code"
      @click="select(l.code)"
    >
      {{ l.label }}
    </button>
  </div>
</template>

<script>
export default {
  name: "AuthLangToggle",
  data() {
    return {
      options: [
        { code: "en", label: "EN" },
        { code: "ar", label: "العربية" },
      ],
    };
  },
  computed: {
    current() {
      return this.$store.getters.lng === "ar" ? "ar" : "en";
    },
  },
  methods: {
    select(code) {
      if (code === this.current) return;
      const rtl = code === "ar";
      this.$vuetify.lang.current = code;
      this.$vuetify.rtl = rtl;
      this.$store.dispatch("changeLang", code);
      // the theme rtl flag is a toggle in the store: only flip when it differs
      const cfg = this.$store.getters["configM/getThemeMode"];
      if (cfg && !!cfg.rtl !== rtl) {
        this.$store.dispatch("configM/changeThemeRtl");
      }
      this.$root.$i18n.locale = code;
    },
  },
};
</script>

<style lang="scss">
.gs-lang {
  display: inline-flex;
  padding: 3px;
  border-radius: 999px;
  background: #eef3ee;
  border: 1px solid #d6e2d6;
}
.gs-lang__btn {
  min-height: 36px;
  min-width: 48px;
  padding: 0 14px;
  border: 0;
  border-radius: 999px;
  background: transparent;
  color: #3b4a3b;
  font-size: 14px;
  font-weight: 600;
  line-height: 1;
  font-family: inherit;
  cursor: pointer;
  transition: background 0.2s, color 0.2s;
}
.gs-lang__btn--on {
  background: #138012;
  color: #fff;
}
.gs-lang__btn:focus-visible {
  outline: 3px solid #4caf50;
  outline-offset: 2px;
}
</style>
