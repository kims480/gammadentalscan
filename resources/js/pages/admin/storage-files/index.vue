<template>
  <div class="gds-page sf-page">
    <gds-page-header
      title="File storage"
      subtitle="Every place scan files are kept: what is stored, a check that it is really there, and a log of everything that happened to each file"
      icon="mdi-database-search-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Results & storage' }, { text: 'File storage' }]"
    >
      <template #primary>
        <v-btn outlined color="primary" :loading="loading" data-test="refresh" @click="refresh"><v-icon left>mdi-refresh</v-icon>Refresh</v-btn>
      </template>
    </gds-page-header>

    <v-tabs v-model="tab" color="green darken-2" class="mb-3 gds-card" data-test="tabs">
      <v-tab data-test="tab-files"><v-icon left small>mdi-folder-multiple-outline</v-icon>Stored files</v-tab>
      <v-tab data-test="tab-manager"><v-icon left small>mdi-folder-search-outline</v-icon>File manager</v-tab>
      <v-tab data-test="tab-log"><v-icon left small>mdi-history</v-icon>Activity log</v-tab>
    </v-tabs>

    <v-tabs-items v-model="tab" class="transparent">
      <!-- ============================================================ stored files -->
      <v-tab-item>
        <v-row dense class="mb-2">
          <v-col v-for="s in storages" :key="s.storage" cols="12" sm="6" md="3">
            <button type="button" class="gds-card pa-3 sf-card" :class="{ 'sf-card--on': storage === s.storage, 'sf-card--off': !s.configured }" :data-test="'storage-' + s.storage" @click="pick(s)">
              <div class="d-flex align-center mb-1">
                <v-icon :color="meta(s.storage).color" class="mr-2">{{ meta(s.storage).icon }}</v-icon>
                <strong class="sf-card__name">{{ s.label }}</strong>
                <v-spacer />
                <v-chip v-if="s.default" x-small label color="green" dark>Default</v-chip>
              </div>
              <template v-if="s.configured">
                <div class="sf-card__value">{{ s.files }} <span class="gds-caption">files</span></div>
                <div class="gds-caption">{{ size(s.bytes) }} recorded</div>
                <div v-if="s.disk" class="gds-caption">{{ size(s.disk.free) }} free of {{ size(s.disk.total) }}</div>
                <div v-if="s.check" class="gds-caption mt-1" :class="problems(s.check) ? 'red--text text--darken-1' : 'green--text text--darken-2'">
                  <v-icon x-small :color="problems(s.check) ? 'red darken-1' : 'green darken-1'">{{ problems(s.check) ? "mdi-alert-circle-outline" : "mdi-check-circle-outline" }}</v-icon>
                  Checked {{ when(s.check.at) }}: {{ problems(s.check) ? problems(s.check) + " to look at" : "all files found" }}
                </div>
                <div v-else-if="s.storage !== 'gdrive'" class="gds-caption mt-1">Not checked yet</div>
              </template>
              <div v-else class="gds-caption">Not set up on this server</div>
            </button>
          </v-col>
        </v-row>

        <!-- Google Drive is browsed in its own page; its files are only listed here -->
        <v-alert v-if="storage === 'gdrive'" type="info" text dense border="left" class="mb-3 caption">
          Google Drive is read through each person's Google sign-in, so the server cannot check it. Open the
          <router-link :to="{ name: 'storage' }">Google Drive page</router-link> to browse its folders. The files linked to requests are listed below.
        </v-alert>

        <div v-if="storage !== 'gdrive' && current && current.configured" class="gds-card pa-3 mb-3" data-test="check-panel">
          <div class="d-flex flex-wrap align-center" style="gap: 10px">
            <div class="sf-grow">
              <div class="font-weight-medium">Is everything really there?</div>
              <div class="gds-caption">
                Compares the files on {{ current.label }} with the records of this system: files that are missing, files with the wrong size,
                files nobody knows about and uploads that never finished.
              </div>
            </div>
            <v-tooltip bottom :disabled="canCheck">
              <template v-slot:activator="{ on }">
                <span v-on="on">
                  <v-btn color="green darken-2" dark depressed :loading="checking" :disabled="!canCheck" data-test="check-btn" @click="runCheck"><v-icon left>mdi-shield-search</v-icon>Check storage</v-btn>
                </span>
              </template>
              <span>Looks at every branch's files, so only the main branch admin or an owner can run it.</span>
            </v-tooltip>
          </div>
          <v-alert v-if="checkError" type="error" text dense class="mt-3 mb-0">{{ checkError }}</v-alert>

          <div v-if="report" class="mt-3" data-test="check-report">
            <div class="d-flex flex-wrap" style="gap: 8px">
              <v-chip small label color="green" dark><v-icon left x-small>mdi-check</v-icon>{{ report.summary.ok }} found</v-chip>
              <v-chip small label :color="report.summary.missing ? 'red' : 'grey'" dark><v-icon left x-small>mdi-file-question-outline</v-icon>{{ report.summary.missing }} missing</v-chip>
              <v-chip small label :color="report.summary.mismatch ? 'orange darken-2' : 'grey'" dark><v-icon left x-small>mdi-scale-unbalanced</v-icon>{{ report.summary.mismatch }} wrong size</v-chip>
              <v-chip v-if="report.summary.listed" small label :color="report.summary.orphans ? 'amber darken-3' : 'grey'" dark><v-icon left x-small>mdi-file-hidden</v-icon>{{ report.summary.orphans }} unknown files</v-chip>
              <v-chip v-if="report.summary.listed" small label :color="report.summary.partials ? 'amber darken-3' : 'grey'" dark><v-icon left x-small>mdi-progress-upload</v-icon>{{ report.summary.partials }} unfinished uploads</v-chip>
            </div>
            <div class="gds-caption mt-1">
              {{ report.records }} records
              <template v-if="report.files_in_storage !== null"> &middot; {{ report.files_in_storage }} files in storage ({{ size(report.bytes_in_storage) }})</template>
              &middot; took {{ report.seconds }} s
            </div>
            <v-alert v-if="report.skipped" type="warning" text dense class="mt-2 mb-0 caption">Only the first 300 files were asked about; {{ report.skipped }} more were not checked.</v-alert>
            <v-alert v-if="!report.summary.listed" type="info" text dense class="mt-2 mb-0 caption">
              This storage cannot list its contents, so only the files with a record were looked for. Unknown files and unfinished uploads cannot be found.
            </v-alert>

            <v-expansion-panels v-if="hasProblems" multiple flat class="mt-3 sf-panels">
              <v-expansion-panel v-if="report.missing.length">
                <v-expansion-panel-header><span><v-icon small color="red">mdi-file-question-outline</v-icon> Missing from storage ({{ report.summary.missing }})</span></v-expansion-panel-header>
                <v-expansion-panel-content>
                  <div v-for="m in report.missing" :key="m.id" class="sf-line"><b>{{ m.file_name }}</b> <span class="gds-caption">{{ requestLabel(m.rq_num, m.patient) }}</span></div>
                  <div class="gds-caption">The record exists but the file is gone. Upload it again from the request page.</div>
                </v-expansion-panel-content>
              </v-expansion-panel>
              <v-expansion-panel v-if="report.mismatch.length">
                <v-expansion-panel-header><span><v-icon small color="orange darken-2">mdi-scale-unbalanced</v-icon> Wrong size ({{ report.summary.mismatch }})</span></v-expansion-panel-header>
                <v-expansion-panel-content>
                  <div v-for="m in report.mismatch" :key="m.id" class="sf-line"><b>{{ m.file_name }}</b> <span class="gds-caption">{{ requestLabel(m.rq_num, m.patient) }} &middot; recorded {{ size(m.expected) }}, found {{ size(m.found) }}</span></div>
                  <div class="gds-caption">The stored file is not the size that was uploaded: it may be damaged or cut short.</div>
                </v-expansion-panel-content>
              </v-expansion-panel>
              <v-expansion-panel v-if="report.orphans.length">
                <v-expansion-panel-header><span><v-icon small color="amber darken-3">mdi-file-hidden</v-icon> Files nobody knows about ({{ report.summary.orphans }}, {{ size(report.orphans_bytes) }})</span></v-expansion-panel-header>
                <v-expansion-panel-content>
                  <div v-for="o in report.orphans" :key="o.key" class="sf-line"><span class="sf-key">{{ o.key }}</span> <span class="gds-caption">{{ size(o.size) }}</span></div>
                  <div class="gds-caption">In storage but not linked to any request (for example a request was deleted). They are listed only; nothing is removed.</div>
                </v-expansion-panel-content>
              </v-expansion-panel>
              <v-expansion-panel v-if="report.partials.length">
                <v-expansion-panel-header><span><v-icon small color="amber darken-3">mdi-progress-upload</v-icon> Unfinished uploads ({{ report.summary.partials }}, {{ size(report.partials_bytes) }})</span></v-expansion-panel-header>
                <v-expansion-panel-content>
                  <div v-for="p in report.partials" :key="p.key" class="sf-line">
                    <span class="sf-key">{{ p.key }}</span> <span class="gds-caption">{{ size(p.size) }} &middot; {{ p.age_days }} day(s) old</span>
                    <v-chip v-if="p.active" x-small label color="blue" dark class="ml-1">running now</v-chip>
                  </div>
                  <div class="d-flex align-center mt-2" style="gap: 8px">
                    <span class="gds-caption">Left behind by uploads that stopped. A person can still resume one by choosing the same file again.</span>
                    <v-spacer />
                    <v-btn v-if="storage === 'server' && isOwner" small outlined color="red darken-1" :loading="cleaning" data-test="clean-btn" @click="cleanPartials"><v-icon left small>mdi-broom</v-icon>Remove those older than 7 days</v-btn>
                  </div>
                </v-expansion-panel-content>
              </v-expansion-panel>
            </v-expansion-panels>
            <v-alert v-else type="success" text dense class="mt-3 mb-0">Everything in the records is in storage with the right size, and nothing unknown was found.</v-alert>
          </div>
        </div>

        <div class="gds-card pa-3 mb-3">
          <div class="d-flex flex-wrap align-center sf-filters">
            <v-text-field v-model="q" prepend-inner-icon="mdi-magnify" label="Search file, request number or comment" dense outlined hide-details clearable class="sf-search" data-test="file-search" @input="debounce(loadFiles)"></v-text-field>
            <v-select v-if="storage !== 'gdrive'" v-model="state" :items="stateItems" label="State" dense outlined hide-details clearable class="sf-sel" @change="resetFiles"></v-select>
            <v-select v-model="sort" :items="sortItems" label="Sort by" dense outlined hide-details class="sf-sel" @change="resetFiles"></v-select>
            <v-checkbox v-model="deleted" label="Removed files" dense hide-details class="mt-0" @change="resetFiles"></v-checkbox>
          </div>
        </div>

        <div class="gds-card pa-0">
          <div v-if="filesError && !files.length" class="pa-4"><gds-error-state title="Could not load the files" :message="filesError" retry-text="Retry" @retry="loadFiles" /></div>
          <div v-else-if="!files.length && filesLoading" class="pa-4"><v-progress-linear indeterminate color="green"></v-progress-linear></div>
          <div v-else-if="!files.length" class="pa-4">
            <gds-empty-state icon="mdi-folder-outline" :title="q || state ? 'No files match' : 'No files here yet'" :text="q || state ? 'Try another search.' : 'Files uploaded to ' + (current ? current.label : 'this storage') + ' appear here.'" />
          </div>
          <div v-else class="sf-scroll">
            <table class="sf-table" data-test="file-table">
              <thead>
                <tr><th>File</th><th>Request</th><th class="text-right">Size</th><th>Uploaded</th><th v-if="storage !== 'gdrive'">State</th><th></th></tr>
              </thead>
              <tbody>
                <tr v-for="f in files" :key="f.id" :data-file="f.id" :class="{ 'sf-deleted': f.deleted }">
                  <td><div class="sf-name" :title="f.file_name">{{ f.file_name }}</div><div v-if="f.comment" class="gds-caption">{{ f.comment }}</div></td>
                  <td><router-link v-if="f.request_id" :to="{ name: 'request-view', params: { id: f.request_id } }">{{ f.rq_num || "#" + f.request_id }}</router-link><div v-if="f.patient" class="gds-caption"><bdi>{{ f.patient }}</bdi></div></td>
                  <td class="text-right text-no-wrap">{{ f.size ? size(f.size) : "-" }}</td>
                  <td><div>{{ when(f.created_at) }}</div><div class="gds-caption">{{ f.uploaded_by }}</div></td>
                  <td v-if="storage !== 'gdrive'">
                    <v-chip v-if="f.deleted" x-small label>Removed</v-chip>
                    <v-chip v-else-if="f.state === 'ok'" x-small label color="green" dark><v-icon left x-small>mdi-check</v-icon>Found</v-chip>
                    <v-chip v-else-if="f.state === 'missing'" x-small label color="red" dark><v-icon left x-small>mdi-file-question-outline</v-icon>Missing</v-chip>
                    <v-chip v-else-if="f.state === 'size'" x-small label color="orange darken-2" dark><v-icon left x-small>mdi-scale-unbalanced</v-icon>Wrong size</v-chip>
                    <span v-else class="gds-caption">Not checked</span>
                  </td>
                  <td class="text-right text-no-wrap">
                    <v-btn v-if="f.view_link" icon x-small :href="f.view_link" target="_blank" rel="noopener" title="Open"><v-icon small>mdi-eye</v-icon></v-btn>
                    <v-btn v-if="f.download_link" icon x-small :href="f.download_link" target="_blank" rel="noopener" title="Download"><v-icon small>mdi-download</v-icon></v-btn>
                    <v-btn icon x-small title="History of this file" @click="history(f)"><v-icon small>mdi-history</v-icon></v-btn>
                    <v-btn v-if="storage !== 'gdrive'" icon x-small title="Delete for good from this storage" data-test="delete-file" @click="eraseFile(f)"><v-icon small color="red darken-1">mdi-delete-forever-outline</v-icon></v-btn>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="filesMeta.last_page > 1" class="pa-2 d-flex justify-center">
            <v-pagination v-model="filesPage" :length="filesMeta.last_page" :total-visible="7" circle color="green darken-2" @input="loadFiles"></v-pagination>
          </div>
          <div v-if="files.length" class="gds-caption pa-2 text-right">{{ filesMeta.total }} files</div>
        </div>
      </v-tab-item>

      <!-- ============================================================ file manager -->
      <v-tab-item>
        <file-explorer v-if="tab === 1" :owner="isOwner" @changed="refresh"></file-explorer>
      </v-tab-item>

      <!-- ============================================================ activity log -->
      <v-tab-item>
        <div class="gds-card pa-3 mb-3">
          <div class="d-flex flex-wrap align-center sf-filters">
            <v-text-field v-model="lf.q" prepend-inner-icon="mdi-magnify" label="Search file, request number or detail" dense outlined hide-details clearable class="sf-search" data-test="log-search" @input="debounce(resetLog)"></v-text-field>
            <v-select v-model="lf.group" :items="groupItems" label="What happened" dense outlined hide-details clearable class="sf-sel" data-test="log-group" @change="resetLog"></v-select>
            <v-select v-model="lf.storage" :items="storageItems" label="Storage" dense outlined hide-details clearable class="sf-sel" @change="resetLog"></v-select>
            <v-text-field v-model="lf.from" label="From" type="date" dense outlined hide-details class="sf-sel" @change="resetLog"></v-text-field>
            <v-text-field v-model="lf.to" label="To" type="date" dense outlined hide-details class="sf-sel" @change="resetLog"></v-text-field>
            <v-btn v-if="logFiltered" text small color="primary" @click="clearLog">Clear filters</v-btn>
          </div>
          <div v-if="lf.request || lf.job" class="mt-2">
            <v-chip small close label @click:close="lf.request = ''; lf.job = ''; resetLog()">
              <v-icon left small>mdi-filter-outline</v-icon>
              {{ lf.job ? "Upload #" + lf.job : "Request " + lf.request }}
            </v-chip>
          </div>
        </div>

        <div class="gds-card pa-0">
          <div v-if="logError && !log.length" class="pa-4"><gds-error-state title="Could not load the log" :message="logError" retry-text="Retry" @retry="loadLog" /></div>
          <div v-else-if="!log.length && logLoading" class="pa-4"><v-progress-linear indeterminate color="green"></v-progress-linear></div>
          <div v-else-if="!log.length" class="pa-4"><gds-empty-state icon="mdi-history" title="Nothing logged" text="Uploads, copies, saves and deletions of files are recorded here with who did them." /></div>
          <div v-else class="sf-scroll">
            <table class="sf-table" data-test="log-table">
              <thead>
                <tr><th>When</th><th>What happened</th><th>File</th><th>Request</th><th>Storage</th><th>By</th><th>Details</th></tr>
              </thead>
              <tbody>
                <tr v-for="e in log" :key="e.id" :data-event="e.event">
                  <td class="text-no-wrap">{{ when(e.at) }}</td>
                  <td><v-chip x-small label dark :color="eventColor(e.event)">{{ e.label }}</v-chip></td>
                  <td><div class="sf-name" :title="e.file_name">{{ e.file_name || "-" }}</div><div v-if="e.size" class="gds-caption">{{ size(e.size) }}</div></td>
                  <td><router-link v-if="e.request_id" :to="{ name: 'request-view', params: { id: e.request_id } }">{{ e.rq_num || "#" + e.request_id }}</router-link><span v-if="e.patient" class="gds-caption" dir="auto"> &middot; {{ e.patient }}</span><span v-else>-</span><span v-if="e.branch" class="gds-caption"> &middot; {{ e.branch }}</span></td>
                  <td>{{ storageLabel(e.storage) }}</td>
                  <td><span :title="[e.ip, e.device].filter(Boolean).join(' - ')">{{ e.user || "-" }}</span><div v-if="e.ip" class="gds-caption">{{ e.ip }}</div></td>
                  <td><span class="sf-detail" :title="e.detail">{{ e.detail || "" }}</span></td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="logMeta.last_page > 1" class="pa-2 d-flex justify-center">
            <v-pagination v-model="logPage" :length="logMeta.last_page" :total-visible="7" circle color="green darken-2" @input="loadLog"></v-pagination>
          </div>
          <div v-if="log.length" class="gds-caption pa-2 text-right">{{ logMeta.total }} entries</div>
        </div>
      </v-tab-item>
    </v-tabs-items>
  </div>
</template>

<script>
import { mapGetters } from "vuex";
import ServicesConst from "@/services/ServicesConst";
import { bytes, apiMessage, DESTINATIONS } from "@/services/uploads";
import { formatDateTime } from "@/components/requests/view/viewModel";
import { requestLabel } from "@/utils/people";
import FileExplorer from "@/components/storage/FileExplorer.vue";

const quiet = { localLoading: true, silent: true };
const api = () => ServicesConst.myApiClient;

// File storage: what is kept where, whether it is really there, and the log of everything that happened to every file.
export default {
  name: "StorageFiles",
  components: { FileExplorer },
  data() {
    return {
      tab: this.$route.query.tab === "log" || this.$route.query.job || this.$route.query.request ? 2 : this.$route.query.tab === "files" ? 1 : 0,
      loading: false,
      storages: [],
      canCheck: false,
      storage: "server",
      // files
      files: [],
      filesMeta: { total: 0, last_page: 1 },
      filesPage: 1,
      filesLoading: false,
      filesError: "",
      q: "",
      state: "",
      sort: "newest",
      deleted: false,
      // check
      checking: false,
      checkError: "",
      report: null,
      cleaning: false,
      // log
      log: [],
      logMeta: { total: 0, last_page: 1 },
      logPage: 1,
      logLoading: false,
      logError: "",
      lf: { q: "", group: "", storage: "", from: "", to: "", request: String(this.$route.query.request || ""), job: String(this.$route.query.job || "") },
      timer: null,
    };
  },
  computed: {
    ...mapGetters(["userPermissions"]),
    roleNames() {
      const r = this.userPermissions || [];
      return (Array.isArray(r) ? r : [r]).map((x) => String((x && x.name) || x).toUpperCase());
    },
    isOwner() {
      return this.roleNames.some((n) => ["SUPER_ADMIN", "DEVELOPER"].includes(n));
    },
    current() {
      return this.storages.find((s) => s.storage === this.storage) || null;
    },
    hasProblems() {
      const r = this.report;
      return !!r && !!(r.missing.length || r.mismatch.length || r.orphans.length || r.partials.length);
    },
    sortParams() {
      return { newest: { sort: "created_at", dir: "desc" }, oldest: { sort: "created_at", dir: "asc" }, largest: { sort: "size", dir: "desc" }, name: { sort: "file_name", dir: "asc" } }[this.sort];
    },
    stateItems() {
      return [{ text: "Found", value: "ok" }, { text: "Missing", value: "missing" }, { text: "Wrong size", value: "size" }];
    },
    sortItems() {
      return [{ text: "Newest first", value: "newest" }, { text: "Oldest first", value: "oldest" }, { text: "Largest first", value: "largest" }, { text: "Name A-Z", value: "name" }];
    },
    groupItems() {
      return [{ text: "Uploads", value: "uploads" }, { text: "Cloud copies", value: "cloud" }, { text: "Files saved or removed", value: "files" }, { text: "Storage checks and cleaning", value: "storage" }];
    },
    storageItems() {
      return ["server", "s3", "onprem", "gdrive", "clinic"].map((k) => ({ text: (DESTINATIONS[k] || { label: k }).label, value: k }));
    },
    logFiltered() {
      const f = this.lf;
      return !!(f.q || f.group || f.storage || f.from || f.to || f.request || f.job);
    },
  },
  created() {
    this.refresh();
    this.loadLog();
  },
  beforeDestroy() {
    clearTimeout(this.timer);
  },
  methods: {
    requestLabel,
    size: (n) => bytes(n),
    when: (v) => (v ? formatDateTime(v) : "-"),
    meta: (k) => ({ server: { icon: "mdi-server", color: "blue-grey" }, s3: { icon: "mdi-aws", color: "orange darken-2" }, onprem: { icon: "mdi-nas", color: "indigo" }, gdrive: { icon: "mdi-google-drive", color: "green darken-1" } }[k] || { icon: "mdi-database", color: "grey" }),
    storageLabel(k) {
      return k ? (DESTINATIONS[k] || { label: k }).label : "-";
    },
    problems: (c) => (c ? (c.missing || 0) + (c.mismatch || 0) + (c.orphans || 0) + (c.partials || 0) : 0),
    eventColor(e) {
      if (/failed/.test(e)) return "red darken-1";
      if (/canceled|deleted|purged|removed/.test(e)) return "grey darken-1";
      if (/waiting|paused|retried/.test(e)) return "orange darken-2";
      if (/completed|saved|restored/.test(e)) return "green darken-1";
      if (/storage_checked/.test(e)) return "indigo";
      return "blue darken-1";
    },
    debounce(fn) {
      clearTimeout(this.timer);
      this.timer = setTimeout(fn, 350);
    },
    refresh() {
      this.loading = true;
      return api()
        .get("storage-files/summary", quiet)
        .then((r) => {
          this.storages = r.data.storages || [];
          this.canCheck = !!r.data.can_check;
          const ok = this.storages.find((s) => s.storage === this.storage && (s.configured || s.storage === "gdrive"));
          if (!ok) this.storage = (this.storages.find((s) => s.configured) || this.storages[0] || { storage: "server" }).storage;
          return this.loadFiles();
        })
        .catch((e) => {
          this.filesError = apiMessage(e, "Could not read the storages.");
        })
        .then(() => {
          this.loading = false;
        });
    },
    pick(s) {
      if (!s.configured) return;
      this.storage = s.storage;
      this.report = null;
      this.checkError = "";
      this.state = "";
      this.resetFiles();
    },
    resetFiles() {
      this.filesPage = 1;
      this.loadFiles();
    },
    loadFiles() {
      this.filesLoading = true;
      this.filesError = "";
      return api()
        .get("storage-files", { ...quiet, params: Object.assign({ storage: this.storage, q: this.q || undefined, state: this.state || undefined, deleted: this.deleted ? 1 : undefined, page: this.filesPage, per_page: 25 }, this.sortParams) })
        .then((r) => {
          this.files = r.data.data || [];
          this.filesMeta = r.data.meta || { total: 0, last_page: 1 };
        })
        .catch((e) => {
          this.filesError = apiMessage(e, "Could not load the files.");
        })
        .then(() => {
          this.filesLoading = false;
        });
    },
    runCheck() {
      this.checking = true;
      this.checkError = "";
      api()
        .post("storage-files/check", { storage: this.storage }, quiet)
        .then((r) => {
          this.report = r.data;
          return this.refresh();
        })
        .catch((e) => {
          this.report = null;
          this.checkError = apiMessage(e, "The check could not be run.");
        })
        .then(() => {
          this.checking = false;
        });
    },
    async cleanPartials() {
      const ok = await this.$swal({ title: "Remove old unfinished uploads?", text: "Unfinished uploads older than 7 days that nobody is resuming are deleted. Finished files are not touched.", icon: "warning", showCancelButton: true, confirmButtonText: "Remove them" }).then((r) => r.isConfirmed);
      if (!ok) return;
      this.cleaning = true;
      api()
        .post("storage-files/clean-partials", { days: 7 }, quiet)
        .then((r) => {
          this.$toasted.success(r.data.removed + " unfinished upload(s) removed (" + bytes(r.data.bytes) + ")", { position: "top-center" }).goAway(3500);
          return this.runCheck();
        })
        .catch((e) => this.$toasted.error(apiMessage(e, "Could not clean up."), { position: "top-center" }).goAway(4000))
        .then(() => {
          this.cleaning = false;
        });
    },
    // erase the stored file and its record for good (Google Drive files are deleted from the request page, with the Drive sign-in)
    async eraseFile(f) {
      const label = this.current ? this.current.label : "storage";
      const esc = (t) => String(t == null ? "" : t).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
      const r = await this.$swal.fire({
        title: "Delete for good?",
        html: "<b>" + esc(f.file_name) + "</b> (" + esc(requestLabel(f.rq_num, f.patient)) + ") will be erased from <b>" + esc(label) + "</b> and removed from the system." + (f.deleted ? "" : " It also leaves its request.") + '<div style="margin-top:8px;color:#c62828">This cannot be undone. The file cannot be recovered.</div>',
        icon: "error",
        showCancelButton: true,
        focusCancel: true,
        confirmButtonText: "Delete for good",
        confirmButtonColor: "#c62828",
      });
      if (!r.isConfirmed) return;
      api()
        .post("results/" + f.id + "/delete", { permanent: true }, quiet)
        .then((res) => {
          this.$toasted.success(res.data.message || "File deleted for good", { position: "top-center" }).goAway(4000);
          return this.refresh();
        })
        .catch((e) => this.$toasted.error(apiMessage(e, "The file could not be deleted."), { position: "top-center" }).goAway(6000));
    },
    history(f) {
      this.lf = { q: "", group: "", storage: "", from: "", to: "", request: String(f.rq_num || f.request_id || ""), job: "" };
      this.tab = 2;
      this.resetLog();
    },
    resetLog() {
      this.logPage = 1;
      this.loadLog();
    },
    clearLog() {
      this.lf = { q: "", group: "", storage: "", from: "", to: "", request: "", job: "" };
      this.resetLog();
    },
    loadLog() {
      this.logLoading = true;
      this.logError = "";
      const f = this.lf;
      return api()
        .get("file-log", { ...quiet, params: { q: f.q || undefined, group: f.group || undefined, storage: f.storage || undefined, from: f.from || undefined, to: f.to || undefined, request: f.request || undefined, job: f.job || undefined, page: this.logPage, per_page: 25 } })
        .then((r) => {
          this.log = r.data.data || [];
          this.logMeta = r.data.meta || { total: 0, last_page: 1 };
        })
        .catch((e) => {
          this.logError = apiMessage(e, "Could not load the log.");
        })
        .then(() => {
          this.logLoading = false;
        });
    },
  },
};
</script>

<style>
.sf-card {
  width: 100%;
  text-align: left;
  cursor: pointer;
  border: 2px solid transparent !important;
  min-height: 118px;
  transition: border-color 0.15s;
}
.sf-card:focus-visible,
.sf-card--on {
  border-color: #2e7d32 !important;
  outline: none;
}
.sf-card--off {
  opacity: 0.6;
  cursor: default;
}
.sf-card__name {
  font-size: 14px;
}
.sf-card__value {
  font-size: 24px;
  font-weight: 700;
  line-height: 1.1;
}
.sf-grow {
  flex: 1 1 280px;
}
.sf-filters {
  gap: 10px;
}
.sf-search {
  flex: 1 1 240px;
  min-width: 200px;
}
.sf-sel {
  flex: 0 1 170px;
  min-width: 140px;
}
.sf-scroll {
  overflow-x: auto;
}
.sf-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}
.sf-table th {
  text-align: left;
  font-weight: 600;
  padding: 10px 12px;
  border-bottom: 1px solid rgba(0, 0, 0, 0.12);
  white-space: nowrap;
}
.sf-table td {
  padding: 8px 12px;
  border-bottom: 1px solid rgba(0, 0, 0, 0.06);
  vertical-align: top;
}
.sf-name {
  max-width: 260px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-weight: 500;
}
.sf-detail {
  display: inline-block;
  max-width: 320px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.sf-deleted {
  opacity: 0.55;
}
.sf-line {
  padding: 2px 0;
  word-break: break-all;
}
.sf-key {
  font-family: monospace;
  font-size: 12px;
}
.sf-panels .v-expansion-panel {
  border: 1px solid rgba(0, 0, 0, 0.08);
  margin-bottom: 6px;
  border-radius: 8px !important;
}
@media (max-width: 599px) {
  .sf-name,
  .sf-detail {
    max-width: 160px;
  }
}
</style>
