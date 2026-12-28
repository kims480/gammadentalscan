<template>
  <v-dialog :value="value" max-width="520" @input="$emit('input', $event)">
    <v-card v-if="job" class="rounded-lg" data-test="retry-dialog">
      <v-card-title class="subtitle-1 font-weight-medium">
        <v-icon left color="primary">{{ task ? "mdi-cloud-upload-outline" : "mdi-refresh" }}</v-icon>
        {{ task ? "Upload" : "Retry this upload" }}
        <v-spacer></v-spacer>
        <v-btn icon small aria-label="Close" data-test="retry-x" @click="close"><v-icon>mdi-close</v-icon></v-btn>
      </v-card-title>
      <v-divider></v-divider>
      <v-card-text class="pt-4">
        <div v-if="!task" class="mb-3">
          The file of a browser upload is only on the computer that sent it, so choose it again. If part of it already reached the
          server, only the rest is sent, and the same row in the monitor is updated.
        </div>
        <v-simple-table dense class="mb-3 upl-retry-facts">
          <tbody>
            <tr><td class="grey--text">File</td><td class="font-weight-medium">{{ job.file_name }}</td></tr>
            <tr><td class="grey--text">Size</td><td>{{ sizeText(job.size) }}</td></tr>
            <tr><td class="grey--text">Request</td><td>{{ job.rq_num || "#" + job.scan_request_id }}<span v-if="job.patient" dir="auto"> &middot; {{ job.patient }}</span></td></tr>
            <tr>
              <td class="grey--text">Goes to</td>
              <td><v-icon x-small :color="dst.color">{{ dst.icon }}</v-icon> {{ dst.label }}</td>
            </tr>
          </tbody>
        </v-simple-table>

        <!-- before it starts: choose the original file -->
        <v-file-input
          v-if="!task"
          v-model="file"
          dense
          outlined
          clearable
          label="Choose the original file"
          prepend-icon="mdi-paperclip"
          :show-size="1000"
          :error-messages="mismatch ? [mismatch] : []"
          hide-details="auto"
          data-test="retry-file"
        ></v-file-input>

        <!-- once it runs: the live state, owned by the upload engine (it keeps going if this window is closed) -->
        <div v-else data-test="retry-task" :data-state="task.state">
          <v-progress-linear
            :value="task.percent"
            :indeterminate="task.state === 'saving'"
            :color="barColor"
            height="10"
            rounded
          ></v-progress-linear>
          <div class="d-flex align-center mt-2">
            <v-chip x-small label dark :color="stateLook.color" class="mr-2"><v-icon left x-small>{{ stateLook.icon }}</v-icon>{{ stateLook.text }}</v-chip>
            <span class="gds-caption">{{ task.percent }}% - {{ sizeText(task.sent) }} of {{ sizeText(task.size) }}</span>
          </div>
          <div v-if="speed" class="gds-caption mt-1">{{ speed }}</div>
          <div v-if="task.note" class="gds-caption mt-1">{{ task.note }}</div>
          <div v-if="task.state === 'uploading'" class="gds-caption grey--text mt-2">
            You can close this window: the upload keeps going and shows on the request and in the Upload monitor. Do not close the browser tab.
          </div>
          <v-alert v-if="task.error" type="error" text dense class="mt-3 mb-0" data-test="retry-error">{{ task.error }}</v-alert>
        </div>
        <v-alert v-if="!online && !task" type="warning" text dense class="mt-3 mb-0">You are offline. Connect to the internet and try again.</v-alert>
      </v-card-text>
      <v-card-actions class="px-4 pb-4 flex-wrap">
        <v-btn text data-test="retry-close" @click="close">{{ running ? "Run in background" : "Close" }}</v-btn>
        <v-spacer></v-spacer>
        <template v-if="task">
          <v-btn v-if="['uploading', 'waiting'].includes(task.state)" outlined color="blue-grey darken-1" data-test="retry-pause" @click="pause(task)">
            <v-icon left small>mdi-pause</v-icon> Pause
          </v-btn>
          <v-btn v-if="['paused', 'failed', 'canceled'].includes(task.state)" depressed color="green darken-2" dark data-test="retry-resume" @click="resume(task)">
            <v-icon left small>mdi-play</v-icon> {{ task.state === "canceled" ? "Start again" : "Resume" }}
          </v-btn>
          <v-btn v-if="!['done', 'canceled'].includes(task.state)" text color="red darken-1" data-test="retry-cancel" @click="cancelUpload">Cancel upload</v-btn>
        </template>
        <v-btn v-else depressed color="green darken-2" :dark="ready" :disabled="!ready" data-test="retry-go" @click="go">
          Upload again <v-icon right>mdi-cloud-upload</v-icon>
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script>
// Retry / follow a browser upload (hosting server, clinic file server, Amazon S3). The failed file lived only in the browser that
// sent it, so the person picks it again (same name and size). From then on the upload engine (services/uploadManager.js) owns
// the transfer: it continues from what the server already holds, reconnects by itself, and keeps going when this window is
// closed. Opening this window again for the same job shows that upload with Pause / Resume / Cancel.
import { DESTINATIONS, STATUSES, Uploads, apiStorage, bytes, dest, loadDestinations } from "@/services/uploads";
import { createTask, enqueue, pause, resume, cancel, taskFor, speedText } from "@/services/uploadManager";
import { getSession } from "@/services/driveTransfer";

export default {
  name: "RetryUploadDialog",
  props: { value: Boolean, job: { type: Object, default: null } },
  data() {
    return { file: null, started: null, online: navigator.onLine };
  },
  computed: {
    dst() {
      return DESTINATIONS[this.job && this.job.destination] || { label: (this.job && this.job.destination) || "?", icon: "mdi-cloud-outline", color: "grey" };
    },
    // the upload of this job running in this browser (or the one just started from this window)
    task() {
      if (!this.job) return null;
      const t = taskFor(this.job.id);
      if (t) return t;
      return this.started && this.started.job && this.started.job.id === this.job.id ? this.started : null;
    },
    running() {
      return !!this.task && ["queued", "uploading", "waiting", "saving"].includes(this.task.state);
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
    stateLook() {
      const s = this.task ? this.task.state : "queued";
      const map = {
        queued: STATUSES.queued,
        uploading: STATUSES.uploading,
        saving: { text: "Saving", icon: "mdi-content-save-outline", color: "blue darken-1" },
        waiting: { text: "Reconnecting", icon: "mdi-wifi-off", color: "orange darken-2" },
        paused: { text: "Paused", icon: "mdi-pause-circle-outline", color: "grey darken-1" },
        done: STATUSES.completed,
        failed: STATUSES.failed,
        canceled: STATUSES.canceled,
      };
      return map[s] || STATUSES.queued;
    },
    barColor() {
      return { waiting: "orange darken-2", paused: "grey", failed: "red lighten-2" }[this.task && this.task.state] || "green darken-1";
    },
    speed() {
      return this.task ? speedText(this.task) : "";
    },
  },
  watch: {
    value(open) {
      if (open && !taskFor(this.job && this.job.id)) {
        this.file = null;
        this.started = null;
      }
    },
    // when the upload that was started here arrives: tell the page and close
    "task.state"(state, before) {
      if (state === "done" && before && this.value) {
        this.$emit("done", this.job);
        this.$emit("input", false);
      }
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
    pause,
    resume,
    // closing never stops an upload: it just goes on in the background
    close() {
      this.$emit("input", false);
      this.$emit("changed");
    },
    cancelUpload() {
      if (window.confirm("Cancel this upload? The part that was already sent is kept, and you can start it again later.")) {
        cancel(this.task);
      }
    },
    async go() {
      if (!this.ready) return;
      const job = this.job;
      // put the monitor row back in the queue (a failed, waiting or canceled one), then hand the file to the engine
      await Uploads.retry(job.id).catch(() => {});
      this.started = createTask({
        job,
        requestId: job.scan_request_id,
        storage: apiStorage(job.destination),
        file: this.file,
        folderId: job.destination === "gdrive" ? (getSession(job.id) || {}).folderId : undefined,
        where: job.destination === "gdrive" ? "Google Drive" : undefined,
        resume: true,
        label: this.dst.label,
        pushTarget: dest.clinic ? dest.copyTo : undefined,
        after: "saved",
        onDone: () => this.$emit("changed"),
      });
      enqueue(this.started);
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
