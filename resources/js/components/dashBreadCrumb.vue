<template>
  <nav class="gds-crumbs" :aria-label="$t('nav.ui.breadcrumb')">
    <ol>
      <li v-for="(c, i) in crumbs" :key="i" :class="{ 'is-current': c.current }">
        <router-link v-if="c.to && !c.current" :to="c.to">{{ c.text }}</router-link>
        <span v-else :aria-current="c.current ? 'page' : null">{{ c.text }}</span>
        <v-icon v-if="!c.current" size="16" class="gds-crumbs__sep" aria-hidden="true">mdi-chevron-right</v-icon>
      </li>
    </ol>
  </nav>
</template>

<script>
import { buildMenu, resolveActive } from "@/layouts/menuConfig";

// Home > Section > Page, derived from the same menu tree as the sidebar.
export default {
  name: "DashBreadCrumb",
  computed: {
    roles() {
      try {
        const r = this.$store.getters.userPermissions;
        return Array.isArray(r) ? r : [];
      } catch (e) {
        return [];
      }
    },
    crumbs() {
      const home = { text: this.$t("nav.ui.home"), to: { name: "home" } };
      const tree = buildMenu(this.roles);
      const { leaf, trail, exact } = resolveActive(tree, this.$route, this.$router);
      if (!leaf) {
        // route that is not part of the menu: fall back to the last path segment
        const seg = this.$route.path.split("/").filter(Boolean).pop();
        if (!seg) return [Object.assign({}, home, { current: true })];
        let text = seg;
        try {
          text = decodeURIComponent(seg);
        } catch (e) {
          /* keep raw segment */
        }
        text = text.replace(/[-_]+/g, " ");
        return [home, { text: text.charAt(0).toUpperCase() + text.slice(1), current: true }];
      }
      if (leaf.id === "dashboard") return [Object.assign({}, home, { current: true })];
      const label = (n) => (this.$te(n.label) ? this.$t(n.label) : n.label);
      const out = [home];
      trail.forEach((n, i) => {
        const isLast = i === trail.length - 1;
        // a detail/edit page keeps its list as a link plus a "Details" crumb
        out.push({ text: label(n), to: n.to, current: isLast && exact });
      });
      if (!exact) out.push({ text: this.$t("nav.ui.detail"), current: true });
      return out;
    },
  },
};
</script>
