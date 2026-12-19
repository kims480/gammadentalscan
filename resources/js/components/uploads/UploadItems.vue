<template>
  <ul class="upl-items" data-test="upload-items">
    <li v-for="it in items" :key="it.uid" class="upl-item" :class="'upl-item--' + it.state" :data-state="it.state">
      <v-icon small :color="look(it).color" class="mr-2">{{ look(it).icon }}</v-icon>
      <div class="upl-item__main">
        <div class="upl-item__name" :title="it.name">{{ it.name }}</div>
        <v-progress-linear
          v-if="['uploading', 'saving', 'waiting', 'paused'].includes(it.state)"
          :value="it.percent"
          :indeterminate="it.state === 'saving'"
          :color="it.state === 'waiting' ? 'orange darken-2' : it.state === 'paused' ? 'grey' : 'light-green darken-4'"
          height="6"
          rounded
          class="my-1"
        ></v-progress-linear>
        <div class="caption" :class="{ 'red--text': it.state === 'failed' }">{{ text(it) }}</div>
      </div>
      <template v-if="['uploading', 'waiting'].includes(it.state)">
        <v-btn x-small text color="blue-grey darken-1" data-test="pause" @click="pause(it)"><v-icon left x-small>mdi-pause</v-icon> Pause</v-btn>
      </template>
      <v-btn v-if="['paused', 'failed', 'canceled'].includes(it.state)" x-small outlined color="primary" data-test="resume" @click="resume(it)">
        <v-icon left x-small>mdi-play</v-icon> {{ it.state === "canceled" ? "Retry" : "Resume" }}
      </v-btn>
      <v-btn v-if="['queued', 'uploading', 'waiting', 'paused'].includes(it.state)" x-small text color="red darken-1" data-test="cancel" @click="cancel(it)">Cancel</v-btn>
    </li>
  </ul>
</template>

<script>
import { bytes } from "@/services/uploads";
import { pause, resume, cancel, speedText } from "@/services/uploadManager";

// One row per file of the upload box. The file is an upload task of the upload engine: its state and percent are live, and
// the engine keeps going if this page is left. Pause / Resume / Cancel talk to the engine.
// item = task { uid, name, size, state: queued|uploading|waiting|paused|saving|done|failed|canceled, percent, error, note, after }
export default {
  name: "UploadItems",
  props: { items: { type: Array, required: true }, busy: { type: Boolean, default: false } },
  methods: {
    pause,
    resume,
    cancel,
    look(it) {
      return (
        {
          queued: { icon: "mdi-clock-outline", color: "blue-grey" },
          uploading: { icon: "mdi-cloud-upload-outline", color: "blue darken-1" },
          waiting: { icon: "mdi-wifi-off", color: "orange darken-2" },
          paused: { icon: "mdi-pause-circle-outline", color: "grey darken-1" },
          saving: { icon: "mdi-content-save-outline", color: "blue darken-1" },
          done: { icon: "mdi-check-circle-outline", color: "green darken-1" },
          failed: { icon: "mdi-alert-circle-outline", color: "red darken-1" },
          canceled: { icon: "mdi-cancel", color: "grey darken-1" },
        }[it.state] || { icon: "mdi-file", color: "grey" }
      );
    },
    text(it) {
      const size = bytes(it.size);
      if (it.state === "queued") return size + " - waiting for its turn";
      if (it.state === "uploading") return size + " - uploading " + it.percent + "% (" + bytes(it.sent) + ")" + (speedText(it) ? " - " + speedText(it) : "");
      if (it.state === "waiting") return it.note || "Connection lost. Trying again.";
      if (it.state === "paused") return it.percent + "% sent. " + (it.note || "Paused.");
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
