<template>
  <v-dialog :value="value" max-width="460" @input="$emit('input', $event)">
    <v-card>
      <v-card-title>Transfer to another branch</v-card-title>
      <v-card-text>
        <div class="mb-3 gds-caption">
          {{ label }} will join the end of the other branch's queue today. Payments already taken stay with the branch that took them.
        </div>
        <v-select v-model="to" :items="targets" item-text="label" item-value="id" label="Send to" outlined hide-details class="mb-3"></v-select>
        <v-textarea v-model="note" label="Note for the other branch (optional)" rows="2" outlined hide-details counter="300" maxlength="300"></v-textarea>
        <v-alert v-if="error" type="error" dense text class="mt-3 mb-0">{{ error }}</v-alert>
      </v-card-text>
      <v-card-actions>
        <v-spacer></v-spacer>
        <v-btn text @click="$emit('input', false)">Cancel</v-btn>
        <v-btn color="primary" depressed :disabled="!to" :loading="busy" @click="send"><v-icon left>mdi-swap-horizontal</v-icon>Transfer</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script>
import api from "@/services/ServicesConst";
import { branchState, loadBranches } from "@/utils/branches";

export default {
  name: "TransferBranchDialog",
  props: {
    value: Boolean,
    requestId: { type: Number, default: null },
    tokenId: { type: Number, default: null },
    fromBranch: { type: Number, default: null },
    label: { type: String, default: "This patient" },
  },
  data: () => ({ to: null, note: "", busy: false, error: "", state: branchState }),
  computed: {
    targets() {
      return this.state.branches
        .filter((b) => b.active && Number(b.id) !== Number(this.fromBranch))
        .map((b) => ({ id: b.id, label: b.name + (b.name_ar ? " · " + b.name_ar : "") }));
    },
  },
  watch: {
    value(v) {
      if (v) { this.to = null; this.note = ""; this.error = ""; loadBranches(); }
    },
  },
  methods: {
    send() {
      this.busy = true;
      this.error = "";
      api.myApiClient
        .post("branches/transfer", { scan_request_id: this.requestId, queue_token_id: this.tokenId, to_branch_id: this.to, note: this.note || null })
        .then((r) => { this.$emit("input", false); this.$emit("done", r.data); })
        .catch((e) => { this.error = (e.response && e.response.data && e.response.data.message) || "Could not transfer. Please try again."; })
        .then(() => { this.busy = false; });
    },
  },
};
</script>
