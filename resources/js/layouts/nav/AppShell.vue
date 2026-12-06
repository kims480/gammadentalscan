<template>
  <div class="gds-shell" :class="shellClasses">
    <!-- no href="#...": the document has a <base>, a hash link would reload the app -->
    <button type="button" class="gds-skip" @click="skipToContent">{{ $t("nav.ui.skipToContent") }}</button>
    <TopNav />
    <AppSidebar v-if="isAuth" />

    <v-main class="main-content-wrap gds-main" :class="sbClass">
      <div class="gds-page">
        <dash-bread-crumb />
        <div id="page-content" class="gds-content" tabindex="-1">
          <transition name="page" mode="out-in">
            <router-view></router-view>
          </transition>
        </div>
      </div>
    </v-main>

    <appFooter :class="sbClass" />

    <!-- quick actions: desktop only -->
    <v-speed-dial
      v-if="desktop && isAuth"
      v-model="fab"
      fixed
      bottom
      :right="!$vuetify.rtl"
      :left="$vuetify.rtl"
      direction="top"
      transition="slide-y-reverse-transition"
      class="gds-fab"
    >
      <template v-slot:activator>
        <v-tooltip :left="!$vuetify.rtl" :right="$vuetify.rtl">
          <template v-slot:activator="{ on, attrs }">
            <v-btn
              v-model="fab"
              color="green darken-3"
              dark
              fab
              v-bind="attrs"
              :aria-label="$t('nav.ui.quickActions')"
              v-on="on"
            >
              <v-icon v-if="fab">mdi-close</v-icon>
              <v-icon v-else>mdi-lightning-bolt</v-icon>
            </v-btn>
          </template>
          <span>{{ fab ? $t("nav.ui.close") : $t("nav.ui.quickActions") }}</span>
        </v-tooltip>
      </template>
      <v-tooltip v-for="(item, i) in fabItems" :key="i" :left="!$vuetify.rtl" :right="$vuetify.rtl">
        <template v-slot:activator="{ on, attrs }">
          <v-btn
            fab
            dark
            small
            :color="item.color"
            v-bind="attrs"
            :aria-label="$t(item.tooltip)"
            v-on="on"
            @click="go(item.target)"
          >
            <v-icon>{{ item.icon }}</v-icon>
          </v-btn>
        </template>
        <span>{{ $t(item.tooltip) }}</span>
      </v-tooltip>
      <v-tooltip :left="!$vuetify.rtl" :right="$vuetify.rtl">
        <template v-slot:activator="{ on, attrs }">
          <v-btn
            fab
            dark
            small
            color="blue"
            v-bind="attrs"
            :aria-label="$t('nav.ui.language')"
            v-on="on"
            @click="changeLocale"
          >
            <v-icon>mdi-google-translate</v-icon>
          </v-btn>
        </template>
        <span>{{ $t("nav.ui.language") }}</span>
      </v-tooltip>
    </v-speed-dial>

    <v-overlay :value="overlay">
      <logo-main></logo-main>
    </v-overlay>
  </div>
</template>

<script>
import { mapGetters } from "vuex";
import TopNav from "@/layouts/partials/TopNav";
import AppSidebar from "@/layouts/nav/AppSidebar";
import DashBreadCrumb from "@/components/dashBreadCrumb";
import appFooter from "@/layouts/common/footerVtfy";
import LogoMain from "@/components/LogoMainLoading";
import { hoverState } from "@/layouts/sidebarHover";
import { navState, watchViewport } from "@/layouts/nav/navState";
import { toggleLocale } from "@/layouts/nav/lang";
import { quickActions } from "@/layouts/menuConfig";

// One shell for every signed-in layout (admin + doctor): header, sidebar,
// breadcrumb row, page content, slim footer and the floating quick actions.
export default {
  name: "AppShell",
  components: { TopNav, AppSidebar, DashBreadCrumb, appFooter, LogoMain },
  data: () => ({ fab: false }),
  computed: {
    ...mapGetters({ isAuth: "isAuth", overlay: "isOverlay" }),
    roles() {
      try {
        const r = this.$store.getters.userPermissions;
        return Array.isArray(r) ? r : [];
      } catch (e) {
        return [];
      }
    },
    fabItems() {
      return quickActions(this.roles);
    },
    desktop() {
      return navState.desktop;
    },
    isSideNavOpen() {
      return this.$store.getters["largeSidebarM/getSideBarToggleProperties"].isSideNavOpen;
    },
    // content margin follows the sidebar: expanded pushes the page only on wide
    // screens and when pinned; otherwise the 72px rail is reserved (no jump)
    sbClass() {
      if (!navState.desktop || !this.isAuth) return "gds-sb-none";
      const pushed = this.isSideNavOpen && navState.wide && !hoverState.hoverOpened;
      return pushed ? "gds-sb-expanded" : "gds-sb-rail";
    },
    shellClasses() {
      return { "gds-shell--anon": !this.isAuth };
    },
  },
  created() {
    this.stopViewport = watchViewport();
  },
  beforeDestroy() {
    if (this.stopViewport) this.stopViewport();
  },
  methods: {
    skipToContent() {
      const el = document.getElementById("page-content");
      if (el) el.focus();
    },
    go(name) {
      this.fab = false;
      this.$router.push({ name }).catch(() => {});
    },
    changeLocale() {
      toggleLocale(this);
    },
  },
};
</script>
