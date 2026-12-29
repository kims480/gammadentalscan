<template>
  <div class="gds-card pa-4">
    <div class="gds-h2">{{ $t("nav.ui.myTheme") }}</div>
    <div class="gds-caption mb-3">{{ $t("nav.ui.myThemeHint") }}</div>
    <div class="gds-theme-picker" role="group" :aria-label="$t('nav.ui.myTheme')">
      <v-btn
        v-for="t in themes"
        :key="t.name"
        :class="'gds-pick-' + t.name"
        :color="current === t.name ? 'primary' : undefined"
        :outlined="current !== t.name"
        :aria-pressed="String(current === t.name)"
        depressed
        @click="choose(t.name)"
      >
        <v-icon left>{{ t.icon }}</v-icon>{{ $t(t.label) }}
      </v-btn>
    </div>
  </div>
</template>

<script>
import { THEMES, themeState, setTheme } from "@/layouts/theme";
import { toast } from "@/pages/admin/content/helpers";

// The signed-in user's own theme: shown in Settings and in My profile, saved on their account.
export default {
  name: "ThemePicker",
  computed: {
    themes: () => THEMES,
    current: () => themeState.name,
  },
  methods: {
    choose(name) {
      setTheme(name)
        .then(() => toast(this, this.$t("nav.ui.themeSaved")))
        .catch(() => toast(this, this.$t("nav.ui.themeNotSaved"), true));
    },
  },
};
</script>

<style scoped>
.gds-theme-picker {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
