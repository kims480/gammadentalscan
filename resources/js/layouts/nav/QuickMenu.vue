<template>
  <v-menu v-model="open" offset-y :left="!$vuetify.rtl" :right="$vuetify.rtl" :close-on-content-click="true">
    <template v-slot:activator="{ on: menuOn, attrs }">
      <v-tooltip bottom :disabled="open">
        <template v-slot:activator="{ on: tipOn }">
          <v-btn
            class="gds-quick__btn"
            icon
            color="white"
            v-bind="attrs"
            :aria-label="$t('nav.ui.quickActions')"
            v-on="{ ...tipOn, ...menuOn }"
          >
            <v-icon>mdi-view-grid-outline</v-icon>
          </v-btn>
        </template>
        <span>{{ $t("nav.ui.quickActions") }}</span>
      </v-tooltip>
    </template>
    <div class="gds-quick">
      <router-link v-for="item in items" :key="item.label" :to="item.to" class="gds-quick__item">
        <span class="gds-quick__icon"><v-icon color="primary">{{ item.icon }}</v-icon></span>
        <span class="gds-quick__label">{{ $t(item.label) }}</span>
      </router-link>
    </div>
  </v-menu>
</template>

<script>
import { quickMenu } from "@/layouts/menuConfig";

export default {
  name: "QuickMenu",
  data: () => ({ open: false }),
  computed: {
    items() {
      const roles = this.$store.getters.userPermissions;
      return quickMenu(Array.isArray(roles) ? roles : []);
    },
  },
};
</script>

<style lang="scss">
.gds-quick {
  display: grid;
  grid-template-columns: repeat(2, 120px);
  gap: 4px;
  padding: 10px;
  background: var(--gds-surface);
}
.gds-quick__item {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  padding: 12px 6px;
  border-radius: 12px;
  color: #17211b !important;
  text-align: center;
  text-decoration: none !important;
  &:hover,
  &:focus-visible {
    background: #f0f6f2;
  }
}
.gds-quick__icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 44px;
  height: 44px;
  border-radius: 50%;
  background: #e8f3ec;
}
.gds-quick__label {
  font-size: 0.8125rem;
  line-height: 1.25;
}
</style>
