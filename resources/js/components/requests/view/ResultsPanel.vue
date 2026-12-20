<template>
  <section class="gdv-card gdv-results" aria-labelledby="gdv-results-title">
    <header class="gdv-card__head">
      <v-icon color="green darken-2" class="mr-2">mdi-folder-multiple-image</v-icon>
      <h2 id="gdv-results-title" class="gdv-card__title">Results and files</h2>
      <v-chip x-small class="ml-2" color="green lighten-5" text-color="green darken-3" v-if="results.length">
        {{ results.length }}
      </v-chip>
      <v-spacer></v-spacer>
      <v-btn v-if="results.length" small outlined color="green darken-2" class="no-print mr-2" @click="share([])">
        <v-icon left small>mdi-share-variant-outline</v-icon> Share
      </v-btn>
      <v-tooltip bottom v-if="canManage">
        <template v-slot:activator="{ on, attrs }">
          <v-btn
            small
            :outlined="!showAdmin"
            :depressed="showAdmin"
            color="green darken-2"
            :dark="showAdmin"
            class="no-print"
            v-bind="attrs"
            v-on="on"
            @click="showAdmin = !showAdmin"
          >
            <v-icon left small>mdi-cloud-upload-outline</v-icon>
            {{ showAdmin ? "Hide upload tools" : "Upload / manage" }}
          </v-btn>
        </template>
        <span>Upload result files ({{ storageName }}) and link them to this request</span>
      </v-tooltip>
    </header>

    <div class="gdv-card__body">
      <!-- uploads of this request that are still on their way (or failed before the file was saved) -->
      <ul v-if="shownIncoming.length" class="gdv-incoming no-print" data-test="incoming">
        <li v-for="j in shownIncoming" :key="j.id" class="gdv-incoming__row" :data-job="j.id" :data-status="j.status">
          <div class="d-flex align-center">
            <v-icon small :color="stat(j).color" class="mr-2">{{ stat(j).icon }}</v-icon>
            <div class="gdv-incoming__main">
              <div class="gdv-file__name" :title="j.file_name">{{ j.file_name }}</div>
              <div class="gdv-file__meta">
                <v-chip x-small label dark :color="stat(j).color" class="mr-2">{{ stat(j).text }}</v-chip>
                <span class="mr-2">{{ bytesText(j.size) }}</span>
                <v-icon x-small>mdi-arrow-right</v-icon> {{ destName(j.destination) }}
                <span v-if="j.created_by" class="ml-2"><v-icon x-small>mdi-account-outline</v-icon> {{ j.created_by }}</span>
              </div>
            </div>
            <local-task-controls :job="j" class="ml-2 flex-shrink-0" />
            <v-btn v-if="canRetry(j) && !hasLocal(j)" x-small outlined color="primary" class="ml-2 flex-shrink-0" data-test="incoming-retry" @click="openRetry(j)">
              <v-icon left x-small>mdi-refresh</v-icon> Retry
            </v-btn>
          </div>
          <v-progress-linear
            v-if="j.status !== 'failed'"
            :value="j.percent"
            :indeterminate="j.status === 'uploading' && !j.percent && !j.bytes_done"
            :color="stat(j).color"
            height="6"
            rounded
            class="mt-2"
          ></v-progress-linear>
          <div v-if="j.status === 'uploading'" class="gdv-file__meta mt-1">{{ j.percent }}% ({{ bytesText(j.bytes_done) }} of {{ bytesText(j.size) }})</div>
          <div v-else-if="j.status === 'waiting_network'" class="gdv-file__meta mt-1">Waiting for the internet. It is sent automatically when it is back.</div>
          <div v-if="j.last_error && j.status === 'failed'" class="red--text caption">{{ j.last_error }}</div>
          <div v-if="j.status === 'failed' && !canRetry(j)" class="caption grey--text text--darken-1">Open Upload / manage and upload the file again.</div>
        </li>
      </ul>

      <div v-if="results.length === 0 && dicomStudies.length === 0 && !shownIncoming.length" class="gdv-empty">
        <v-icon size="44" color="green lighten-3">mdi-file-search-outline</v-icon>
        <div class="gdv-empty__title">No results uploaded yet</div>
        <div class="caption grey--text text--darken-1">
          {{
            canManage
              ? "Use Upload / manage to add the scan files for this request."
              : "You will be notified when the results are ready."
          }}
        </div>
      </div>

      <ul v-else-if="results.length || dicomStudies.length" class="gdv-files">
        <li v-for="f in results" :key="f.id" class="gdv-file">
          <span class="gdv-file__icon" :style="{ color: icon(f).color }">
            <v-icon :color="icon(f).color">{{ icon(f).icon }}</v-icon>
          </span>
          <div class="gdv-file__main">
            <div class="gdv-file__name" :title="f.file_name">{{ f.file_name }}</div>
            <div class="gdv-file__meta">
              <v-chip x-small label class="mr-1" v-if="f.category">{{ f.category }}</v-chip>
              <span v-if="f.file_ext" class="text-uppercase mr-2">{{ f.file_ext }}</span>
              <span v-if="f.uploaded_by" class="mr-2">
                <v-icon x-small>mdi-account-outline</v-icon> {{ f.uploaded_by }}
              </span>
              <span v-if="f.uploaded_at">
                <v-icon x-small>mdi-clock-outline</v-icon> {{ fmt(f.uploaded_at) }}
              </span>
            </div>
            <div v-if="f.comment" class="gdv-file__comment">{{ f.comment }}</div>
            <!-- where the file is kept: always shown, one badge per place (extra copies say "Also on ...") -->
            <div v-if="f.locations && f.locations.length" class="gdv-file__where" data-test="file-where">
              <v-tooltip v-for="(l, i) in f.locations" :key="i" bottom>
                <template v-slot:activator="{ on, attrs }">
                  <v-chip
                    x-small
                    label
                    dark
                    :color="hex(l.type)"
                    class="gdv-place"
                    :data-place="l.type"
                    :data-primary="l.primary ? 1 : 0"
                    :data-copy="l.copy ? 1 : 0"
                    :href="l.copy && l.link ? l.link : undefined"
                    :target="l.copy && l.link ? '_blank' : undefined"
                    :rel="l.copy && l.link ? 'noopener' : undefined"
                    v-bind="attrs"
                    v-on="on"
                  >
                    <v-icon left x-small>{{ placeIcon(l.type) }}</v-icon>{{ l.primary ? l.label : "Also on " + l.label }}
                    <v-icon v-if="l.copy && l.link" right x-small>mdi-open-in-new</v-icon>
                  </v-chip>
                </template>
                <span>{{ placeTip(f, l) }}</span>
              </v-tooltip>
            </div>
            <div v-if="copyChip(f)" class="gdv-file__meta mt-1 no-print" data-test="copy-state">
              <v-chip x-small label dark :color="copyChip(f).color" class="mr-2">
                <v-icon left x-small>{{ copyChip(f).icon }}</v-icon>{{ copyChip(f).text }}
              </v-chip>
              <v-btn v-if="copyChip(f).retry && canManage" x-small outlined color="primary" class="mr-2" data-test="copy-retry" @click="copyToDrive(f, f.copy_job)">
                <v-icon left x-small>mdi-refresh</v-icon> Retry
              </v-btn>
            </div>
            <div v-if="copyChip(f) && copyChip(f).error" class="red--text caption no-print">{{ copyChip(f).error }}</div>
            <div v-if="canCopyDrive(f)" class="mt-1 no-print">
              <v-btn x-small outlined color="green darken-2" data-test="copy-to-drive" title="Your browser reads the file and sends a copy to Google Drive with your Google sign-in. The original stays where it is." @click="copyToDrive(f)">
                <v-icon left x-small>mdi-google-drive</v-icon> Copy to Google Drive
              </v-btn>
            </div>
            <div v-if="chip(f)" class="gdv-file__meta mt-1 no-print" data-test="file-state">
              <v-chip x-small label :color="chip(f).color" text-color="white" class="mr-2">
                <v-icon left x-small>{{ chip(f).icon }}</v-icon>{{ chip(f).text }}
              </v-chip>
              <v-btn v-if="chip(f).retry && canManage" x-small outlined color="primary" class="mr-2" @click="retryTransfer(f)">
                <v-icon left x-small>mdi-refresh</v-icon> Retry
              </v-btn>
              <v-menu v-if="canCopy(f)" offset-y>
                <template v-slot:activator="{ on, attrs }">
                  <v-btn x-small text color="green darken-2" v-bind="attrs" v-on="on" data-test="copy-menu" title="The clinic PC sends the file online by itself. Different from Copy to Google Drive, which your browser does.">
                    <v-icon left x-small>mdi-cloud-upload-outline</v-icon> {{ f.push_to_cloud ? "Change cloud copy" : "Copy to the cloud" }} (from this PC)
                  </v-btn>
                </template>
                <v-list dense>
                  <v-list-item v-for="o in copyChoices" :key="o.value" @click="copyTo(f, o.value)">
                    <v-list-item-title>{{ o.label }}</v-list-item-title>
                  </v-list-item>
                </v-list>
              </v-menu>
            </div>
            <div v-if="chip(f) && chip(f).error" class="red--text caption no-print">{{ chip(f).error }}</div>
          </div>
          <div class="gdv-file__actions no-print">
            <v-tooltip bottom>
              <template v-slot:activator="{ on, attrs }">
                <v-btn
                  small
                  depressed
                  color="green darken-2"
                  dark
                  :href="f.drive_link"
                  target="_blank"
                  rel="noopener"
                  v-bind="attrs"
                  v-on="on"
                >
                  <v-icon left small>mdi-open-in-new</v-icon>
                  <span class="d-none d-sm-inline">{{ onDrive(f) ? "Open in Google Drive" : "Open file" }}</span>
                  <span class="d-sm-none">Open</span>
                </v-btn>
              </template>
              <span>{{ onDrive(f) ? "Open in Google Drive" : "Open file" }}</span>
            </v-tooltip>
            <v-tooltip bottom>
              <template v-slot:activator="{ on, attrs }">
                <v-btn icon small :href="f.view_link" target="_blank" rel="noopener" aria-label="Preview" v-bind="attrs" v-on="on">
                  <v-icon small color="blue darken-1">mdi-eye-outline</v-icon>
                </v-btn>
              </template>
              <span>Preview</span>
            </v-tooltip>
            <v-tooltip bottom>
              <template v-slot:activator="{ on, attrs }">
                <v-btn
                  icon
                  small
                  :href="f.download_link"
                  target="_blank"
                  rel="noopener"
                  aria-label="Download"
                  v-bind="attrs"
                  v-on="on"
                >
                  <v-icon small color="green darken-2">mdi-cloud-download-outline</v-icon>
                </v-btn>
              </template>
              <span>Download</span>
            </v-tooltip>
            <v-tooltip bottom>
              <template v-slot:activator="{ on, attrs }">
                <v-btn icon small aria-label="Share file" v-bind="attrs" v-on="on" @click="share([f.id])">
                  <v-icon small color="green darken-2">mdi-share-variant-outline</v-icon>
                </v-btn>
              </template>
              <span>Share by email, WhatsApp or SMS</span>
            </v-tooltip>
            <template v-if="canManage">
              <v-tooltip bottom v-if="onDrive(f)">
                <template v-slot:activator="{ on, attrs }">
                  <v-btn icon small aria-label="Share with link" v-bind="attrs" v-on="on" @click="grant(f)">
                    <v-icon small>mdi-fingerprint</v-icon>
                  </v-btn>
                </template>
                <span>Allow anyone with the link to view</span>
              </v-tooltip>
              <v-tooltip bottom v-if="onDrive(f)">
                <template v-slot:activator="{ on, attrs }">
                  <v-btn icon small aria-label="Stop link sharing" v-bind="attrs" v-on="on" @click="revoke(f)">
                    <v-icon small color="orange darken-2">mdi-link-variant-off</v-icon>
                  </v-btn>
                </template>
                <span>Stop link sharing</span>
              </v-tooltip>
              <v-tooltip bottom>
                <template v-slot:activator="{ on, attrs }">
                  <v-btn icon small aria-label="Remove or delete this file" v-bind="attrs" v-on="on" @click="remove(f)">
                    <v-icon small color="red darken-1">mdi-delete-outline</v-icon>
                  </v-btn>
                </template>
                <span>Remove from this request, or delete the file for good</span>
              </v-tooltip>
            </template>
          </div>
        </li>
      </ul>

      <div v-if="dicomStudies.length" class="gdv-dicom mt-4 no-print">
        <div class="gdv-dicom__head">
          <v-icon small color="indigo darken-2" class="mr-1">mdi-image-multiple-outline</v-icon>
          <strong>DICOM studies</strong>
          <span class="caption grey--text text--darken-1 ml-2">Opens in the OHIF viewer</span>
        </div>
        <div v-for="s in dicomStudies" :key="s.study_uid" class="gdv-dicom__row">
          <div class="gdv-dicom__main">
            <div class="gdv-file__name">{{ s.description }}</div>
            <div class="gdv-file__meta">
              <v-chip x-small label class="mr-1" v-for="m in s.modalities" :key="m">{{ m }}</v-chip>
              {{ s.series_count }} series - {{ s.instance_count }} images
              <span v-if="s.size"> - {{ sizeText(s.size) }}</span>
            </div>
          </div>
          <v-btn small depressed color="indigo darken-2" dark :loading="openingUid === s.study_uid" :disabled="!viewerInstalled" @click="openViewer(s)">
            <v-icon left small>mdi-eye-outline</v-icon> View in OHIF
          </v-btn>
          <v-tooltip bottom v-if="canManage">
            <template v-slot:activator="{ on, attrs }">
              <v-btn icon small aria-label="Remove DICOM study" v-bind="attrs" v-on="on" @click="removeStudy(s)">
                <v-icon small color="red darken-1">mdi-delete-outline</v-icon>
              </v-btn>
            </template>
            <span>Remove from the viewer (the files are kept)</span>
          </v-tooltip>
        </div>
      </div>

      <div v-if="canManage && showAdmin" class="mt-4 no-print">
        <direct-uploader v-if="useDirect" :id="requestId" :storage="uploadStorage" @saved="saved" @tracking="tracking = $event" />
        <results-admin
          v-else
          ref="admin"
          :id="requestId"
          :rq-num="rqNum"
          @saved="saved"
          @copy-started="copyStarted"
          @state="driveState = $event"
        />
      </div>
    </div>
    <retry-upload-dialog v-model="retryOpen" :job="retryJob" @done="retriedDone" @changed="loadIncoming" />
    <share-dialog v-model="shareOpen" :request-id="requestId" :files="results" :initial="shareIds" />
  </section>
</template>

<script>
import ServicesConst from "@/services/ServicesConst";
import { dest, Uploads, apiStorage, destName, loadDestinations, STATUSES, bytes } from "@/services/uploads";
import RetryUploadDialog from "@/components/uploads/RetryUploadDialog.vue";
import LocalTaskControls from "@/components/uploads/LocalTaskControls.vue";
import { taskFor } from "@/services/uploadManager";
import { DESTINATIONS } from "@/services/uploads";
// the colour of each place (same as the destination chooser)
const HEX = { gdrive: "#2E7D32", server: "#1565C0", s3: "#E65100", clinic: "#00796B", onprem: "#00695C" };
import { fileIcon, formatDateTime, apiError } from "./viewModel";

export default {
  name: "ResultsPanel",
  components: {
    // loaded only for admins that open the upload tools (pulls in the Google API code)
    ResultsAdmin: () => import("./ResultsAdmin.vue"),
    DirectUploader: () => import("./DirectUploader.vue"),
    ShareDialog: () => import("./ShareDialog.vue"),
    RetryUploadDialog,
    LocalTaskControls,
  },
  props: {
    results: { type: Array, default: () => [] },
    canManage: { type: Boolean, default: false },
    requestId: { type: [Number, String], required: true },
    rqNum: { type: String, default: "" },
  },
  data() {
    return { dest, poll: null, showAdmin: false, driveState: "idle", storageDriver: "gdrive", dicomStudies: [], viewerInstalled: true, openingUid: null, shareOpen: false, shareIds: [], driveTools: false, pendingDrive: null, autoOpened: false, incoming: [], tracking: [], incomingTimer: null, retryOpen: false, retryJob: null };
  },
  watch: {
    // while a file is still being sent, keep its chip live (and stop polling when nothing is running)
    anyActive: {
      immediate: true,
      handler(on) {
        clearInterval(this.poll);
        this.poll = on ? setInterval(this.refreshTransfers, 4000) : null;
      },
    },
    // run the sharing change that was asked for before Google Drive was connected
    driveState(state) {
      const job = this.pendingDrive;
      if (state === "ready" && job) {
        this.pendingDrive = null;
        this.$nextTick(() => this.$refs.admin && this.$refs.admin[job.method](job.arg, job.extra));
      }
    },
  },
  computed: {
    // the box follows the "Save to" choice; before it is known, the server's default storage
    chosen() {
      if (!dest.loaded || !dest.saveMany.length) return this.storageDriver;
      // Google Drive has its own box (it also sends to the other ticked places); without it, the first of the others
      if (dest.saveMany.includes("gdrive") && dest.driveOk !== false) return "gdrive";
      return dest.saveMany.find((v) => v !== "gdrive") || "gdrive";
    },
    useDirect() {
      return this.chosen !== "gdrive" && !this.driveTools;
    },
    uploadStorage() {
      return dest.loaded && dest.saveMany.length ? apiStorage(this.chosen) : this.storageDriver;
    },
    storageName() {
      const names = { gdrive: "to Google Drive", s3: "to Amazon S3", server: "to the hosting server", onprem: "to the on-premises file server", clinic: "to the clinic file server" };
      return names[this.chosen] || "";
    },
    copyChoices() {
      return dest.copyOptions;
    },
    // what is on its way for this request, minus what the open upload box already shows by itself
    shownIncoming() {
      return this.incoming.filter((j) => !this.tracking.includes(j.id));
    },
    anyActive() {
      const live = ["queued", "waiting_network", "uploading"];
      return this.results.some((r) => (r.transfer && live.includes(r.transfer.status)) || (r.copy_job && live.includes(r.copy_job.status)));
    },
  },
  beforeDestroy() {
    clearInterval(this.poll);
    clearTimeout(this.incomingTimer);
    document.removeEventListener("visibilitychange", this.onVisible);
  },
  created() {
    this.loadDicom();
    if (this.canManage) {
      this.loadIncoming();
      document.addEventListener("visibilitychange", this.onVisible);
    }
    // which storage new uploads use (admins can switch it under Storage > Storage settings)
    if (this.canManage) {
      loadDestinations();
      ServicesConst.myApiClient
        .get("storage-settings")
        .then((res) => {
          this.storageDriver = res.data.driver || "gdrive";
        })
        .catch(() => {});
    }
  },
  methods: {
    // One chip per file for the state of its transfers (same words as the Upload monitor).
    chip(f) {
      const t = f.transfer;
      const where = t ? destName(t.destination) : "";
      if (t && t.status === "uploading") {
        return { color: "blue darken-1", icon: "mdi-cloud-upload-outline", text: "Uploading " + (t.kind === "push" ? "to " + where + " " : "") + t.percent + "%" };
      }
      if (t && t.status === "waiting_network") return { color: "orange darken-2", icon: "mdi-wifi-off", text: "Waiting for internet" + (t.kind === "push" ? " (to " + where + ")" : "") };
      if (t && t.status === "queued") return { color: "blue-grey", icon: "mdi-clock-outline", text: t.kind === "push" ? "Queued to copy to " + where : "Queued" };
      if (t && t.status === "failed") {
        return { color: "red darken-1", icon: "mdi-alert-circle-outline", text: "Failed - retry", retry: t.this_server, error: t.last_error };
      }
      if (t && t.kind === "push" && t.status === "completed") return { color: "green darken-1", icon: "mdi-cloud-check-outline", text: "Also on " + where };
      if (f.clinic_state === "pushed") return { color: "green darken-1", icon: "mdi-cloud-check-outline", text: "Also online" };
      if (f.clinic_state === "at_clinic") return { color: "blue-grey", icon: "mdi-home-map-marker", text: "Saved at the clinic, not online yet" };
      if (f.clinic_state === "local_only") return { color: "teal", icon: "mdi-nas", text: "Saved at clinic" };
      if (f.clinic_state === "waiting" || f.clinic_state === "failed") return { color: "orange darken-2", icon: "mdi-cloud-upload-outline", text: "Waiting to go online" };
      return null;
    },
    hex: (type) => HEX[type] || "#546E7A",
    placeIcon: (type) => (DESTINATIONS[type] || { icon: "mdi-folder-outline" }).icon,
    // what the badge means, and the folder (never an internal path)
    placeTip(f, l) {
      if (l.copy) return "A copy on " + l.label + ". The original stays where it is. Click to open it.";
      if (l.type === "clinic") return l.primary ? "Stored on the clinic file server (a PC at the branch)." : "The branch PC also keeps this file.";
      return "Stored on " + l.label + (f.folder_path ? ". Folder: " + f.folder_path : "");
    },
    // the state of a "Copy to Google Drive" that is on its way (or failed); nothing once the copy is recorded
    copyChip(f) {
      const j = f.copy_job;
      if (!j || (f.copies || []).some((c) => c.storage === "gdrive")) return null;
      const t = taskFor(j.id);
      let st = j.status;
      let pct = j.percent;
      let err = j.last_error;
      if (t) {
        st = { queued: "queued", uploading: "uploading", saving: "uploading", waiting: "waiting_network", paused: "waiting_network", failed: "failed", done: "completed", canceled: "canceled" }[t.state] || st;
        pct = t.state === "saving" ? 100 : t.percent;
        err = t.error || err;
      }
      if (st === "uploading") return { color: "blue darken-1", icon: "mdi-google-drive", text: "Copying to Google Drive " + pct + "%" };
      if (st === "queued") return { color: "blue-grey", icon: "mdi-clock-outline", text: "Waiting to copy to Google Drive" };
      if (st === "waiting_network") return { color: "orange darken-2", icon: "mdi-wifi-off", text: "Waiting for internet", retry: !t && j.this_server !== false, error: null };
      if (st === "failed" || st === "canceled") return { color: "red darken-1", icon: "mdi-alert-circle-outline", text: st === "failed" ? "Copy to Google Drive failed - retry" : "Copy canceled - retry", retry: !t || ["failed"].includes(t.state), error: err };
      return null;
    },
    canCopyDrive(f) {
      if (!this.canManage || !f.can_copy_to_drive) return false;
      const j = f.copy_job;
      if (j && ["queued", "waiting_network", "uploading", "failed"].includes(j.status)) return false;
      return !(j && taskFor(j.id));
    },
    copyToDrive(f, job) {
      this.driveAction("copyToDrive", f, job || null);
    },
    // a file on this clinic PC that is not online yet can be copied to a cloud storage of your choice
    canCopy(f) {
      return this.canManage && dest.clinic && f.clinic_state && f.clinic_state !== "pushed" && f.clinic_state !== "at_clinic" && !(f.transfer && f.transfer.status === "uploading");
    },
    copyTo(f, target) {
      ServicesConst.myApiClient
        .put("clinic-files/" + f.id + "/push", { target }, { localLoading: true, silent: true })
        .then(() => this.$emit("refresh"))
        .catch((err) => this.$toasted.error(apiError(err), { position: "top-center" }).goAway(4000));
    },
    retryTransfer(f) {
      Uploads.retry(f.transfer.id)
        .then(() => this.$emit("refresh"))
        .catch((err) => this.$toasted.error(apiError(err), { position: "top-center" }).goAway(4000));
    },
    stat(j) {
      return STATUSES[j.status] || STATUSES.queued;
    },
    destName,
    bytesText: bytes,
    // Uploads of this request that have not been saved as a file yet: running now, waiting for the internet, or failed
    // (recent ones). Fast while something runs, slow otherwise, so a page opened mid-upload shows the live progress.
    loadIncoming() {
      clearTimeout(this.incomingTimer);
      if (!this.canManage) return Promise.resolve();
      const before = this.incoming;
      return Uploads.list({ request: this.requestId, kind: "upload", per_page: 50 })
        .then((res) => {
          const since = Date.now() - 3 * 86400000;
          const active = ["queued", "waiting_network", "uploading"];
          const list = (res.data || []).filter((j) => active.includes(j.status) || (j.status === "failed" && !j.scan_result_id && new Date(j.created_at).getTime() > since));
          // an upload that was running and is now completed has just become a file: reload the list
          const done = (res.data || []).some((j) => j.status === "completed" && before.some((b) => b.id === j.id && active.includes(b.status)));
          this.incoming = list;
          if (done) this.$emit("refresh");
        })
        .catch(() => {})
        .then(() => {
          const live = this.incoming.some((j) => ["queued", "waiting_network", "uploading"].includes(j.status));
          this.incomingTimer = setTimeout(this.loadIncoming, live || this.tracking.length ? 3000 : 12000);
        });
    },
    onVisible() {
      if (!document.hidden) this.loadIncoming();
    },
    hasLocal(j) {
      return !!taskFor(j.id);
    },
    canRetry(j) {
      return this.canManage && j.kind === "upload" && j.destination !== "gdrive" && ["failed", "canceled", "waiting_network"].includes(j.status) && j.this_server !== false;
    },
    openRetry(j) {
      this.retryJob = j;
      this.retryOpen = true;
    },
    retriedDone() {
      this.saved();
      this.loadIncoming();
    },
    // live numbers for the files still being sent; when one finishes the whole list is reloaded
    refreshTransfers() {
      if (document.hidden) return;
      Uploads.list({ request: this.requestId, per_page: 100 })
        .then((res) => {
          let ended = false;
          (res.data || []).forEach((j) => {
            const f = this.results.find((r) => r.id === j.scan_result_id);
            if (f && f.copy_job && f.copy_job.id === j.id) {
              if (f.copy_job.status !== j.status && ["completed", "failed", "canceled"].includes(j.status)) ended = true;
              this.$set(f, "copy_job", { ...f.copy_job, status: j.status, percent: j.percent, last_error: j.last_error, attempts: j.attempts });
              return;
            }
            if (!f || !f.transfer || f.transfer.id !== j.id) return;
            if (f.transfer.status !== j.status && ["completed", "failed", "canceled"].includes(j.status)) ended = true;
            this.$set(f, "transfer", { ...f.transfer, status: j.status, percent: j.percent, last_error: j.last_error, attempts: j.attempts });
          });
          if (ended) this.$emit("refresh");
        })
        .catch(() => {});
    },
    onDrive(f) {
      return !f.storage || f.storage === "gdrive";
    },
    // the copy is with the upload engine now: show it on the row, and close the Google box if only the copy opened it
    copyStarted() {
      if (this.autoOpened) {
        this.autoOpened = false;
        this.showAdmin = false;
      }
      this.$emit("refresh");
    },
    saved() {
      this.loadDicom();
      this.$emit("refresh");
    },
    loadDicom() {
      ServicesConst.myApiClient
        .get("dicom/studies", { params: { request_id: this.requestId } })
        .then((res) => {
          this.dicomStudies = res.data.studies || [];
          this.viewerInstalled = res.data.viewer_installed !== false;
        })
        .catch(() => {});
    },
    sizeText(b) {
      return b > 1048576 ? (b / 1048576).toFixed(1) + " MB" : Math.max(1, Math.round(b / 1024)) + " KB";
    },
    openViewer(s) {
      this.openingUid = s.study_uid;
      ServicesConst.myApiClient
        .get("dicom/viewer-url", { params: { request_id: this.requestId, study_uid: s.study_uid } })
        .then((res) => {
          window.open(res.data.url, "_blank", "noopener");
        })
        .catch((err) => {
          this.$toasted.error(apiError(err), { position: "top-center" }).goAway(4000);
        })
        .finally(() => {
          this.openingUid = null;
        });
    },
    removeStudy(s) {
      this.$swal
        .fire({
          title: "Remove this study from the viewer?",
          text: "The DICOM files stay in storage; they just stop being listed for viewing.",
          icon: "warning",
          showCancelButton: true,
          confirmButtonText: "Remove",
          confirmButtonColor: "#d33",
        })
        .then((r) => {
          if (!r.isConfirmed) return null;
          return ServicesConst.myApiClient
            .delete("dicom/studies", { data: { request_id: this.requestId, study_uid: s.study_uid } })
            .then(() => this.loadDicom())
            .catch((err) => this.$toasted.error(apiError(err), { position: "top-center" }).goAway(4000));
        });
    },
    icon(f) {
      return fileIcon(f.file_ext);
    },
    fmt(v) {
      return formatDateTime(v);
    },
    share(ids) {
      this.shareIds = ids;
      this.shareOpen = true;
    },
    grant(f) {
      this.driveAction("GivePermission_Gdrive", f.file_id);
    },
    revoke(f) {
      this.driveAction("removePermission_Gdrive", f.file_id);
    },
    driveAction(method, arg, extra) {
      if (this.driveState === "ready" && this.$refs.admin) {
        this.$refs.admin[method](arg, extra);
        return;
      }
      this.pendingDrive = { method, arg, extra };
      this.autoOpened = !this.showAdmin;
      this.driveTools = true;
      this.showAdmin = true;
      this.$toasted.show(method === "copyToDrive" ? "Sign in to Google Drive below if asked; the copy starts right after." : "Connect Google Drive below; the change is applied right after.", { position: "top-center" }).goAway(5000);
    },
    // where the stored file lives, in words
    whereIs(f) {
      const names = { gdrive: "Google Drive", s3: "Amazon S3", server: dest.clinic ? "the clinic file server" : "the hosting server", onprem: "the on-premises file server", clinic: "the clinic file server" };
      return names[f.storage || "gdrive"] || "its storage";
    },
    esc: (t) => String(t == null ? "" : t).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c])),
    // Google Drive files are erased by this browser (the server has no Drive access): needs the Drive box connected
    async eraseFromDrive(f) {
      if (this.driveState === "ready" && this.$refs.admin) {
        try {
          await this.$refs.admin.deleteDriveFile(f.file_id);
          return true;
        } catch (e) {
          this.$toasted.error((e && e.message) || "Google Drive did not delete the file.", { position: "top-center" }).goAway(5000);
          return false;
        }
      }
      this.driveTools = true;
      this.showAdmin = true;
      this.$toasted.show("Connect Google Drive below, then press the delete button again.", { position: "top-center" }).goAway(6000);
      return false;
    },
    // First choice: take the file off the request (the stored file stays). Optionally also erase it for good from where it is stored.
    async remove(f) {
      const where = this.whereIs(f);
      const driveCopies = (f.copies || []).filter((c) => c.storage === "gdrive");
      const copyNote = driveCopies.length
        ? "<div style=\"margin-top:8px;font-size:13px;color:#b26a00\">This file also has a copy on <b>Google Drive</b>. That copy is <b>not</b> deleted from Drive. " + driveCopies.map((c) => "<a style=\"color:#1565c0;text-decoration:underline\" href=\"" + this.esc(c.link) + "\" target=\"_blank\" rel=\"noopener\">Open the Drive copy</a>").join(" ") + "</div>"
        : "";
      const online = f.pushed_at ? "<div style=\"margin-top:8px;font-size:13px;color:#b26a00\">A copy of this file was also sent online. That copy is not touched here; delete it from the online site.</div>" : "";
      const r1 = await this.$swal.fire({
        title: "Remove this file from the request?",
        html: "<div>" + this.esc(f.file_name) + " will no longer be listed here. The stored file is kept.</div><div style=\"margin-top:8px;font-size:13px;color:#666\">Stored on <b>" + this.esc(where) + "</b>.</div>" + online + copyNote,
        icon: "warning",
        input: "checkbox",
        inputValue: 0,
        inputPlaceholder: "Also delete the stored file from " + where + " permanently",
        showCancelButton: true,
        confirmButtonText: "Remove",
        confirmButtonColor: "#d33",
        onOpen: () => {
          // ticking the box changes what the button does, so it says so
          const box = this.$swal.getInput();
          if (box) box.addEventListener("change", () => (this.$swal.getConfirmButton().textContent = box.checked ? "Next" : "Remove"));
        },
      });
      if (!r1.isConfirmed) return;
      const permanent = !!r1.value;
      if (permanent) {
        const r2 = await this.$swal.fire({
          title: "Delete for good?",
          html: "<b>" + this.esc(f.file_name) + "</b> will be erased from <b>" + this.esc(where) + "</b> and removed from the system.<div style=\"margin-top:8px;color:#c62828\">This cannot be undone. The file cannot be recovered.</div>" + copyNote,
          icon: "error",
          showCancelButton: true,
          focusCancel: true,
          confirmButtonText: "Delete for good",
          confirmButtonColor: "#c62828",
        });
        if (!r2.isConfirmed) return;
      }
      try {
        if (!permanent) {
          const res = await this.$store.dispatch("scanResult/delRequestFile", f.id);
          this.$toasted.success((res && res.message) || "File removed", { position: "top-center" }).goAway(3000);
        } else {
          const drive = !f.storage || f.storage === "gdrive";
          if (drive && !(await this.eraseFromDrive(f))) return;
          const res = await ServicesConst.myApiClient.post("results/" + f.id + "/delete", { permanent: true, drive_deleted: drive || undefined });
          this.$toasted.success(res.data.message || "File deleted for good", { position: "top-center" }).goAway(4000);
        }
        this.$emit("refresh");
      } catch (err) {
        this.$toasted.error(apiError(err), { position: "top-center" }).goAway(5000);
      }
    },
  },
};
</script>

<style>
.gdv-incoming {
  list-style: none;
  margin: 0 0 12px;
  padding: 0;
}
.gdv-incoming__row {
  border: 1px solid rgba(46, 125, 50, 0.25);
  background: rgba(232, 245, 233, 0.5);
  border-radius: 10px;
  padding: 10px 12px;
  margin-bottom: 8px;
}
.gdv-incoming__row[data-status="failed"] {
  border-color: rgba(198, 40, 40, 0.3);
  background: rgba(255, 235, 238, 0.5);
}
.gdv-incoming__main {
  min-width: 0;
  flex: 1 1 auto;
}
.gdv-files {
  list-style: none;
  margin: 0;
  padding: 0;
}
.gdv-file {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 0;
  border-bottom: 1px solid #eceff1;
}
.gdv-file:last-child {
  border-bottom: 0;
}
.gdv-dicom {
  border: 1px solid #c5cae9;
  background: #f5f6ff;
  border-radius: 10px;
  padding: 10px 12px;
}
.gdv-dicom__head {
  display: flex;
  align-items: center;
  margin-bottom: 6px;
}
.gdv-dicom__row {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 6px 0;
}
.gdv-dicom__main {
  flex: 1 1 auto;
  min-width: 0;
}
.gdv-file__icon {
  flex: none;
  width: 40px;
  height: 40px;
  border-radius: 10px;
  background: #f5f7f6;
  display: flex;
  align-items: center;
  justify-content: center;
}
.gdv-file__main {
  flex: 1 1 0;
  min-width: 0;
}
.gdv-file__where {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  margin-top: 4px;
}
.gdv-file__where .gdv-place {
  margin: 0;
  max-width: 100%;
}
.gdv-file__name {
  font-weight: 600;
  font-size: 14px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.gdv-file__meta > span {
  white-space: nowrap;
}
.gdv-file__meta {
  font-size: 12px;
  color: #607d8b;
  margin-top: 2px;
}
.gdv-file__comment {
  font-size: 12px;
  color: #455a64;
  background: #f5f7f6;
  border-radius: 6px;
  padding: 3px 8px;
  margin-top: 4px;
  display: inline-block;
}
.gdv-file__actions {
  flex: none;
  display: flex;
  align-items: center;
  gap: 2px;
}
@media (max-width: 599px) {
  .gdv-file {
    flex-wrap: wrap;
    gap: 8px 12px;
  }
  /* the name gets the whole width beside the icon; the buttons wrap on their own line below */
  .gdv-file__main {
    flex: 1 1 calc(100% - 52px);
  }
  .gdv-file__actions {
    flex: 1 1 100%;
    flex-wrap: wrap;
    justify-content: flex-end;
    min-width: 0;
  }
}
</style>
