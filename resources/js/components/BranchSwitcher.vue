<template>
  <div v-if="show" class="branch-switch">
    <v-select
      v-if="state.canSwitch"
      :value="state.selected"
      :items="items"
      item-text="label"
      item-value="value"
      prepend-inner-icon="mdi-source-branch"
      dense
      solo
      flat
      hide-details
      background-color="white"
      aria-label="Branch"
      style="max-width: 190px"
      @change="pick"
    ></v-select>
    <v-chip v-else small dark color="rgba(255,255,255,0.16)" :title="'Your branch'">
      <v-icon left small>mdi-source-branch</v-icon>{{ ownName }}
    </v-chip>
  </div>
</template>

<script>
import { branchState, loadBranches, selectBranch, branchName } from "@/utils/branches";

export default {
  name: "BranchSwitcher",
  data: () => ({ state: branchState }),
  computed: {
    show() {
      return this.state.loaded && this.state.branches.length > 1 && (this.state.canSwitch || this.state.restricted);
    },
    items() {
      return [{ label: "All branches", value: "" }].concat(
        this.state.branches.filter((b) => b.active).map((b) => ({ label: b.name + (b.is_main ? " (main)" : ""), value: String(b.id) }))
      );
    },
    ownName() {
      return branchName(this.state.mine);
    },
  },
  created() {
    loadBranches();
  },
  methods: {
    pick(v) {
      selectBranch(v);
    },
  },
};
</script>

<style scoped>
.branch-switch { display: inline-flex; align-items: center; margin: 0 8px; }
</style>
