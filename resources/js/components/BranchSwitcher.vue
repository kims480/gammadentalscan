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
      class="branch-switch__select"
      :title="currentName"
      style="max-width: 190px"
      @change="pick"
    ></v-select>
    <v-chip v-else small dark color="rgba(255,255,255,0.16)" :title="'Your branch'">
      <v-icon left small>mdi-source-branch</v-icon><span class="branch-switch__name">{{ ownName }}</span>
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
    currentName() {
      const it = this.items.find((i) => i.value === this.state.selected);
      return it ? it.label : "All branches";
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
.branch-switch { display: inline-flex; align-items: center; margin: 0 8px; min-width: 0; }
/* phones: just the branch icon and the arrow; the name is in the tooltip and the list */
@media (max-width: 599px) {
  .branch-switch { margin: 0 2px; }
  .branch-switch .branch-switch__name { display: none; }
  .branch-switch ::v-deep .branch-switch__select { max-width: 68px !important; }
  .branch-switch ::v-deep .v-select__selections { display: none; }
  .branch-switch ::v-deep .v-input__prepend-inner { margin-top: 0; padding-right: 0; }
  .branch-switch ::v-deep .v-input__append-inner { padding-left: 0; }
  .branch-switch ::v-deep .v-input__slot { padding: 0 6px !important; min-height: 40px !important; }
  .branch-switch ::v-deep .v-chip .v-icon { margin-right: 0 !important; }
}
</style>
