<template>
  <header id="main-header" class="topnav main-header gds-topbar" :class="{ 'gds-topbar--tabs': tabsOn }" role="banner">
    <div class="gds-topbar__inner">
      <!-- burger: click toggles / pins, hover opens the sidebar -->
      <div
        id="humburger-menu"
        role="button"
        tabindex="0"
        :title="$t('nav.ui.menu')"
        :aria-label="isSideNavOpen ? $t('nav.ui.closeMenu') : $t('nav.ui.openMenu')"
        aria-controls="gds-sidebar"
        :aria-expanded="isSideNavOpen ? 'true' : 'false'"
        :class="isSideNavOpen ? 'open' : ''"
        @click="onBurgerClick"
        @mouseenter="onBurgerEnter"
        @mouseleave="onBurgerLeave"
        @keydown.enter.prevent="onBurgerClick"
        @keydown.space.prevent="onBurgerClick"
      >
        <div class="btn-burger"></div>
      </div>

      <router-link class="navbar-brand gds-topbar__brand" to="/" aria-label="Gamma Dental Scan">
        <logo-main />
      </router-link>

      <top-tabs v-if="tabsOn" />

      <div class="header-part-right gds-topbar__right">
        <template v-if="isAuth">
          <SyncStatus />
          <UploadsBadge />
          <BranchSwitcher />
          <NotificationMenu @unread="onUnread" />

          <!-- primary action -->
          <template v-if="action">
            <v-btn
              :class="['gds-topbar__cta d-none', tabsOn ? 'd-lg-inline-flex' : 'd-sm-inline-flex']"
              depressed
              dark
              :to="action.to"
              :aria-label="$t(action.label)"
            >
              <v-icon left size="20">mdi-plus</v-icon>
              <span>{{ $t(action.label) }}</span>
            </v-btn>
            <v-tooltip bottom>
              <template v-slot:activator="{ on, attrs }">
                <v-btn
                  :class="['gds-topbar__plus', tabsOn ? 'd-lg-none' : 'd-sm-none']"
                  icon
                  color="white"
                  :to="action.to"
                  v-bind="attrs"
                  :aria-label="$t(action.label)"
                  v-on="on"
                >
                  <v-icon>mdi-plus-circle-outline</v-icon>
                </v-btn>
              </template>
              <span>{{ $t(action.label) }}</span>
            </v-tooltip>
          </template>

          <quick-menu />

          <v-tooltip bottom>
            <template v-slot:activator="{ on, attrs }">
              <v-btn
                class="d-none d-md-inline-flex"
                icon
                color="white"
                v-bind="attrs"
                :aria-label="$t('nav.ui.fullscreen')"
                v-on="on"
                @click="handleFullScreen"
              >
                <v-icon>mdi-fullscreen</v-icon>
              </v-btn>
            </template>
            <span>{{ $t("nav.ui.fullscreen") }}</span>
          </v-tooltip>

          <!-- appearance, language, settings -->
          <v-menu offset-y :left="!$vuetify.rtl" :right="$vuetify.rtl" min-width="230">
            <template v-slot:activator="{ on, attrs }">
              <v-btn class="gds-topbar__gear" icon color="white" v-bind="attrs" aria-label="Appearance and settings" title="Appearance and settings" v-on="on">
                <v-icon>mdi-cog-outline</v-icon>
              </v-btn>
            </template>
            <v-list dense class="gds-topbar__menu">
              <v-subheader>Theme</v-subheader>
              <v-list-item class="gds-theme-light" @click="theme(false)">
                <v-list-item-icon><v-icon>mdi-white-balance-sunny</v-icon></v-list-item-icon>
                <v-list-item-title>Light</v-list-item-title>
                <v-icon v-if="!dark" small>mdi-check</v-icon>
              </v-list-item>
              <v-list-item class="gds-theme-dark" @click="theme(true)">
                <v-list-item-icon><v-icon>mdi-weather-night</v-icon></v-list-item-icon>
                <v-list-item-title>Dark</v-list-item-title>
                <v-icon v-if="dark" small>mdi-check</v-icon>
              </v-list-item>
              <v-divider />
              <v-list-item @click="changeLocale">
                <v-list-item-icon><v-icon>mdi-translate</v-icon></v-list-item-icon>
                <v-list-item-title>{{ $t("nav.ui.language") }}</v-list-item-title>
              </v-list-item>
              <v-list-item v-if="owner" :to="{ name: 'settings' }">
                <v-list-item-icon><v-icon>mdi-tune</v-icon></v-list-item-icon>
                <v-list-item-title>Settings</v-list-item-title>
              </v-list-item>
            </v-list>
          </v-menu>

          <v-menu offset-y :left="!$vuetify.rtl" :right="$vuetify.rtl" min-width="230">
            <template v-slot:activator="{ on: menuOn, attrs }">
              <v-tooltip bottom>
                <template v-slot:activator="{ on: tipOn }">
                  <v-btn
                    class="gds-topbar__avatar"
                    icon
                    v-bind="attrs"
                    :aria-label="$t('nav.ui.account')"
                    v-on="{ ...tipOn, ...menuOn }"
                  >
                    <v-avatar size="36" color="green lighten-5">
                      <span class="green--text text--darken-4 gds-topbar__initials">{{ initials }}</span>
                    </v-avatar>
                  </v-btn>
                </template>
                <span>{{ $t("nav.ui.account") }}</span>
              </v-tooltip>
            </template>
            <v-list dense class="gds-topbar__menu">
              <v-list-item two-line>
                <v-list-item-content>
                  <v-list-item-title class="font-weight-bold">{{ username }}</v-list-item-title>
                  <v-list-item-subtitle>{{ email }}</v-list-item-subtitle>
                </v-list-item-content>
              </v-list-item>
              <v-divider />
              <v-list-item :to="{ name: 'profile' }">
                <v-list-item-icon><v-icon>mdi-account-circle-outline</v-icon></v-list-item-icon>
                <v-list-item-title>{{ $t("nav.ui.profile") }}</v-list-item-title>
              </v-list-item>
              <v-list-item :to="{ name: 'logout' }">
                <v-list-item-icon><v-icon>mdi-logout</v-icon></v-list-item-icon>
                <v-list-item-title>{{ $t("nav.ui.logout") }}</v-list-item-title>
              </v-list-item>
            </v-list>
          </v-menu>
        </template>
      </div>
    </div>
  </header>
</template>

<script>
import LogoMain from "@/components/LogoMainLoading"; // same animated logo as the loading veil
import NotificationMenu from "@/components/NotificationMenu";
import SyncStatus from "@/components/SyncStatus";
import UploadsBadge from "@/components/UploadsBadge";
import BranchSwitcher from "@/components/BranchSwitcher";
import Util from "@/utils";
import { mapGetters } from "vuex";
import { hoverOpen, scheduleClose, pin } from "@/layouts/sidebarHover";
import { isMobile } from "mobile-device-detect";
import { navBadges } from "@/layouts/nav/navBadges";
import { navState, watchViewport } from "@/layouts/nav/navState";
import { saveMode } from "@/layouts/nav/sidebarPrefs";
import { toggleLocale } from "@/layouts/nav/lang";
import { primaryAction } from "@/layouts/menuConfig";
import TopTabs from "@/layouts/nav/TopTabs";
import QuickMenu from "@/layouts/nav/QuickMenu";
import { tabsState } from "@/layouts/nav/tabs";
import { themeState, setDark } from "@/layouts/theme";

export default {
  name: "TopNav",
  components: {
    NotificationMenu,
    SyncStatus,
    UploadsBadge,
    BranchSwitcher,
    TopTabs,
    QuickMenu,
    "logo-main": LogoMain,
  },
  computed: {
    ...mapGetters(["isAuth", "loggedUser"]),
    tabsOn() {
      return this.isAuth && tabsState.enabled;
    },
    roles() {
      try {
        const r = this.$store.getters.userPermissions;
        return Array.isArray(r) ? r : [];
      } catch (e) {
        return [];
      }
    },
    action() {
      return primaryAction(this.roles);
    },
    dark: () => themeState.dark,
    owner() {
      return this.roles.some((r) => r === "SUPER_ADMIN" || r === "DEVELOPER");
    },
    isSideNavOpen() {
      return this.$store.getters["largeSidebarM/getSideBarToggleProperties"].isSideNavOpen;
    },
    username() {
      const u = this.loggedUser || {};
      return u.userName || u.name || "";
    },
    email() {
      return (this.loggedUser || {}).email || "";
    },
    initials() {
      return (
        String(this.username || "?")
          .trim()
          .split(/\s+/)
          .slice(0, 2)
          .map((p) => p.charAt(0))
          .join("")
          .toUpperCase() || "?"
      );
    },
  },
  created() {
    this.stopViewport = watchViewport();
  },
  beforeDestroy() {
    if (this.stopViewport) this.stopViewport();
  },
  methods: {
    handleFullScreen() {
      Util.toggleFullScreen();
    },
    changeLocale() {
      toggleLocale(this);
    },
    theme(dark) {
      setDark(this, dark);
    },
    onUnread(n) {
      navBadges.notifications = Number(n) || 0;
    },
    onBurgerEnter() {
      hoverOpen(isMobile);
    },
    onBurgerLeave() {
      scheduleClose();
    },
    onBurgerClick() {
      // a click on a hover-opened sidebar pins it open instead of closing it
      if (pin()) {
        if (navState.desktop) saveMode(true);
        return;
      }
      this.$store.dispatch("largeSidebarM/changeSidebarProperties");
    },
  },
};
</script>
