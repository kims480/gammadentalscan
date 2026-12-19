<template>
  <v-dialog :value="value" max-width="520" persistent @input="$emit('input', $event)">
    <v-card v-if="job" class="rounded-lg" data-test="retry-dialog">
      <v-card-title class="subtitle-1 font-weight-medium">
        <v-icon left color="primary">mdi-refresh</v-icon> Retry this upload
      </v-card-title>
      <v-divider></v-divider>
      <v-card-text class="pt-4">
        <div class="mb-3">
          The file of a browser upload is only on the computer that sent it, so choose it again. It is sent to the same place and
          the same row in the monitor is updated.
        </div>
        <v-simple-table dense class="mb-3 upl-retry-facts">
          <tbody>
            <tr><td class="grey--text">File</td><td class="font-weight-medium">{{ job.file_name }}</td></tr>
            <tr><td class="grey--text">Size</td><td>{{ sizeText(job.size) }}</td></tr>
            <tr><td class="grey--text">Request</td><td>{{ job.rq_num || "#" + job.scan_request_id }}</td></tr>
            <tr>
              <td class="grey--text">Goes to</td>
              <td><v-icon x-small :color="dst.color">{{ dst.icon }}</v-icon> {{ dst.label }}</td>
            </tr>
          </tbody>
        </v-simple-table>

        <v-file-input
          v-model="file"
          dense
          outlined
          clearable
          :disabled="busy"
          label="Choose the original file"
          prepend-icon="mdi-paperclip"
          :show-size="1000"
          :error-messages="mismatch ? [mismatch] : []"
          hide-details="auto"
          data-test="retry-file"
        ></v-file-input>

        <div v-if="busy || percent" class="mt-3">
          <v-progress-linear :value="percent" :color="state === 'failed' ? 'red lighten-2' : 'green darken-1'" height="8" rounded></v-progress-linear>
          <div class="gds-caption mt-1">{{ stateText }}</div>
        </div>
        <v-alert v-if="error" type="error" text dense class="mt-3 mb-0" data-test="retry-error">{{ error }}</v-alert>
        <v-alert v-if="!online" type="warning" text dense class="mt-3 mb-0">You are offline. Connect to the internet and try again.</v-alert>
      </v-card-text>
      <v-card-actions class="px-4 pb-4">
        <v-btn text :disabled="closing" @click="cancel">{{ busy ? "Stop" : "Close" }}</v-btn>
        <v-spacer></v-spacer>
        <v-btn depressed color="green darken-2" :dark="ready" :loading="busy" :disabled="!ready" data-test="retry-go" @click="go">
          Upload again <v-icon right>mdi-cloud-upload</v-icon>
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script>
// Retry for a failed browser upload (hosting server, clinic file server, Amazon S3). The failed file lived only in the browser
// that sent it, so the person picks it again; it must be the same file (name and size). The transfer then reuses the same
// monitor row: retry (counts the attempt) -> presign -> send in pieces -> save, reporting progress as it goes.
import ServicesConst from "@/services/ServicesConst";
import { DESTINATIONS, Uploads, apiStorage, apiMessage, bytes, dest, isNetworkError, loadDestinations, reportLater, sendFile } from "@/services/uploads";

export default {
  name: "RetryUploadDialog",
  props: { value: Boolean, job: { type: Object, default: null } },
  data() {
    return { file: null, busy: false, closing: false, percent: 0, state: "", error: "", holder: { xhr: null }, canceled: false, lastReport: 0, online: navigator.onLine };
  },
  computed: {
    dst() {
      return DESTINATIONS[this.job && this.job.destination] || { label: (this.job && this.job.destination) || "?", icon: "mdi-cloud-outline", color: "grey" };
    },
    mismatch() {
      const f = this.file;
      const j = this.job;
      if (!f || !j) return "";
      if (f.name !== j.file_name) return "This is not the same file. Choose \"" + j.file_name + "\".";
      if (j.size && f.size !== Number(j.size)) return "The size is different (" + bytes(f.size) + " instead of " + bytes(j.size) + "). Choose the original file.";
      return "";
    },
    ready() {
      return !!this.file && !this.mismatch && this.online;
    },
    stateText() {
      return { sending: "Sending " + this.percent + "%", saving: "Saving...", done: "Done", failed: "Failed" }[this.state] || "";
    },
  },
  watch: {
    value(open) {
      if (open) this.reset();
    },
  },
  created() {
    this.setOnline = () => {
      this.online = navigator.onLine;
    };
    window.addEventListener("online", this.setOnline);
    window.addEventListener("offline", this.setOnline);
    loadDestinations();
  },
  beforeDestroy() {
    window.removeEventListener("online", this.setOnline);
    window.removeEventListener("offline", this.setOnline);
  },
  methods: {
    sizeText: bytes,
    reset() {
      this.file = null;
      this.busy = false;
      this.closing = false;
      this.percent = 0;
      this.state = "";
      this.error = "";
      this.canceled = false;
      this.holder = { xhr: null };
    },
    cancel() {
      if (this.busy) {
        this.canceled = true;
        if (this.holder.xhr) this.holder.xhr.abort();
        return;
      }
      this.$emit("input", false);
    },
    onBytes(loaded) {
      const size = this.file.size || 1;
      this.percent = Math.min(99, Math.round((loaded / size) * 100));
      const now = Date.now();
      if (now - this.lastReport < 1500) return;
      this.lastReport = now;
      Uploads.progress(this.job.id, loaded)
        .then((r) => {
          if (r && r.cancel && this.holder.xhr) {
            this.canceled = true;
            this.holder.xhr.abort();
          }
        })
        .catch(() => {});
    },
    async go() {
      const job = this.job;
      const file = this.file;
      if (!file || this.mismatch || this.busy) return;
      this.busy = true;
      this.error = "";
      this.canceled = false;
      this.percent = 0;
      this.state = "sending";
      const storage = apiStorage(job.destination);
      try {
        await Uploads.retry(job.id); // counts the attempt and puts the row back in the queue
        await Uploads.report(job.id, { status: "uploading" }).catch(() => {});
        const api = ServicesConst.myApiClient;
        const quiet = { localLoading: true, silent: true };
        const { data } = await api.post("results/upload/presign", { request_id: job.scan_request_id, storage, files: [{ name: file.name, type: file.type || "application/octet-stream" }] }, quiet);
        const t = data.files[0];
        await sendFile(t, file, t.content_type, (loaded) => this.onBytes(loaded), this.holder, this.dst.label);
        this.state = "saving";
        this.percent = 100;
        await api.post(
          "results/upload/save",
          {
            request_id: job.scan_request_id,
            storage: data.storage,
            file_categ: { categ_name: "General", id: 1 },
            comment: "",
            push_target: dest.clinic ? dest.copyTo : undefined,
            files: [{ key: t.key, name: file.name, job_id: job.id }],
          },
          quiet
        );
        this.state = "done";
        this.busy = false;
        this.$emit("done", job);
        this.$emit("input", false);
      } catch (e) {
        this.busy = false;
        if (this.canceled || (e && e.canceled)) {
          this.state = "failed";
          this.error = "Stopped. You can press Upload again.";
          Uploads.cancel(job.id).catch(() => {});
          this.$emit("changed");
          return;
        }
        this.state = "failed";
        this.error = isNetworkError(e) || (e && e.network) ? "Lost the connection. Check the network, then press Upload again." : apiMessage(e, (e && e.message) || "The upload failed.");
        reportLater(job.id, { status: "failed", error: this.error });
        this.$emit("changed");
      }
    },
  },
};
</script>

<style>
.upl-retry-facts td {
  padding: 4px 8px !important;
  font-size: 13px;
}
</style>
