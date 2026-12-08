<template>
  <li class="gds-nav__li" role="none" :class="'gds-nav__li--l' + node.level">
    <!-- ================= group ================= -->
    <template v-if="isGroup">
      <!-- accordion row (sidebar tree) -->
      <template v-if="!flyout">
        <button
          type="button"
          class="gds-nav__row gds-nav__row--group"
          :class="rowClasses"
          role="treeitem"
          :aria-level="node.level"
          :aria-expanded="open ? 'true' : 'false'"
          :aria-owns="groupId"
          :aria-label="sb.rail ? text : null"
          :data-nav-id="node.id"
          :tabindex="sb.tabIndexOf(node)"
          @click="sb.onGroupClick(node, $event)"
          @focus="sb.onItemFocus(node)"
          @mouseenter="sb.onRailEnter(node, $event)"
          @mouseleave="sb.onRailLeave()"
        >
          <span class="gds-nav__icon" aria-hidden="true">
            <v-icon v-if="node.level < 3" :size="node.level === 1 ? 22 : 18">{{ node.icon }}</v-icon>
            <i v-else class="gds-nav__dot"></i>
          </span>
          <span v-marquee class="gds-nav__label">
            <span class="gds-nav__text"><span v-for="(p, i) in parts" :key="i" :class="{ 'gds-mark': p.m }">{{ p.t }}</span></span>
          </span>
          <span v-if="badge > 0" class="gds-nav__badge" aria-hidden="true">{{ badge > 99 ? "99+" : badge }}</span>
          <span v-if="badge > 0" class="gds-sr">{{ badge }} {{ $t("nav.ui.unread") }}</span>
          <v-icon class="gds-nav__chev" size="18" aria-hidden="true">mdi-chevron-down</v-icon>
        </button>
        <div class="gds-nav__collapse" :class="{ 'is-open': open }">
          <ul :id="groupId" class="gds-nav__sub" role="group" :aria-hidden="open ? null : 'true'">
            <nav-item v-for="c in node.children" :key="c.id" :node="c" />
          </ul>
        </div>
      </template>

      <!-- heading + always-open list (rail flyout) -->
      <template v-else>
        <div class="gds-nav__heading" role="presentation">
          <v-icon v-if="node.level === 1" size="18" aria-hidden="true">{{ node.icon }}</v-icon>
          <span v-for="(p, i) in parts" :key="i" :class="{ 'gds-mark': p.m }">{{ p.t }}</span>
        </div>
        <ul class="gds-nav__sub gds-nav__sub--flat" role="group">
          <nav-item v-for="c in node.children" :key="c.id" :node="c" flyout />
        </ul>
      </template>
    </template>

    <!-- ================= link ================= -->
    <router-link
      v-else
      :to="node.to"
      class="gds-nav__row gds-nav__row--link"
      :class="rowClasses"
      :role="flyout ? 'menuitem' : 'treeitem'"
      :aria-level="flyout ? null : node.level"
      :aria-current="active ? 'page' : null"
      :aria-label="!flyout && sb.rail ? text : null"
      :data-nav-id="flyout ? null : node.id"
      :data-fly-link="flyout ? '' : null"
      :tabindex="flyout ? 0 : sb.tabIndexOf(node)"
      @click.native="sb.onNavigate(node)"
      @focus.native="flyout ? null : sb.onItemFocus(node)"
      @mouseenter.native="flyout ? null : sb.onRailEnter(node, $event)"
      @mouseleave.native="flyout ? null : sb.onRailLeave()"
    >
      <span class="gds-nav__icon" aria-hidden="true">
        <v-icon v-if="node.level < 3 && !(flyout && node.level > 1)" :size="node.level === 1 ? 22 : 18">{{ node.icon }}</v-icon>
        <i v-else class="gds-nav__dot"></i>
      </span>
      <span v-marquee class="gds-nav__label">
        <span class="gds-nav__text"><span v-for="(p, i) in parts" :key="i" :class="{ 'gds-mark': p.m }">{{ p.t }}</span></span>
      </span>
      <span v-if="badge > 0" class="gds-nav__badge" aria-hidden="true">{{ badge > 99 ? "99+" : badge }}</span>
      <span v-if="badge > 0" class="gds-sr">{{ badge }} {{ $t("nav.ui.unread") }}</span>
    </router-link>
  </li>
</template>

<script>
import marquee from "./marquee";

export default {
  name: "NavItem",
  directives: { marquee },
  inject: ["sidebar"],
  props: {
    node: { type: Object, required: true },
    // true when rendered inside the rail flyout panel
    flyout: { type: Boolean, default: false },
  },
  computed: {
    sb() {
      return this.sidebar;
    },
    isGroup() {
      return !!(this.node.children && this.node.children.length);
    },
    open() {
      return this.sb.isOpen(this.node);
    },
    active() {
      return !this.isGroup && this.sb.activeId === this.node.id;
    },
    inTrail() {
      return this.isGroup && this.sb.trailIds.indexOf(this.node.id) !== -1;
    },
    badge() {
      return this.sb.badgeOf(this.node);
    },
    text() {
      return this.sb.labelOf(this.node);
    },
    parts() {
      return this.sb.partsOf(this.node);
    },
    groupId() {
      return "gds-grp-" + this.node.id;
    },
    rowClasses() {
      return {
        "is-active": this.active,
        "is-trail": this.inTrail,
        "is-open": this.open,
        "gds-nav__row--l1": this.node.level === 1,
        "gds-nav__row--l2": this.node.level === 2,
        "gds-nav__row--l3": this.node.level === 3,
      };
    },
  },
};
</script>
