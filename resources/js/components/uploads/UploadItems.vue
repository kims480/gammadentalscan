<template>
  <ul class="upl-items" data-test="upload-items">
    <li v-for="it in items" :key="it.uid" class="upl-item" :class="'upl-item--' + it.state">
      <v-icon small :color="look(it).color" class="mr-2">{{ look(it).icon }}</v-icon>
      <div class="upl-item__main">
        <div class="upl-item__name" :title="it.name">{{ it.name }}</div>
        <v-progress-linear
          v-if="it.state === 'uploading' || it.state === 'saving'"
          :value="it.percent"
          :indeterminate="it.state === 'saving'"
          color="light-green darken-4"
          height="6"
          rounded
          class="my-1"
        ></v-progress-linear>
        <div class="caption" :class="{ 'red--text': it.state === 'failed' }">{{ text(it) }}</div>
      </div>
      <v-btn v-if="it.state === 'failed' || it.state === 'canceled'" x-small outlined color="primary" :disabled="busy" data-test="retry" @click="$emit('retry', it)">
        <v-icon left x-small>mdi-refresh</v-icon> Retry
      </v-btn>
      <v-btn v-else-if="it.state === 'uploading' || it.state === 'queued'" x-small text color="red darken-1" data-test="cancel" @click="$emit('cancel', it)">Cancel</v-btn>
    </li>
  </ul>
</template>

<script>
import { bytes } from "@/services/uploads";

// One row per file of the upload box: state, live percent, a Retry after a failure and Cancel while it runs.
// item = { uid, name, size, state: queued|uploading|saving|done|failed|canceled, percent, error, after }
export default {
  name: "UploadItems",
  props: { items: { type: Array, required: true }, busy: { type: Boolean, default: false } },
  methods: {
    look(it) {
      return (
        {
          queued: { icon: "mdi-clock-outline", color: "blue-grey" },
          uploading: { icon: "mdi-cloud-upload-outline", color: "blue darken-1" },
          saving: { icon: "mdi-content-save-outline", color: "blue darken-1" },
          done: { icon: "mdi-check-circle-outline", color: "green darken-1" },
          failed: { icon: "mdi-alert-circle-outline", color: "red darken-1" },
          canceled: { icon: "mdi-cancel", color: "grey darken-1" },
        }[it.state] || { icon: "mdi-file", color: "grey" }
      );
    },
    text(it) {
      const size = bytes(it.size);
      if (it.state === "queued") return size + " - waiting";
      if (it.state === "uploading") return size + " - uploading " + it.percent + "%";
      if (it.state === "saving") return "Saving to the request...";
      if (it.state === "done") return size + " - " + (it.after || "done");
      if (it.state === "canceled") return "Canceled";
      return it.error || "The upload failed.";
    },
  },
};
</script>

<style>
.upl-items {
  list-style: none;
  margin: 0 0 12px;
  padding: 0;
}
.upl-item {
  display: flex;
  align-items: center;
  gap: 4px;
  padding: 6px 0;
  border-bottom: 1px solid #eceff1;
}
.upl-item:last-child {
  border-bottom: 0;
}
.upl-item__main {
  flex: 1 1 auto;
  min-width: 0;
}
.upl-item__name {
  font-size: 13px;
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
