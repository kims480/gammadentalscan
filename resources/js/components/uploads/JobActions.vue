<template>
  <span class="upl-actions">
    <local-task-controls v-if="job.kind === 'upload'" :job="job" />
    <v-btn v-if="can.retry" x-small outlined color="primary" :loading="busy" data-test="act-retry" @click="$emit('act', { name: 'retry', job })">
      <v-icon left x-small>mdi-refresh</v-icon> Retry
    </v-btn>
    <v-btn v-if="can.again" x-small outlined color="primary" :disabled="busy" data-test="act-again" @click="$emit('act', { name: 'again', job })">
      <v-icon left x-small>mdi-refresh</v-icon> Retry
    </v-btn>
    <v-btn v-if="can.copyAgain" x-small outlined color="primary" :disabled="busy" data-test="act-copy-again" @click="$emit('act', { name: 'copy-again', job })">
      <v-icon left x-small>mdi-refresh</v-icon> Retry
    </v-btn>
    <v-btn v-if="can.push" x-small outlined color="green darken-2" :loading="busy" data-test="act-push" @click="$emit('act', { name: 'push', job })">
      <v-icon left x-small>mdi-cloud-upload-outline</v-icon> Push now
    </v-btn>
    <v-btn v-if="can.cancel" x-small text color="red darken-1" :disabled="busy" data-test="act-cancel" @click="$emit('act', { name: 'cancel', job })">
      <v-icon left x-small>mdi-close</v-icon> Cancel
    </v-btn>
    <v-tooltip v-if="can.remote" bottom>
      <template v-slot:activator="{ on, attrs }">
        <v-icon small color="grey" v-bind="attrs" v-on="on">mdi-nas</v-icon>
      </template>
      <span>This copy runs on the branch PC. Open the monitor from the branch PC address to retry, cancel or push it.</span>
    </v-tooltip>
    <v-btn v-if="canOpen" x-small text :to="{ name: 'storage-files', query: { job: job.id } }" data-test="act-history" title="Everything that happened to this upload">
      <v-icon left x-small>mdi-history</v-icon> History
    </v-btn>
    <v-btn v-if="canOpen && job.scan_request_id" x-small text :to="{ name: 'request-view', params: { id: job.scan_request_id } }" data-test="act-open">
      <v-icon left x-small>mdi-open-in-new</v-icon> {{ can.driveAgain ? (job.is_copy ? "Copy again" : "Upload again") : "Open request" }}
    </v-btn>
  </span>
</template>

<script>
// Row actions of the Upload monitor. A failed browser upload to the hosting server, the clinic server or S3 is retried right
// here: Retry asks for the original file again (it only ever lived in the browser that sent it). A Google Drive upload continues
// here too when this computer still holds its Drive session; otherwise its button opens the request. A clinic copy is steered on the clinic PC that runs it.
import LocalTaskControls from "@/components/uploads/LocalTaskControls.vue";
import { taskFor } from "@/services/uploadManager";
import { getSession } from "@/services/driveTransfer";

export default {
  name: "JobActions",
  components: { LocalTaskControls },
  props: {
    job: { type: Object, required: true },
    canManage: Boolean,
    canOpen: Boolean,
    busy: Boolean,
  },
  computed: {
    // the upload of this row that is running in this browser, if any
    local() {
      return taskFor(this.job.id);
    },
    can() {
      const j = this.job;
      const push = j.kind === "push";
      const active = ["queued", "waiting_network", "uploading"].includes(j.status);
      const mine = j.this_server;
      const browser = j.kind === "upload";
      const failedish = ["failed", "canceled", "waiting_network"].includes(j.status);
      const driveHere = j.destination === "gdrive" && !!getSession(j.id); // Google still holds the part that was sent
      return {
        // a Copy to Google Drive has no local file to choose: it continues from the Drive session this computer still holds
        copyAgain: this.canManage && !this.local && browser && j.is_copy && mine !== false && failedish && driveHere,
        again: this.canManage && !this.local && browser && !j.is_copy && mine !== false && failedish && (j.destination !== "gdrive" || driveHere) && !!j.scan_request_id,
        driveAgain: browser && failedish && j.destination === "gdrive" && !driveHere,
        retry: this.canManage && push && mine && ["failed", "canceled", "waiting_network"].includes(j.status),
        push: this.canManage && push && mine && ["queued", "waiting_network", "failed", "canceled"].includes(j.status),
        cancel: this.canManage && (push ? mine : true) && (active || (j.status === "failed" && !!j.next_attempt_at)),
        remote: this.canManage && push && !mine && j.status !== "completed",
      };
    },
  },
};
</script>
