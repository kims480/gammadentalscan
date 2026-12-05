<template>
  <v-dialog
    :value="value"
    :fullscreen="$vuetify.breakpoint.xsOnly"
    :max-width="1100"
    scrollable
    transition="dialog-bottom-transition"
    content-class="gdv-dialog"
    @input="$emit('input', $event)"
  >
    <v-card class="gdv-dialog__card" color="#f3f7f3">
      <v-toolbar color="#138012" dark flat dense class="gdv-dialog__bar flex-grow-0">
        <v-icon left>mdi-clipboard-text-outline</v-icon>
        <v-toolbar-title class="subtitle-1 font-weight-medium">Request details</v-toolbar-title>
        <v-spacer></v-spacer>
        <v-btn text @click="close">
          <v-icon left>mdi-close</v-icon> Close
        </v-btn>
      </v-toolbar>
      <v-card-text class="pa-3 pa-sm-4 gdv-dialog__body">
        <request-view
          v-if="value && requestId"
          :request-id="requestId"
          :preview="preview"
          embedded
          :read-only="readOnly"
          @close="close"
          @status-changed="$emit('status-changed', $event)"
        />
      </v-card-text>
    </v-card>
  </v-dialog>
</template>

<script>
import RequestView from "./RequestView.vue";

// The list pages open this: same view as the full page, inside a dialog
// (full screen on phones, sticky title bar with a visible Close button).
export default {
  name: "RequestViewDialog",
  components: { RequestView },
  props: {
    value: { type: Boolean, default: false },
    requestId: { type: [Number, String], default: null },
    preview: { type: Object, default: null },
    readOnly: { type: Boolean, default: false },
  },
  methods: {
    close() {
      this.$emit("input", false);
    },
  },
};
</script>

<style>
.gdv-dialog__card {
  display: flex;
  flex-direction: column;
  max-height: 100%;
}
.gdv-dialog__body {
  overflow-y: auto;
}
</style>
