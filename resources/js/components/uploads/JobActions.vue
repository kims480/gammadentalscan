<template>
  <span class="upl-actions">
    <v-btn v-if="can.retry" x-small outlined color="primary" :loading="busy" data-test="act-retry" @click="$emit('act', { name: 'retry', job })">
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
    <v-btn v-if="canOpen && job.scan_request_id" x-small text :to="{ name: 'request-view', params: { id: job.scan_request_id } }" data-test="act-open">
      <v-icon left x-small>mdi-open-in-new</v-icon> Open request
    </v-btn>
  </span>
</template>

<script>
// Row actions of the Upload monitor. A browser upload can only be started again from its request page (the file is in
// the browser that started it); a clinic copy is steered on the clinic PC that runs it.
export default {
  name: "JobActions",
  props: {
    job: { type: Object, required: true },
    canManage: Boolean,
    canOpen: Boolean,
    busy: Boolean,
  },
  computed: {
    can() {
      const j = this.job;
      const push = j.kind === "push";
      const active = ["queued", "waiting_network", "uploading"].includes(j.status);
      const mine = j.this_server;
      return {
        retry: this.canManage && push && mine && ["failed", "canceled", "waiting_network"].includes(j.status),
        push: this.canManage && push && mine && ["queued", "waiting_network", "failed", "canceled"].includes(j.status),
        cancel: this.canManage && (push ? mine : true) && (active || (j.status === "failed" && !!j.next_attempt_at)),
        remote: this.canManage && push && !mine && j.status !== "completed",
      };
    },
  },
};
</script>
