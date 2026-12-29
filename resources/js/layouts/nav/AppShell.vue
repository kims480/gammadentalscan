<template>
  <div class="gds-shell" :class="shellClasses">
    <!-- no href="#...": the document has a <base>, a hash link would reload the app -->
    <button type="button" class="gds-skip" @click="skipToContent">{{ $t("nav.ui.skipToContent") }}</button>
    <TopNav :class="sbClass" />
    <AppSidebar v-if="isAuth" />

    <v-main class="main-content-wrap gds-main" :class="sbClass">
      <div class="gds-page">
        <dash-bread-crumb />
        <div id="page-content" class="gds-content" :class="{ 'is-loading': overlay }" tabindex="-1">
          <template v-if="tabbed">
            <tab-pane
              v-for="t in openTabs"
              :key="t.key + '#' + t.version"
              :tab="t"
              :active="t.key === activeTab"
            />
          </template>
          <transition v-else name="page" mode="out-in">
            <router-view></router-view>
          </transition>
          <!-- loading veil: only the page area, so the menu, tabs and top bar stay usable -->
          <v-overlay absolute :value="overlay" :z-index="5" class="gds-content__veil">
            <logo-main></logo-main>
          </v-overlay>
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
              color="primary"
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
import { onNotice } from "@/services/uploadManager";
import { quickActions } from "@/layouts/menuConfig";
import TabPane from "@/layouts/nav/TabPane";
import { applyTheme, syncTheme, themeState } from "@/layouts/theme";
import { startLens } from "@/layouts/liquidGlass";
import { tabsState, startTabs, syncTab, clearTabs } from "@/layouts/nav/tabs";

// One shell for every signed-in layout (admin + doctor): header, sidebar,
// breadcrumb row, page content, slim footer and the floating quick actions.
export default {
  name: "AppShell",
  components: { TopNav, AppSidebar, DashBreadCrumb, appFooter, LogoMain, TabPane },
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
    // pages that get no tab (sign out, not found) still use the plain router view
    tabbed: () => tabsState.enabled && !!tabsState.active,
    openTabs: () => tabsState.list.filter((t) => t.opened),
    activeTab: () => tabsState.active,
    theme: () => themeState.name,
    // the glass edges are drawn for the bar and the sidebar that are on screen now
    glass() {
      return themeState.name === "glass" && (navState.desktop ? "desktop" : "small");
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
  watch: {
    $route(route) {
      syncTab(route);
    },
    glass: "drawGlass",
    theme() {
      applyTheme(this);
    },
  },
  created() {
    applyTheme(this);
    if (this.$store.getters.isAuth) syncTheme();
    this.stopViewport = watchViewport();
    startTabs(this.$router, this.$store.state.loggedInUserID);
    // an upload that had to wait for its destination says so when it starts again and when it is finished
    this.stopNotices = onNotice((task, kind) => {
      const t = this.$toasted;
      if (!t) return;
      const msg = kind === "resumed" ? task.label + " is reachable again. Uploading " + task.name + "..." : task.name + " reached " + task.label + ".";
      t[kind === "resumed" ? "info" : "success"](msg, { position: "bottom-right", duration: 6000 });
    });
  },
  mounted() {
    this.drawGlass();
  },
  beforeDestroy() {
    if (this.stopLens) this.stopLens();
    if (this.stopNotices) this.stopNotices();
    applyTheme(this, false);
    if (this.stopViewport) this.stopViewport();
    if (!this.$store.getters.isAuth) clearTabs(); // signed out
  },
  methods: {
    drawGlass() {
      if (this.stopLens) this.stopLens();
      this.stopLens = this.glass === "desktop" ? startLens() : null;
    },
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
