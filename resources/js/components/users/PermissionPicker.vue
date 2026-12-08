<template>
  <div class="perm-picker">
    <div class="perm-picker__bar">
      <v-text-field
        v-model="q"
        outlined
        dense
        hide-details
        clearable
        prepend-inner-icon="mdi-magnify"
        label="Search permissions"
        class="perm-picker__search"
      />
      <div class="perm-picker__count" aria-live="polite">{{ value.length }} / {{ all.length }} selected</div>
    </div>

    <div v-if="!all.length" class="gds-caption py-4">No permissions are defined yet.</div>
    <div v-else-if="!visible.length" class="gds-caption py-4">No permission matches "{{ q }}".</div>

    <div v-for="g in visible" :key="g.key" class="perm-group">
      <div class="perm-group__head">
        <v-checkbox
          :input-value="state(g).all"
          :indeterminate="state(g).some && !state(g).all"
          :label="title(g.key)"
          hide-details
          dense
          color="green darken-2"
          class="mt-0 pt-0 perm-group__check"
          :disabled="disabled"
          @change="toggleGroup(g, $event)"
        />
        <span class="perm-group__n">{{ state(g).count }}/{{ g.items.length }}</span>
      </div>
      <div class="perm-group__chips">
        <v-chip
          v-for="p in g.items"
          :key="p"
          :input-value="has(p)"
          :disabled="disabled"
          filter
          outlined
          small
          color="green darken-2"
          role="checkbox"
          :aria-checked="has(p) ? 'true' : 'false'"
          @click="toggle(p)"
        >
          {{ p }}
        </v-chip>
      </div>
    </div>
  </div>
</template>

<script>
import { groupPermissions, toNames } from "./userUtils";

export default {
  name: "PermissionPicker",
  props: {
    value: { type: Array, default: () => [] },
    items: { type: [Array, Object], default: () => [] },
    disabled: Boolean
  },
  data() {
    return { q: "" };
  },
  computed: {
    all() {
      return toNames(this.items);
    },
    groups() {
      return groupPermissions(this.all);
    },
    visible() {
      const q = (this.q || "").trim().toLowerCase();
      if (!q) return this.groups;
      return this.groups
        .map(g => ({ key: g.key, items: g.items.filter(i => i.toLowerCase().indexOf(q) > -1 || g.key.indexOf(q) > -1) }))
        .filter(g => g.items.length);
    }
  },
  methods: {
    title(key) {
      return key.charAt(0).toUpperCase() + key.slice(1);
    },
    has(p) {
      return this.value.indexOf(p) > -1;
    },
    state(g) {
      const count = g.items.filter(this.has).length;
      return { count, all: count === g.items.length && count > 0, some: count > 0 };
    },
    toggle(p) {
      this.$emit("input", this.has(p) ? this.value.filter(x => x !== p) : this.value.concat(p));
    },
    toggleGroup(g, on) {
      const rest = this.value.filter(x => g.items.indexOf(x) === -1);
      this.$emit("input", on ? rest.concat(g.items) : rest);
    }
  }
};
</script>

<style lang="scss" scoped>
.perm-picker__bar {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  margin-bottom: 12px;
}
.perm-picker__search {
  flex: 1 1 220px;
  min-width: 0;
}
.perm-picker__search ::v-deep input {
  font-size: 16px;
}
.perm-picker__count {
  font-size: 13px;
  color: var(--gds-muted);
}
.perm-group {
  border: 1px solid var(--gds-line);
  border-radius: 12px;
  padding: 8px 12px 10px;
  margin-bottom: 10px;
  background: var(--gds-tint);
}
.perm-group__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  min-height: 40px;
}
.perm-group__check ::v-deep label {
  font-weight: 600;
}
.perm-group__n {
  font-size: 12px;
  color: rgba(0, 0, 0, 0.55);
}
.perm-group__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  padding-inline-start: 4px;
}
</style>
