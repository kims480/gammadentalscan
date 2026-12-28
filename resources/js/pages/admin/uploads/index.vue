<template>
  <div class="gds-page upl-page">
    <gds-page-header
      title="Upload monitor"
      subtitle="Every file upload and cloud copy: what is done, what is running, what needs attention"
      icon="mdi-cloud-upload-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Results & storage' }, { text: 'Upload monitor' }]"
    >
      <template #primary>
        <v-btn outlined color="primary" :loading="loading" data-test="refresh" @click="load(true)"><v-icon left>mdi-refresh</v-icon>Refresh</v-btn>
      </template>
    </gds-page-header>

    <!-- summary tiles: they also filter the list -->
    <v-row dense class="mb-2">
      <v-col v-for="t in tiles" :key="t.key" cols="6" md="3">
        <button type="button" class="gds-card pa-3 upl-tile" :class="{ 'upl-tile--on': filterKey === t.key }" :data-test="'tile-' + t.key" @click="pickTile(t)">
          <div class="d-flex align-center mb-1">
            <v-icon :color="t.color" class="mr-2" :class="{ 'upl-spin': t.key === 'uploading' && t.value > 0 }">{{ t.icon }}</v-icon>
            <span class="gds-caption">{{ t.label }}</span>
          </div>
          <div class="upl-tile__value">{{ t.value }}</div>
          <div class="gds-caption upl-tile__hint">{{ t.hint }}</div>
        </button>
      </v-col>
    </v-row>

    <div class="gds-card pa-3 mb-3">
      <div class="d-flex flex-wrap align-center upl-filters">
        <v-text-field v-model="f.q" prepend-inner-icon="mdi-magnify" label="Search file name or request number" dense outlined hide-details clearable class="upl-search" data-test="search" @input="debounced"></v-text-field>
        <v-select v-model="f.status" :items="statusItems" label="Status" dense outlined hide-details clearable class="upl-sel" data-test="f-status" @change="reset"></v-select>
        <v-select v-model="f.destination" :items="destItems" label="Destination" dense outlined hide-details clearable class="upl-sel" data-test="f-dest" @change="reset"></v-select>
        <v-select v-if="branchState.canSwitch" v-model="f.branch" :items="branchItems" label="Branch" dense outlined hide-details clearable class="upl-sel" @change="reset"></v-select>
        <v-select v-model="f.range" :items="rangeItems" label="Date" dense outlined hide-details class="upl-sel" data-test="f-range" @change="reset"></v-select>
        <v-btn v-if="filtered" text small color="primary" @click="clear">Clear filters</v-btn>
        <v-spacer />
        <span class="gds-caption upl-live" :title="live ? 'Updating every few seconds' : 'Updates every 30 seconds while nothing is running'">
          <v-icon x-small :color="live ? 'green' : 'grey'" :class="{ 'upl-pulse': live }">mdi-circle</v-icon>
          {{ live ? "Live" : "Idle" }}
        </span>
      </div>
    </div>

    <div class="gds-card pa-0">
      <div v-if="error && !rows.length" class="pa-4">
        <gds-error-state title="Could not load the uploads" :message="error" retry-text="Retry" @retry="load(true)" />
      </div>
      <div v-else-if="!rows.length && loading" class="pa-4"><v-progress-linear indeterminate color="green"></v-progress-linear></div>
      <div v-else-if="!rows.length" class="pa-4">
        <gds-empty-state
          icon="mdi-cloud-upload-outline"
          :title="filtered ? 'No uploads match these filters' : 'No uploads yet'"
          :text="filtered ? 'Try another status or a longer date range.' : 'Files uploaded from a request page, and the copies a branch PC sends to the cloud, are listed here.'"
        >
          <v-btn v-if="filtered" depressed color="primary" @click="clear">Clear filters</v-btn>
        </gds-empty-state>
      </div>

      <template v-else>
        <v-alert v-if="error" type="warning" dense text class="ma-3 caption">{{ error }} Showing the last list.</v-alert>

        <!-- desktop / tablet: table -->
        <div class="d-none d-md-block upl-scroll">
          <table class="upl-table" data-test="upload-table">
            <thead>
              <tr>
                <th>File</th>
                <th>Request</th>
                <th v-if="showBranch">Branch</th>
                <th>From &rarr; to</th>
                <th class="text-right">Size</th>
                <th style="min-width: 150px">Progress</th>
                <th>Status</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="j in rows" :key="j.id" :data-job="j.id" :data-status="j.status">
                <td class="upl-file">
                  <div class="upl-name" :title="j.file_name">{{ j.file_name }}</div>
                  <div v-if="j.created_by" class="gds-caption">{{ j.created_by }}</div>
                  <div class="gds-caption">{{ when(j.finished_at || j.started_at || j.created_at) }}</div>
                </td>
                <td>
                  <router-link v-if="j.scan_request_id && canOpen" :to="{ name: 'request-view', params: { id: j.scan_request_id } }">{{ j.rq_num || "#" + j.scan_request_id }}</router-link>
                  <span v-else>{{ j.rq_num || "-" }}</span>
                  <div v-if="j.patient" class="gds-caption"><bdi>{{ j.patient }}</bdi></div>
                </td>
                <td v-if="showBranch">{{ j.branch || "-" }}</td>
                <td>
                  <span class="upl-route"><v-icon x-small>{{ j.kind === "push" ? "mdi-nas" : "mdi-monitor" }}</v-icon> {{ j.kind === "push" ? "Clinic PC" : "Browser" }}</span>
                  <v-icon x-small>mdi-arrow-right</v-icon>
                  <span class="upl-route"><v-icon x-small :color="destOf(j).color">{{ destOf(j).icon }}</v-icon> {{ destOf(j).label }}</span>
                </td>
                <td class="text-right text-no-wrap">{{ size(j.size) }}</td>
                <td>
                  <v-progress-linear :value="j.percent" :indeterminate="unknownProgress(j)" :color="barColor(j)" height="8" rounded></v-progress-linear>
                  <div class="gds-caption mt-1">{{ progressText(j) }}</div>
                </td>
                <td>
                  <v-chip x-small label dark :color="stat(j).color"><v-icon left x-small>{{ stat(j).icon }}</v-icon>{{ stat(j).text }}</v-chip>
                  <div v-if="j.last_error" class="upl-err" :title="j.last_error">{{ j.last_error }}</div>
                  <div class="gds-caption">{{ tries(j) }}<span v-if="retryAt(j)"> &middot; next try {{ retryAt(j) }}</span></div>
                </td>
                <td class="text-right upl-actions">
                  <job-actions :job="j" :can-manage="canManage" :can-open="canOpen" :busy="acting === j.id" @act="act" />
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- phones: one card per transfer -->
        <div class="d-md-none" data-test="upload-cards">
          <div v-for="j in rows" :key="j.id" class="upl-card" :data-job="j.id" :data-status="j.status">
            <div class="d-flex align-start">
              <div class="upl-card__main">
                <div class="upl-name" :title="j.file_name">{{ j.file_name }}</div>
                <div class="gds-caption">
                  <router-link v-if="j.scan_request_id && canOpen" :to="{ name: 'request-view', params: { id: j.scan_request_id } }">{{ j.rq_num || "#" + j.scan_request_id }}</router-link>
                  <span v-else>{{ j.rq_num || "" }}</span>
                  <span v-if="j.patient" dir="auto"> &middot; {{ j.patient }}</span>
                  <span v-if="showBranch && j.branch"> &middot; {{ j.branch }}</span>
                  &middot; {{ size(j.size) }}
                </div>
              </div>
              <v-chip x-small label dark :color="stat(j).color" class="ml-2 flex-shrink-0"><v-icon left x-small>{{ stat(j).icon }}</v-icon>{{ stat(j).text }}</v-chip>
            </div>
            <div class="gds-caption my-1">
              {{ j.kind === "push" ? "Clinic PC" : "Browser" }} <v-icon x-small>mdi-arrow-right</v-icon>
              <v-icon x-small :color="destOf(j).color">{{ destOf(j).icon }}</v-icon> {{ destOf(j).label }}
            </div>
            <v-progress-linear :value="j.percent" :indeterminate="unknownProgress(j)" :color="barColor(j)" height="8" rounded></v-progress-linear>
            <div class="gds-caption mt-1">{{ progressText(j) }} &middot; {{ j.attempts || 0 }} {{ j.attempts === 1 ? "try" : "tries" }} &middot; {{ when(j.finished_at || j.started_at || j.created_at) }}</div>
            <div v-if="j.last_error" class="upl-err">{{ j.last_error }}</div>
            <div v-if="retryAt(j)" class="gds-caption">Next try {{ retryAt(j) }}</div>
            <div class="mt-1">
              <job-actions :job="j" :can-manage="canManage" :can-open="canOpen" :busy="acting === j.id" @act="act" />
            </div>
          </div>
        </div>

        <div class="d-flex align-center flex-wrap pa-3">
          <span class="gds-caption">{{ meta.total }} transfer{{ meta.total === 1 ? "" : "s" }}</span>
          <v-spacer />
          <v-pagination v-if="meta.last_page > 1" v-model="page" :length="meta.last_page" :total-visible="5" @input="load(true)"></v-pagination>
        </div>
      </template>
    </div>
    <retry-upload-dialog v-model="retryOpen" :job="retryJob" @done="retried" @changed="load(false)" />
</div>
</template>

<script>
import { mapGetters } from "vuex";
import { Uploads, DESTINATIONS, STATUSES, bytes, apiMessage } from "@/services/uploads";
import { branchState, loadBranches } from "@/utils/branches";
import { formatDateTime } from "@/components/requests/view/viewModel";
import JobActions from "@/components/uploads/JobActions.vue";
import RetryUploadDialog from "@/components/uploads/RetryUploadDialog.vue";
import { taskFor, cancel as cancelTask } from "@/services/uploadManager";
import { continueCopy } from "@/services/driveCopy";
import { getSession } from "@/services/driveTransfer";

// The Upload monitor: one list for every upload to every destination (browser uploads and the clinic PC's copies to the cloud).
export default {
  name: "UploadMonitor",
  components: { JobActions, RetryUploadDialog },
  data() {
    return {
      branchState,
      rows: [],
      meta: { total: 0, last_page: 1, per_page: 25 },
      server: { clinic: false, role: "cloud", can_manage: false },
      sum: { by_status: {}, uploading: 0, waiting: 0, failed: 0, completed_today: 0, active: 0, bytes_active: 0, bytes_done_active: 0 },
      f: { q: "", status: "", destination: "", branch: "", range: "30" },
      filterKey: "",
      page: 1,
      loading: false,
      error: "",
      acting: null,
      retryOpen: false,
      retryJob: null,
      timer: null,
      debounce: null,
      now: Date.now(),
    };
  },
  computed: {
    ...mapGetters(["userPermissions"]),
    roleNames() {
      const r = this.userPermissions || [];
      return (Array.isArray(r) ? r : [r]).map((x) => String((x && x.name) || x).toUpperCase());
    },
    canManage() {
      return this.server.can_manage || this.roleNames.some((n) => ["SUPER_ADMIN", "DEVELOPER", "ADMIN"].includes(n));
    },
    canOpen() {
      return this.roleNames.some((n) => ["SUPER_ADMIN", "DEVELOPER", "ADMIN"].includes(n));
    },
    showBranch() {
      return branchState.canSwitch && !branchState.selected;
    },
    live() {
      return this.sum.active > 0;
    },
    filtered() {
      return !!(this.f.q || this.f.status || this.f.destination || this.f.branch || this.f.range !== "30");
    },
    tiles() {
      const s = this.sum;
      return [
        { key: "uploading", label: "Uploading now", value: s.uploading, icon: "mdi-cloud-upload-outline", color: "blue darken-1", hint: s.bytes_active ? bytes(s.bytes_done_active) + " of " + bytes(s.bytes_active) : "Nothing is being sent", status: "uploading" },
        { key: "waiting", label: "Waiting for internet", value: s.waiting, icon: "mdi-wifi-off", color: "orange darken-2", hint: "Sent automatically when it is back", status: "waiting" },
        { key: "completed", label: "Completed today", value: s.completed_today, icon: "mdi-check-circle-outline", color: "green darken-1", hint: "Finished since midnight", status: "completed", range: "today" },
        { key: "failed", label: "Failed", value: s.failed, icon: "mdi-alert-circle-outline", color: "red darken-1", hint: s.failed ? "Open to retry (last 30 days)" : "Nothing needs attention", status: "failed" },
      ];
    },
    statusItems() {
      return [{ text: "In progress (all)", value: "active" }, { text: "Waiting (queued or no internet)", value: "waiting" }].concat(
        Object.keys(STATUSES).map((k) => ({ text: STATUSES[k].text, value: k }))
      );
    },
    destItems() {
      return ["clinic", "gdrive", "s3", "server", "onprem", "cloud"].map((k) => ({ text: DESTINATIONS[k].label, value: k }));
    },
    branchItems() {
      return branchState.branches.filter((b) => b.active).map((b) => ({ text: b.name, value: String(b.id) }));
    },
    rangeItems() {
      return [{ text: "Today", value: "today" }, { text: "Last 7 days", value: "7" }, { text: "Last 30 days", value: "30" }, { text: "All time", value: "all" }];
    },
  },
  created() {
    if (this.$route.query.status) this.f.status = String(this.$route.query.status);
    loadBranches();
    this.load(true);
    document.addEventListener("visibilitychange", this.onVisible);
    this.schedule();
  },
  beforeDestroy() {
    clearTimeout(this.timer);
    clearTimeout(this.debounce);
    document.removeEventListener("visibilitychange", this.onVisible);
  },
  methods: {
    size: (n) => (n ? bytes(n) : "-"),
    when(v) {
      return v ? formatDateTime(v) : "-";
    },
    stat(j) {
      return STATUSES[j.status] || STATUSES.queued;
    },
    destOf(j) {
      const d = DESTINATIONS[j.destination] || { label: j.destination, icon: "mdi-cloud", color: "grey" };
      return d;
    },
    // a clinic push seen from the online server has no live numbers (they stay on the branch PC)
    unknownProgress(j) {
      return j.status === "uploading" && !j.live && j.percent === 0;
    },
    barColor(j) {
      return { completed: "green", failed: "red lighten-1", canceled: "grey", waiting_network: "orange", queued: "blue-grey", uploading: "blue" }[j.status] || "blue";
    },
    progressText(j) {
      if (j.status === "completed") return "100%";
      if (j.status === "uploading") return this.unknownProgress(j) ? "In progress at the branch PC" : j.percent + "% (" + bytes(j.bytes_done) + ")";
      return j.percent ? j.percent + "%" : "-";
    },
    tries(j) {
      const n = j.attempts || 0;
      return n + (n === 1 ? " try" : " tries");
    },
    retryAt(j) {
      if (!j.next_attempt_at || !["failed", "waiting_network", "queued"].includes(j.status)) return "";
      const t = new Date(j.next_attempt_at).getTime();
      if (!t) return "";
      return t <= this.now ? "now" : "at " + formatDateTime(j.next_attempt_at).slice(11);
    },
    params() {
      const p = { page: this.page, per_page: 25 };
      if (this.f.q) p.q = this.f.q;
      if (this.f.status) p.status = this.f.status;
      if (this.f.destination) p.destination = this.f.destination;
      if (this.f.branch) p.branch = this.f.branch;
      const days = { today: 0, 7: 7, 30: 30 }[this.f.range];
      if (days !== undefined) {
        const d = new Date();
        d.setDate(d.getDate() - days);
        p.from = d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
      }
      return p;
    },
    load(spin) {
      if (spin) this.loading = true;
      const p = this.params();
      const sp = this.f.branch ? { branch: this.f.branch } : {};
      return Promise.all([Uploads.list(p), Uploads.summary(sp)])
        .then(([list, sum]) => {
          this.rows = list.data || [];
          this.meta = list.meta;
          this.server = list.server || this.server;
          this.sum = sum;
          this.error = "";
          if (this.page > this.meta.last_page && this.meta.last_page > 0) {
            this.page = this.meta.last_page;
          }
        })
        .catch((e) => {
          this.error = !e.response ? "No connection to the server." : apiMessage(e, "The server could not list the uploads.");
        })
        .then(() => {
          this.loading = false;
          this.now = Date.now();
        });
    },
    // fast while something runs, slow when idle, paused while the tab is hidden
    schedule() {
      clearTimeout(this.timer);
      this.timer = setTimeout(() => {
        if (!document.hidden) this.load(false);
        this.schedule();
      }, this.live ? 3000 : 30000);
    },
    onVisible() {
      if (!document.hidden) {
        this.load(false);
        this.schedule();
      }
    },
    debounced() {
      clearTimeout(this.debounce);
      this.debounce = setTimeout(this.reset, 350);
    },
    reset() {
      this.page = 1;
      this.filterKey = "";
      this.load(true);
    },
    pickTile(t) {
      if (this.filterKey === t.key) return this.clear();
      this.f.status = t.status;
      this.f.range = t.range || "30";
      this.page = 1;
      this.load(true).then(() => {
        this.filterKey = t.key;
      });
    },
    clear() {
      this.f = { q: "", status: "", destination: "", branch: "", range: "30" };
      this.filterKey = "";
      this.page = 1;
      this.load(true);
    },
    // a failed browser upload: ask for the original file again, in a dialog
    retried() {
      this.$toasted.success("Uploaded again", { position: "top-center" }).goAway(2500);
      this.load(false);
    },
    async act({ name, job }) {
      if (name === "again") {
        this.retryJob = job;
        this.retryOpen = true;
        return;
      }
      if (name === "copy-again") {
        // a Copy to Google Drive continues from this computer's Drive session (no file to choose: it is read from its storage)
        try {
          await continueCopy(job, (getSession(job.id) || {}).folderId, () => this.load(false));
          this.$toasted.success("Copying again", { position: "top-center" }).goAway(2500);
        } catch (e) {
          this.$toasted.error((e && e.message) || "That did not work.", { position: "top-center" }).goAway(5000);
        }
        setTimeout(() => this.load(false), 600);
        return;
      }
      if (name === "cancel" && taskFor(job.id)) {
        cancelTask(taskFor(job.id)); // this browser holds the file: stop the transfer itself too
        this.$toasted.success("Canceled", { position: "top-center" }).goAway(2500);
        setTimeout(() => this.load(false), 600);
        return;
      }
      this.acting = job.id;
      try {
        const res = await Uploads[name === "push" ? "pushNow" : name](job.id);
        const msg = { retry: "Queued again", cancel: "Canceled", push: res.job && res.job.status === "completed" ? "Copied to the cloud" : "Tried to push now" }[name];
        this.$toasted.success(msg, { position: "top-center" }).goAway(2500);
      } catch (e) {
        this.$toasted.error(apiMessage(e, "That did not work."), { position: "top-center" }).goAway(5000);
      }
      this.acting = null;
      this.load(false);
    },
  },
};
</script>

<style>
.upl-tile {
  width: 100%;
  text-align: left;
  cursor: pointer;
  border: 2px solid transparent !important;
  transition: border-color 0.15s;
}
.upl-tile:focus-visible,
.upl-tile--on {
  border-color: #2e7d32 !important;
  outline: none;
}
.upl-tile__value {
  font-size: 26px;
  font-weight: 700;
  line-height: 1.1;
}
.upl-tile__hint {
  min-height: 18px;
}
.upl-filters {
  gap: 10px;
}
.upl-search {
  flex: 1 1 240px;
  min-width: 200px;
}
.upl-sel {
  flex: 0 1 170px;
  min-width: 140px;
}
.upl-live {
  white-space: nowrap;
}
.upl-pulse {
  animation: upl-pulse 1.4s ease-in-out infinite;
}
.upl-spin {
  animation: upl-rot 1.6s linear infinite;
}
@keyframes upl-pulse {
  50% {
    opacity: 0.25;
  }
}
@keyframes upl-rot {
  to {
    transform: rotate(360deg);
  }
}
.upl-scroll {
  overflow-x: auto;
}
.upl-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}
.upl-table th {
  text-align: left;
  font-weight: 600;
  font-size: 12px;
  color: #455a64 !important;
  background: #eef3ef !important;
  padding: 10px 7px;
  border: 0 !important;
  border-bottom: 1px solid #cfd8dc !important;
  white-space: nowrap;
}
.upl-table td:nth-child(2) {
  white-space: nowrap;
  font-size: 12px;
}
.upl-table td {
  padding: 10px 7px;
  border-bottom: 1px solid #eceff1;
  vertical-align: top;
}
.upl-table tr:last-child td {
  border-bottom: 0;
}
.upl-file {
  max-width: 200px;
}
.upl-name {
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.upl-actions {
  min-width: 90px;
}
.upl-actions .v-btn {
  display: flex;
  margin: 2px 0 2px auto;
}
.upl-route {
  white-space: nowrap;
}
.upl-err {
  color: #c62828;
  font-size: 12px;
  max-width: 200px;
  white-space: normal;
  word-break: break-word;
}
.upl-card {
  padding: 12px 14px;
  border-bottom: 1px solid #eceff1;
}
.upl-card:last-child {
  border-bottom: 0;
}
.upl-card__main {
  flex: 1 1 auto;
  min-width: 0;
}
.upl-card .upl-err {
  white-space: normal;
  max-width: none;
}
</style>
