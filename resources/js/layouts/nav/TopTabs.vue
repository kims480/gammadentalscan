<template>
  <nav class="gds-tabs" aria-label="Open pages">
    <button v-show="overflow" type="button" class="gds-tabs__arrow" aria-label="Scroll tabs back" @click="scroll(-1)">
      <v-icon dark size="20">{{ $vuetify.rtl ? "mdi-chevron-right" : "mdi-chevron-left" }}</v-icon>
    </button>

    <div ref="strip" class="gds-tabs__strip" role="tablist" @wheel="onWheel">
      <div
        v-for="t in tabs"
        :key="t.key"
        class="gds-tab"
        :class="{ 'is-active': t.key === active }"
        :title="t.title"
        @mousedown.middle.prevent
        @mouseup.middle="close(t.key)"
      >
        <button type="button" role="tab" class="gds-tab__go" :aria-selected="t.key === active ? 'true' : 'false'" @click="open(t)">
          <v-icon size="16" class="gds-tab__icon">{{ t.icon }}</v-icon>
          <span class="gds-tab__text">{{ t.title }}</span>
        </button>
        <button v-if="closable && t.name !== 'home'" type="button" class="gds-tab__close" :aria-label="'Close ' + t.title" @click="close(t.key)">
          <v-icon size="14">mdi-close</v-icon>
        </button>
      </div>
    </div>

    <button v-show="overflow" type="button" class="gds-tabs__arrow" aria-label="Scroll tabs forward" @click="scroll(1)">
      <v-icon dark size="20">{{ $vuetify.rtl ? "mdi-chevron-left" : "mdi-chevron-right" }}</v-icon>
    </button>

    <!-- every tab in one list: the way to reach them on small screens -->
    <v-menu offset-y :left="!$vuetify.rtl" max-height="70vh" max-width="320" min-width="260">
      <template v-slot:activator="{ on, attrs }">
        <button type="button" class="gds-tabs__all" :class="{ 'is-extra': !overflow }" v-bind="attrs" :aria-label="'All open tabs (' + tabs.length + ')'" v-on="on">
          <span>{{ tabs.length }}</span>
          <v-icon dark size="18">mdi-chevron-down</v-icon>
        </button>
      </template>
      <v-list dense>
        <v-list-item v-for="t in tabs" :key="t.key" :class="{ 'green lighten-5': t.key === active }" @click="open(t)">
          <v-list-item-icon class="mr-3"><v-icon small>{{ t.icon }}</v-icon></v-list-item-icon>
          <v-list-item-content><v-list-item-title>{{ t.title }}</v-list-item-title></v-list-item-content>
          <v-list-item-action v-if="closable">
            <v-btn icon x-small :aria-label="'Close ' + t.title" @click.stop="close(t.key)"><v-icon x-small>mdi-close</v-icon></v-btn>
          </v-list-item-action>
        </v-list-item>
        <v-divider />
        <v-list-item :disabled="!active" @click="reload">
          <v-list-item-icon class="mr-3"><v-icon small>mdi-refresh</v-icon></v-list-item-icon>
          <v-list-item-title>Reload this tab</v-list-item-title>
        </v-list-item>
        <v-list-item :disabled="!active || tabs.length < 2" @click="closeOthers">
          <v-list-item-icon class="mr-3"><v-icon small>mdi-close-box-multiple-outline</v-icon></v-list-item-icon>
          <v-list-item-title>Close other tabs</v-list-item-title>
        </v-list-item>
        <v-list-item :disabled="!closable" @click="closeAll">
          <v-list-item-icon class="mr-3"><v-icon small>mdi-close-circle-outline</v-icon></v-list-item-icon>
          <v-list-item-title>Close all tabs</v-list-item-title>
        </v-list-item>
      </v-list>
    </v-menu>
  </nav>
</template>

<script>
import { buildMenu, resolveActive } from "@/layouts/menuConfig";
import { tabsState, titleOf, closeTabs, reloadTab } from "@/layouts/nav/tabs";

// pages that show one record: the tab names the record
const DETAIL = {
  "request-view": (p) => "Request #" + p.id,
  "doctor-request-view": (p) => "Case " + p.rqNum,
  "doctor-request-show": (p) => "Case " + p.rqNum,
  "edit-user": (p) => p.name,
  "admin-users-name": (p) => p.name,
  "admin-doctors-name": (p) => p.id,
  "admin-patients": (p) => p.id,
  "doctor-edit-patient": (p) => p.id,
};
const readable = (text) => {
  let out = String(text || "");
  try {
    out = decodeURIComponent(out);
  } catch (e) {
    /* keep it as written */
  }
  return /^(PNT|DCTR)-|RQ-/.test(out) ? out : out.replace(/[-_]+/g, " ");
};

export default {
  name: "TopTabs",
  data: () => ({ overflow: false }),
  computed: {
    active: () => tabsState.active,
    menu() {
      const roles = this.$store.getters.userPermissions;
      return buildMenu(Array.isArray(roles) ? roles : []);
    },
    tabs() {
      return tabsState.list.map((t) => Object.assign({ key: t.key, name: t.route.name, fullPath: t.route.fullPath }, this.describe(t.route)));
    },
    // closing the dashboard when it is the only tab would just reopen it
    closable() {
      return tabsState.list.length > 1 || (tabsState.list.length === 1 && tabsState.list[0].route.name !== "home");
    },
  },
  watch: {
    active() {
      this.$nextTick(this.reveal);
    },
    "tabs.length"() {
      this.$nextTick(this.reveal);
    },
  },
  mounted() {
    window.addEventListener("resize", this.measure);
    if (window.ResizeObserver) {
      this.observer = new window.ResizeObserver(this.measure);
      this.observer.observe(this.$refs.strip);
    }
    this.$nextTick(this.reveal);
  },
  beforeDestroy() {
    window.removeEventListener("resize", this.measure);
    if (this.observer) this.observer.disconnect();
  },
  methods: {
    describe(route) {
      const { leaf } = resolveActive(this.menu, route, this.$router);
      const icon = (leaf && leaf.icon) || "mdi-file-outline";
      if (titleOf(route)) return { icon, title: titleOf(route) };
      if (DETAIL[route.name]) return { icon, title: readable(DETAIL[route.name](route.params)) };
      if (leaf) return { icon, title: this.$te(leaf.label) ? this.$t(leaf.label) : leaf.label };
      const last = readable(route.path.split("/").filter(Boolean).pop() || this.$t("nav.ui.home"));
      return { icon, title: last.charAt(0).toUpperCase() + last.slice(1) };
    },
    open(tab) {
      if (tab.key !== this.active) this.$router.push(tab.fullPath).catch(() => {});
    },
    close(key) {
      if (this.closable) closeTabs(this, [key]);
    },
    closeOthers() {
      closeTabs(this, this.tabs.map((t) => t.key).filter((k) => k !== this.active));
    },
    closeAll() {
      closeTabs(this, this.tabs.map((t) => t.key));
    },
    reload() {
      reloadTab(this, this.active);
    },
    measure() {
      const el = this.$refs.strip;
      if (el) this.overflow = el.scrollWidth > el.clientWidth + 1;
    },
    // keeps the active tab in view when there are more tabs than room
    reveal() {
      this.measure();
      this.$nextTick(() => {
        const el = this.$refs.strip;
        const tab = el && el.querySelector(".is-active");
        if (!tab) return;
        const box = el.getBoundingClientRect();
        const it = tab.getBoundingClientRect();
        if (it.left < box.left) el.scrollLeft -= box.left - it.left;
        else if (it.right > box.right) el.scrollLeft += it.right - box.right;
      });
    },
    scroll(step) {
      const sign = this.$vuetify.rtl ? -1 : 1;
      this.$refs.strip.scrollBy({ left: step * sign * 240, behavior: "smooth" });
    },
    onWheel(e) {
      if (!this.overflow || !e.deltaY) return;
      e.preventDefault();
      this.$refs.strip.scrollLeft += this.$vuetify.rtl ? -e.deltaY : e.deltaY;
    },
  },
};
</script>

<style lang="scss">
.gds-topbar .gds-tabs {
  flex: 1 1 0;
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 4px;
  margin-inline: 8px;
  align-self: stretch;

  button {
    border: 0;
    background: transparent;
    cursor: pointer;
    font: inherit;
  }
  button:focus-visible {
    outline: 2px solid #fff;
    outline-offset: -2px;
  }
  span {
    font-weight: inherit;
  }
}
.gds-topbar .gds-tabs__strip {
  flex: 1 1 0;
  min-width: 0;
  display: flex;
  align-items: flex-end;
  align-self: stretch;
  gap: 3px;
  overflow-x: auto;
  scrollbar-width: none;
  &::-webkit-scrollbar {
    display: none;
  }
}
.gds-topbar .gds-tab {
  display: flex;
  align-items: center;
  flex: 0 0 auto;
  max-width: 210px;
  height: 40px;
  padding-inline-end: 4px;
  border-radius: 10px 10px 0 0;
  background: rgba(255, 255, 255, 0.1);
  color: #dcebe1;
  &:hover {
    background: rgba(255, 255, 255, 0.18);
  }
  &.is-active {
    background: #f4f7f5;
    color: #12261c;
    font-weight: 600;
  }
}
.gds-topbar .gds-tab__go {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
  height: 100%;
  padding-inline: 10px 6px;
  color: inherit;
}
.gds-topbar .gds-tab__text {
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  font-size: 0.82rem;
}
.gds-topbar .gds-tab .v-icon {
  color: inherit;
}
.gds-topbar .gds-tab__close {
  width: 22px;
  height: 22px;
  border-radius: 50%;
  color: inherit;
  line-height: 1;
}
.gds-topbar .gds-tabs .gds-tab__close:hover {
  background: rgba(128, 128, 128, 0.3);
}
.gds-topbar .gds-tabs__arrow,
.gds-topbar .gds-tabs__all {
  flex: 0 0 auto;
  display: flex;
  align-items: center;
  justify-content: center;
  height: 32px;
  min-width: 28px;
  border-radius: 8px;
  color: #fff;
}
.gds-topbar .gds-tabs .gds-tabs__all {
  gap: 2px;
  padding-inline: 8px 4px;
  background: rgba(255, 255, 255, 0.14);
  font-size: 0.82rem;
}
@media (min-width: 960px) {
  .gds-topbar .gds-tabs .gds-tabs__all.is-extra {
    display: none;
  }
}
// the logo gives its room to the tabs, and on narrow screens the list button is enough
@media (max-width: 1263px) {
  .gds-topbar--tabs .gds-topbar__brand {
    display: none;
  }
}
@media (max-width: 959px) {
  .gds-topbar .gds-tabs {
    justify-content: flex-end;
  }
  .gds-topbar .gds-tabs__strip,
  .gds-topbar .gds-tabs__arrow {
    display: none !important;
  }
}
</style>
