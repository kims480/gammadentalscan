<template>
  <div class="gds-sb-root">
    <!-- scrim (phones / tablets) -->
    <transition name="gds-fade">
      <div v-if="drawerOpen" class="gds-sb__scrim" aria-hidden="true" @click="closeDrawer()"></div>
    </transition>

    <aside
      id="gds-sidebar"
      ref="aside"
      class="gds-sb"
      :class="{
        'is-rail': rail,
        'is-drawer': !desktop,
        'is-open': isSideNavOpen,
        'is-hover': hoverOpened,
        'is-overlay': desktop && isSideNavOpen && (!wide || hoverOpened),
        'is-rtl': isRtl,
      }"
      :aria-label="$t('nav.ui.mainNavigation')"
      :aria-hidden="!desktop && !isSideNavOpen ? 'true' : null"
      tabindex="-1"
      @mouseenter="onAsideEnter"
      @mouseleave="onAsideLeave"
      @keydown="onAsideKey"
      @touchstart.passive="onTouchStart"
      @touchend.passive="onTouchEnd"
    >
      <!-- brand strip -->
      <div class="gds-sb__brand">
        <router-link :to="{ name: 'home' }" aria-label="Gamma Dental Scan" @click.native="onNavigate()">
          <img class="gds-sb__logo" :src="logo" alt="Gamma Dental Scan" height="46" />
        </router-link>
        <v-tooltip v-if="!desktop" bottom>
          <template v-slot:activator="{ on, attrs }">
            <v-btn
              ref="closeBtn"
              icon
              dark
              v-bind="attrs"
              :aria-label="$t('nav.ui.closeMenu')"
              v-on="on"
              @click="closeDrawer(true)"
            >
              <v-icon>mdi-close</v-icon>
            </v-btn>
          </template>
          <span>{{ $t("nav.ui.closeMenu") }}</span>
        </v-tooltip>
      </div>

      <!-- animated hamburger: expand / collapse (desktop) -->
      <div v-if="desktop" class="gds-sb__burgerrow">
        <button
          type="button"
          class="gds-burger"
          :class="{ 'is-open': isSideNavOpen && !hoverOpened }"
          :aria-label="isSideNavOpen && !hoverOpened ? $t('nav.ui.collapse') : $t('nav.ui.expand')"
          :aria-expanded="isSideNavOpen ? 'true' : 'false'"
          aria-controls="gds-sidebar"
          @click="toggleMode"
          @mouseenter="onTip($event, isSideNavOpen && !hoverOpened ? $t('nav.ui.collapse') : $t('nav.ui.expand'))"
          @mouseleave="onRailLeave()"
        >
          <span class="gds-burger__bars" aria-hidden="true"><i></i><i></i><i></i></span>
        </button>
      </div>

      <!-- search -->
      <div class="gds-sb__search">
        <label v-if="!rail" class="gds-sb__searchbox">
          <v-icon size="18" aria-hidden="true">mdi-magnify</v-icon>
          <input
            ref="search"
            v-model="query"
            type="text"
            role="searchbox"
            autocomplete="off"
            spellcheck="false"
            :placeholder="$t('nav.ui.searchPlaceholder')"
            :aria-label="$t('nav.ui.search')"
            @keydown.down.prevent="focusFirst"
            @keydown.enter.prevent="goFirstMatch"
            @keydown.esc.stop.prevent="clearSearch"
          />
          <button
            v-if="query"
            type="button"
            class="gds-sb__clear"
            :aria-label="$t('nav.ui.clearSearch')"
            @click="clearSearch"
          >
            <v-icon size="16">mdi-close-circle</v-icon>
          </button>
        </label>
        <button
          v-else
          type="button"
          class="gds-sb__railsearch"
          :aria-label="$t('nav.ui.search')"
          @click="openForSearch"
          @mouseenter="onTip($event, $t('nav.ui.search'))"
          @mouseleave="onRailLeave()"
        >
          <v-icon size="22">mdi-magnify</v-icon>
        </button>
      </div>

      <!-- menu -->
      <nav class="gds-sb__scroll" :aria-label="$t('nav.ui.mainNavigation')">
        <ul class="gds-nav gds-nav--tree" role="tree" :aria-label="$t('nav.ui.mainNavigation')" @keydown="onTreeKey">
          <nav-item v-for="n in visibleTree" :key="n.id" :node="n" />
        </ul>
        <p v-if="query && !visibleTree.length" class="gds-sb__empty" role="status">
          {{ $t("nav.ui.noResults") }}
        </p>
      </nav>

      <!-- footer: user card, then collapse / expand (desktop) -->
      <div class="gds-sb__foot">
      <!-- user card -->
      <div class="gds-sb__user">
        <router-link :to="{ name: 'profile' }" class="gds-sb__avatar" :aria-label="$t('nav.ui.profile')" @click.native="onNavigate()">
          <img v-if="userPhoto" :src="userPhoto" alt="" />
          <span v-else>{{ initials }}</span>
        </router-link>
        <div class="gds-sb__who">
          <div v-marquee class="gds-sb__name"><span class="gds-nav__text">{{ userName }}</span></div>
          <span v-if="roleLabel" class="gds-sb__role">{{ roleLabel }}</span>
        </div>
        <div class="gds-sb__quick">
          <v-tooltip bottom>
            <template v-slot:activator="{ on, attrs }">
              <v-btn
                icon
                small
                dark
                :to="{ name: 'profile' }"
                v-bind="attrs"
                :aria-label="$t('nav.ui.profile')"
                v-on="on"
                @click="onNavigate()"
              >
                <v-icon size="20">mdi-account-circle-outline</v-icon>
              </v-btn>
            </template>
            <span>{{ $t("nav.ui.profile") }}</span>
          </v-tooltip>
          <v-tooltip bottom>
            <template v-slot:activator="{ on, attrs }">
              <v-btn
                icon
                small
                dark
                :to="{ name: 'logout' }"
                v-bind="attrs"
                :aria-label="$t('nav.ui.logout')"
                v-on="on"
              >
                <v-icon size="20">mdi-logout</v-icon>
              </v-btn>
            </template>
            <span>{{ $t("nav.ui.logout") }}</span>
          </v-tooltip>
        </div>
      </div>
        <button
          v-if="desktop"
          type="button"
          class="gds-sb__toggle"
          :aria-label="isSideNavOpen && !hoverOpened ? $t('nav.ui.collapse') : $t('nav.ui.expand')"
          :aria-expanded="isSideNavOpen ? 'true' : 'false'"
          aria-controls="gds-sidebar"
          @click="toggleMode"
          @mouseenter="onTip($event, isSideNavOpen && !hoverOpened ? $t('nav.ui.collapse') : $t('nav.ui.expand'))"
          @mouseleave="onRailLeave()"
        >
          <v-icon size="20" class="gds-sb__toggle-icon" :class="{ 'is-flipped': isSideNavOpen && !hoverOpened }">
            mdi-chevron-double-right
          </v-icon>
          <span class="gds-nav__label">{{ isSideNavOpen && !hoverOpened ? $t("nav.ui.collapse") : $t("nav.ui.expand") }}</span>
        </button>
      </div>
    </aside>

    <!-- rail flyout (fixed, so the scroll container never clips it) -->
    <div
      v-if="flyout.node"
      ref="flyout"
      class="gds-fly"
      :class="{ 'is-rtl': isRtl, 'is-tip': flyout.tip }"
      :style="flyout.style"
      :role="flyout.tip ? 'tooltip' : 'menu'"
      :aria-label="flyout.tip ? null : labelOf(flyout.node)"
      @mouseenter="cancelFlyoutClose"
      @mouseleave="scheduleFlyoutClose"
      @keydown="onFlyoutKey"
    >
      <template v-if="flyout.tip">
        <span class="gds-fly__tip">{{ flyout.text }}</span>
      </template>
      <template v-else>
        <div class="gds-fly__title">
          <v-icon size="20" aria-hidden="true">{{ flyout.node.icon }}</v-icon>
          <span>{{ labelOf(flyout.node) }}</span>
        </div>
        <ul class="gds-nav gds-nav--flyout" role="none">
          <nav-item v-for="c in flyout.node.children" :key="c.id" :node="c" flyout />
        </ul>
      </template>
    </div>
  </div>
</template>

<script>
import marquee from "./marquee";
import NavItem from "./NavItem.vue";
import { navState, watchViewport } from "./navState";
import { navBadges } from "./navBadges";
import { saveMode, initialOpen } from "./sidebarPrefs";
import { hoverState, cancelClose, scheduleClose, pin } from "@/layouts/sidebarHover";
import { themeState } from "@/layouts/theme";
import { buildMenu, resolveActive, mainRole } from "@/layouts/menuConfig";

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])';

export default {
  directives: { marquee },
  name: "AppSidebar",
  components: { NavItem },
  provide() {
    return { sidebar: this };
  },
  data() {
    return {
      query: "",
      openMap: {},
      focusedId: null,
      accordion: true,
      flyout: { node: null, tip: false, text: "", style: {}, trigger: null, byKey: false },
      lastFocus: null,
      touch: null,
      timers: { enter: null, leave: null },
    };
  },
  computed: {
    // dark lettering on clear glass, white on the solid sidebars
    logo: () => (themeState.name === "glass" ? "/landing/logo.svg" : "/landing/logo-light.svg"),
    desktop() {
      return navState.desktop;
    },
    wide() {
      return navState.wide;
    },
    isRtl() {
      return !!(this.$vuetify && this.$vuetify.rtl);
    },
    isSideNavOpen() {
      return !!this.$store.getters["largeSidebarM/getSideBarToggleProperties"].isSideNavOpen;
    },
    hoverOpened() {
      return hoverState.hoverOpened;
    },
    // collapsed icon rail (desktop only, when not open)
    rail() {
      return this.desktop && !this.isSideNavOpen;
    },
    drawerOpen() {
      return !this.desktop && this.isSideNavOpen;
    },
    roles() {
      try {
        const r = this.$store.getters.userPermissions;
        return Array.isArray(r) ? r : [];
      } catch (e) {
        return [];
      }
    },
    tree() {
      return buildMenu(this.roles).filter((n) => !n.hidden);
    },
    activeInfo() {
      return resolveActive(this.tree, this.$route, this.$router);
    },
    activeId() {
      return this.activeInfo.leaf ? this.activeInfo.leaf.id : null;
    },
    trailIds() {
      return this.activeInfo.trail.map((n) => n.id);
    },
    q() {
      return this.query.trim().toLocaleLowerCase();
    },
    visibleTree() {
      return this.q ? this.prune(this.tree, this.q) : this.tree;
    },
    // ids of the rows a keyboard user can reach, in DOM order
    flatIds() {
      const out = [];
      const walk = (nodes) =>
        nodes.forEach((n) => {
          out.push(n.id);
          if (n.children && !this.rail && this.isOpen(n)) walk(n.children);
        });
      walk(this.visibleTree);
      return out;
    },
    index() {
      const map = {};
      const walk = (nodes, parent) =>
        nodes.forEach((n) => {
          map[n.id] = { node: n, parent };
          if (n.children) walk(n.children, n);
        });
      walk(this.visibleTree, null);
      return map;
    },
    rovingId() {
      if (this.focusedId && this.flatIds.indexOf(this.focusedId) !== -1) return this.focusedId;
      if (this.activeId && this.flatIds.indexOf(this.activeId) !== -1) return this.activeId;
      return this.flatIds[0] || null;
    },
    user() {
      try {
        return this.$store.getters.loggedUser || {};
      } catch (e) {
        return {};
      }
    },
    userName() {
      return this.user.userName || this.user.name || this.user.email || "";
    },
    userPhoto() {
      return this.user.avatar || this.user.photo || this.user.image || null;
    },
    initials() {
      const parts = String(this.userName || "?")
        .trim()
        .split(/\s+/)
        .slice(0, 2);
      return parts.map((p) => p.charAt(0)).join("").toUpperCase() || "?";
    },
    roleLabel() {
      const r = mainRole(this.roles);
      if (!r) return "";
      const key = "nav.role." + r;
      return this.$te(key) ? this.$t(key) : r;
    },
  },
  watch: {
    // keep the active branch open whenever the route changes
    activeInfo: {
      immediate: true,
      handler() {
        this.openActiveBranch();
      },
    },
    "$route.fullPath"() {
      this.closeFlyout();
      if (!this.desktop && this.isSideNavOpen) this.setOpen(false);
    },
    isSideNavOpen(v) {
      // remember the user's choice (hover-opened state is temporary)
      if (this.desktop && !hoverState.hoverOpened) saveMode(v);
      if (!v) this.closeFlyout();
    },
    desktop(isDesktop) {
      if (isDesktop) this.setOpen(initialOpen());
      else {
        this.setOpen(false);
        this.closeFlyout();
      }
    },
    rail(v) {
      if (!v) this.closeFlyout();
    },
    drawerOpen: {
      immediate: true,
      handler(v) {
        this.applyDrawerSideEffects(v);
      },
    },
    query() {
      this.closeFlyout();
    },
  },
  created() {
    this.stopViewport = watchViewport();
  },
  mounted() {
    document.addEventListener("mousedown", this.onDocDown, true);
    document.addEventListener("keydown", this.onDocKey, true);
    window.addEventListener("resize", this.onResize, { passive: true });
    window.addEventListener("scroll", this.onResize, { passive: true });
  },
  beforeDestroy() {
    document.removeEventListener("mousedown", this.onDocDown, true);
    document.removeEventListener("keydown", this.onDocKey, true);
    window.removeEventListener("resize", this.onResize);
    window.removeEventListener("scroll", this.onResize);
    clearTimeout(this.timers.enter);
    clearTimeout(this.timers.leave);
    document.body.classList.remove("gds-sb-lock");
    if (this.stopViewport) this.stopViewport();
  },
  methods: {
    /* ------------------------------------------------------------ labels */
    labelOf(node) {
      const l = node.label || "";
      return /^nav\./.test(l) && this.$te(l) ? this.$t(l) : l;
    },
    partsOf(node) {
      const text = this.labelOf(node);
      const q = this.q;
      if (!q) return [{ t: text, m: false }];
      const out = [];
      const low = text.toLocaleLowerCase();
      let from = 0;
      let at = low.indexOf(q, from);
      if (at === -1) return [{ t: text, m: false }];
      while (at !== -1) {
        if (at > from) out.push({ t: text.slice(from, at), m: false });
        out.push({ t: text.slice(at, at + q.length), m: true });
        from = at + q.length;
        at = low.indexOf(q, from);
      }
      if (from < text.length) out.push({ t: text.slice(from), m: false });
      return out;
    },
    badgeOf(node) {
      let sum = 0;
      const walk = (n) => {
        if (n.badge && n.badge.source) sum += Number(navBadges[n.badge.source]) || 0;
        if (n.children) n.children.forEach(walk);
      };
      walk(node);
      return sum;
    },
    prune(nodes, q) {
      const out = [];
      nodes.forEach((n) => {
        const self = this.labelOf(n).toLocaleLowerCase().indexOf(q) !== -1;
        if (n.children) {
          const kids = self ? n.children : this.prune(n.children, q);
          if (kids.length) out.push(Object.assign({}, n, { children: kids }));
        } else if (self) {
          out.push(n);
        }
      });
      return out;
    },

    /* ------------------------------------------------------- open state */
    isOpen(node) {
      if (!node.children) return false;
      return this.q ? true : !!this.openMap[node.id];
    },
    setGroup(node, value) {
      if (value && this.accordion && node.level === 1) {
        this.tree.forEach((n) => {
          if (n.id !== node.id && n.children) this.$set(this.openMap, n.id, false);
        });
      }
      this.$set(this.openMap, node.id, value);
    },
    openActiveBranch() {
      const ids = this.trailIds.slice(0, -1); // ancestors of the active leaf
      if (!ids.length) return;
      if (this.accordion) {
        this.tree.forEach((n) => {
          if (n.children && n.id !== ids[0]) this.$set(this.openMap, n.id, false);
        });
      }
      ids.forEach((id) => this.$set(this.openMap, id, true));
    },
    tabIndexOf(node) {
      return node.id === this.rovingId ? 0 : -1;
    },
    onItemFocus(node) {
      this.focusedId = node.id;
    },
    onGroupClick(node, e) {
      if (this.rail) {
        const byKey = !e || e.detail === 0;
        const same = this.flyout.node && this.flyout.node.id === node.id && !this.flyout.tip;
        // a mouse click keeps a hover-opened flyout open; the keyboard toggles it
        if (same && byKey) this.closeFlyout();
        else if (!same || byKey) this.openFlyout(node, e && e.currentTarget, byKey);
        return;
      }
      const opening = !this.isOpen(node);
      this.setGroup(node, opening);
      // a group opened near the bottom would otherwise unfold out of sight
      const row = e && e.currentTarget;
      if (opening && row) {
        setTimeout(() => {
          const li = row.parentElement;
          if (li && li.scrollIntoView) li.scrollIntoView({ block: "nearest", behavior: "smooth" });
        }, 260);
      }
    },
    onNavigate() {
      this.closeFlyout();
      if (!this.desktop && this.isSideNavOpen) this.setOpen(false);
    },

    /* ------------------------------------------------------ store sync */
    setOpen(v) {
      this.$store.dispatch("largeSidebarM/setSidebarOpen", v);
    },
    closeDrawer(focusBurger) {
      this.setOpen(false);
      if (focusBurger) this.$nextTick(() => this.focusBurger());
    },
    focusBurger() {
      const b = document.getElementById("humburger-menu");
      if (b && b.focus) b.focus();
    },
    toggleMode() {
      // a click on a hover-opened sidebar pins it open
      if (pin()) {
        saveMode(true);
        return;
      }
      const next = !this.isSideNavOpen;
      this.setOpen(next);
      saveMode(next);
    },
    openForSearch() {
      pin();
      this.setOpen(true);
      saveMode(true);
      this.$nextTick(() => setTimeout(() => this.$refs.search && this.$refs.search.focus(), 60));
    },
    onAsideEnter() {
      cancelClose();
    },
    onAsideLeave() {
      scheduleClose();
    },

    /* --------------------------------------------------------- search */
    clearSearch() {
      this.query = "";
      this.$nextTick(() => this.$refs.search && this.$refs.search.focus());
    },
    firstLeaf(nodes) {
      for (let i = 0; i < nodes.length; i++) {
        const n = nodes[i];
        if (n.children) {
          const l = this.firstLeaf(n.children);
          if (l) return l;
        } else if (n.to) return n;
      }
      return null;
    },
    goFirstMatch() {
      const leaf = this.firstLeaf(this.visibleTree);
      if (leaf) {
        this.$router.push(leaf.to).catch(() => {});
        this.onNavigate();
      }
    },
    focusFirst() {
      if (this.flatIds.length) this.focusId(this.flatIds[0]);
    },

    /* ----------------------------------------------------- keyboard */
    focusId(id) {
      this.focusedId = id;
      this.$nextTick(() => {
        const el = this.$el.querySelector('[data-nav-id="' + id + '"]');
        if (el) el.focus();
      });
    },
    onTreeKey(e) {
      const el = e.target.closest && e.target.closest("[data-nav-id]");
      if (!el) return;
      const id = el.getAttribute("data-nav-id");
      const entry = this.index[id];
      if (!entry) return;
      const node = entry.node;
      const ids = this.flatIds;
      const i = ids.indexOf(id);
      const fwd = this.isRtl ? "ArrowLeft" : "ArrowRight";
      const back = this.isRtl ? "ArrowRight" : "ArrowLeft";
      const isGroup = !!node.children;
      const stop = () => {
        e.preventDefault();
        e.stopPropagation();
      };
      switch (e.key) {
        case "ArrowDown":
          stop();
          if (i < ids.length - 1) this.focusId(ids[i + 1]);
          break;
        case "ArrowUp":
          stop();
          if (i > 0) this.focusId(ids[i - 1]);
          else if (this.$refs.search) this.$refs.search.focus();
          break;
        case "Home":
          stop();
          this.focusId(ids[0]);
          break;
        case "End":
          stop();
          this.focusId(ids[ids.length - 1]);
          break;
        case fwd:
          if (!isGroup) break;
          stop();
          if (this.rail) this.openFlyout(node, el, true);
          else if (!this.isOpen(node)) this.setGroup(node, true);
          else if (node.children.length) this.focusId(node.children[0].id);
          break;
        case back:
          stop();
          if (!this.rail && isGroup && this.isOpen(node) && !this.q) this.setGroup(node, false);
          else if (entry.parent) this.focusId(entry.parent.id);
          break;
        case " ":
        case "Spacebar":
          // anchors do not activate on Space: mimic a button
          if (el.tagName === "A") {
            stop();
            el.click();
          }
          break;
        case "Escape":
          if (this.flyout.node) {
            stop();
            this.closeFlyout(true);
          }
          break;
        default:
          break;
      }
    },
    onAsideKey(e) {
      if (e.key === "Escape" && !e.defaultPrevented) {
        if (this.drawerOpen) {
          e.preventDefault();
          this.closeDrawer(true);
        } else if (this.desktop && hoverState.hoverOpened) {
          e.preventDefault();
          hoverState.hoverOpened = false;
          this.setOpen(false);
          this.focusBurger();
        } else if (this.query) {
          e.preventDefault();
          this.clearSearch();
        }
        return;
      }
      // focus trap while the drawer is open
      if (e.key === "Tab" && this.drawerOpen) {
        const list = Array.from(this.$refs.aside.querySelectorAll(FOCUSABLE)).filter(
          (n) => n.offsetParent !== null && !n.closest("[aria-hidden='true']")
        );
        if (!list.length) return;
        const first = list[0];
        const last = list[list.length - 1];
        if (e.shiftKey && (document.activeElement === first || document.activeElement === this.$refs.aside)) {
          e.preventDefault();
          last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault();
          first.focus();
        }
      }
    },
    onDocKey(e) {
      if (e.key === "Escape" && this.flyout.node && !this.$refs.aside.contains(e.target) && !this.$el.contains(e.target)) {
        this.closeFlyout();
      }
    },
    onDocDown(e) {
      if (!this.flyout.node) return;
      const t = e.target;
      if (this.$refs.flyout && this.$refs.flyout.contains(t)) return;
      if (this.$refs.aside && this.$refs.aside.contains(t)) return;
      this.closeFlyout();
    },
    onResize() {
      if (this.flyout.node) this.closeFlyout();
    },

    /* ------------------------------------------------- drawer effects */
    applyDrawerSideEffects(open) {
      document.body.classList.toggle("gds-sb-lock", !!open);
      if (open) {
        this.lastFocus = document.activeElement;
        this.$nextTick(() => {
          const btn = this.$refs.closeBtn;
          const el = btn && (btn.$el || btn);
          if (el && el.focus) el.focus();
          else if (this.$refs.aside) this.$refs.aside.focus();
        });
      } else if (this.lastFocus) {
        const f = this.lastFocus;
        this.lastFocus = null;
        if (f && f.focus && document.body.contains(f)) f.focus();
      }
    },
    onTouchStart(e) {
      if (!this.drawerOpen || !e.touches.length) return;
      this.touch = { x: e.touches[0].clientX, y: e.touches[0].clientY };
    },
    onTouchEnd(e) {
      if (!this.touch || !e.changedTouches.length) return;
      const dx = e.changedTouches[0].clientX - this.touch.x;
      const dy = e.changedTouches[0].clientY - this.touch.y;
      this.touch = null;
      const closing = this.isRtl ? dx > 60 : dx < -60;
      if (closing && Math.abs(dx) > Math.abs(dy) * 1.3) this.closeDrawer(true);
    },

    /* ----------------------------------------------------- rail flyout */
    onRailEnter(node, e) {
      if (!this.rail || !e) return;
      clearTimeout(this.timers.leave);
      clearTimeout(this.timers.enter);
      const el = e.currentTarget;
      this.timers.enter = setTimeout(() => {
        if (node.children) this.openFlyout(node, el, false);
        else this.onTip({ currentTarget: el }, this.labelOf(node), node);
      }, 90);
    },
    onRailLeave() {
      clearTimeout(this.timers.enter);
      this.scheduleFlyoutClose();
    },
    onTip(e, text, node) {
      if (!this.rail) return; // tooltips are only needed on the icon rail
      clearTimeout(this.timers.leave);
      this.showFlyout({ node: node || { id: "tip", children: null }, tip: true, text, el: e.currentTarget, byKey: false });
    },
    openFlyout(node, el, byKey) {
      if (!node || !node.children || !el) return;
      clearTimeout(this.timers.leave);
      this.showFlyout({ node, tip: false, text: "", el, byKey });
    },
    showFlyout({ node, tip, text, el, byKey }) {
      this.flyout = { node, tip, text, style: { visibility: "hidden", top: "0px", left: "0px" }, trigger: el, byKey };
      this.$nextTick(() => {
        this.positionFlyout();
        if (byKey && !tip) {
          const first = this.$refs.flyout && this.$refs.flyout.querySelector("[data-fly-link]");
          if (first) first.focus();
        }
      });
    },
    positionFlyout() {
      const f = this.flyout;
      const panel = this.$refs.flyout;
      if (!f.trigger || !panel) return;
      const r = f.trigger.getBoundingClientRect();
      const h = panel.offsetHeight;
      const vh = window.innerHeight;
      const gap = 8;
      let top = f.tip ? r.top + (r.height - h) / 2 : r.top;
      top = Math.max(8, Math.min(top, vh - h - 8));
      const style = { top: top + "px" };
      if (this.isRtl) style.right = Math.max(8, window.innerWidth - r.left + gap) + "px";
      else style.left = r.right + gap + "px";
      this.flyout = Object.assign({}, f, { style });
    },
    closeFlyout(returnFocus) {
      clearTimeout(this.timers.enter);
      clearTimeout(this.timers.leave);
      if (!this.flyout.node) return;
      const trigger = this.flyout.trigger;
      this.flyout = { node: null, tip: false, text: "", style: {}, trigger: null, byKey: false };
      if (returnFocus && trigger && trigger.focus) trigger.focus();
    },
    scheduleFlyoutClose() {
      if (!this.flyout.node) return;
      clearTimeout(this.timers.leave);
      this.timers.leave = setTimeout(() => this.closeFlyout(), 220);
    },
    cancelFlyoutClose() {
      clearTimeout(this.timers.leave);
    },
    onFlyoutKey(e) {
      const links = Array.from(this.$refs.flyout.querySelectorAll("[data-fly-link]"));
      const i = links.indexOf(document.activeElement);
      const back = this.isRtl ? "ArrowRight" : "ArrowLeft";
      if (e.key === "Escape" || e.key === back) {
        e.preventDefault();
        e.stopPropagation();
        this.closeFlyout(true);
      } else if (e.key === "ArrowDown") {
        e.preventDefault();
        if (links.length) links[(i + 1) % links.length].focus();
      } else if (e.key === "ArrowUp") {
        e.preventDefault();
        if (links.length) links[(i - 1 + links.length) % links.length].focus();
      } else if (e.key === "Tab") {
        this.closeFlyout();
      } else if ((e.key === " " || e.key === "Spacebar") && document.activeElement && document.activeElement.tagName === "A") {
        e.preventDefault();
        document.activeElement.click();
      }
    },
  },
};
</script>
