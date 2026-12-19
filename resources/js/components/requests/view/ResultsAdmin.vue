<template>
  <v-card outlined class="gdv-admin rounded-lg">
    <v-card-title class="subtitle-1 font-weight-medium py-2">
      <v-icon left color="green darken-2">mdi-google-drive</v-icon>
      Manage results on Google Drive
      <v-spacer></v-spacer>
      <v-chip small label :color="stateChip.color" text-color="white">
        <v-icon left x-small>{{ stateChip.icon }}</v-icon>
        {{ stateChip.text }}
      </v-chip>
    </v-card-title>
    <v-divider></v-divider>

    <v-card-text>
      <upload-destinations :disabled="driveBusy" class="mb-1" />
      <!-- Not connected / unavailable states -->
      <div v-if="driveState === 'connecting'" class="d-flex align-center">
        <v-progress-circular indeterminate size="22" width="3" color="green" class="mr-3"></v-progress-circular>
        Connecting to Google Drive...
      </div>

      <v-alert
        v-else-if="driveState === 'unavailable'"
        type="info"
        text
        dense
        border="left"
        class="mb-0"
      >
        <div class="font-weight-medium">Google Drive is not available right now.</div>
        <div class="caption">
          Google sign-in could not be started on this address (the domain may not be authorised, or the
          connection to Google is blocked). Results that were already saved are still listed above. You can
          upload files to Drive from another address and link them here.
        </div>
        <v-btn small text color="green darken-2" class="mt-2 ml-n2" @click="connectDrive">
          <v-icon left small>mdi-refresh</v-icon> Try again
        </v-btn>
      </v-alert>

      <div v-else-if="driveState === 'signin'" class="text-center py-4">
        <v-icon size="40" color="green lighten-2">mdi-google-drive</v-icon>
        <div class="my-2">Sign in with Google to upload and link result files.</div>
        <v-btn color="green darken-2" dark depressed @click="signIn">
          <v-icon left>mdi-login-variant</v-icon> Sign in to Google Drive
        </v-btn>
      </div>

      <div v-else-if="driveState === 'ready'">
        <v-tabs v-model="tab" color="green darken-2" grow>
          <v-tab>
            <v-icon left small>mdi-folder-open</v-icon> Folder and files
          </v-tab>
          <v-tab @click="addFiles = true">
            <v-icon left small>mdi-cloud-upload</v-icon> Upload
          </v-tab>
        </v-tabs>

        <v-tabs-items v-model="tab" class="pt-3">
          <v-tab-item>
            <div class="d-flex flex-wrap align-center mb-2" style="gap: 8px">
              <v-text-field
                v-model="newFolderName"
                label="Folder name"
                color="green"
                hide-details
                dense
                outlined
                class="flex-grow-1"
                style="min-width: 160px"
              ></v-text-field>
              <v-btn small outlined color="indigo" @click="searchItem">
                <v-icon left small>mdi-magnify</v-icon> Search
              </v-btn>
              <v-btn small outlined color="green" @click="btnAddFolder">
                <v-icon left small>mdi-folder-plus</v-icon> Create folder
              </v-btn>
            </div>

            <v-row v-if="FOLDER_ARRAY.length > 0" dense>
              <v-col cols="12" md="5">
                <v-subheader class="px-0">Folders found</v-subheader>
                <v-list dense nav class="gdv-admin__scroll">
                  <v-list-item
                    v-for="folder in FOLDER_ARRAY"
                    :key="folder.id"
                    :class="{ 'green lighten-5': FOLDER_ID === folder.id }"
                    @click="pickFolder(folder)"
                  >
                    <v-list-item-icon class="mr-2">
                      <v-icon color="amber">mdi-folder-open</v-icon>
                    </v-list-item-icon>
                    <v-list-item-content>
                      <v-list-item-title class="success--text" v-text="folder.title"></v-list-item-title>
                    </v-list-item-content>
                  </v-list-item>
                </v-list>
              </v-col>
              <v-col cols="12" md="7">
                <v-select
                  v-model="fileCateg"
                  :items="fileCategItems"
                  label="File category"
                  item-text="categ_name"
                  return-object
                  dense
                  outlined
                  hide-details
                  class="mb-2"
                ></v-select>
                <v-text-field
                  v-model="saveComment"
                  label="Comment (optional)"
                  dense
                  outlined
                  hide-details
                  color="green"
                  class="mb-2"
                ></v-text-field>
                <div v-if="RequestFiles.length === 0" class="caption grey--text">
                  Choose a folder, then press "Check files".
                </div>
                <div v-for="(file, index) in RequestFiles" :key="index" class="d-flex align-center">
                  <v-checkbox
                    v-model="selectedRequestFiles"
                    :value="{ id: file.id, name: file.title }"
                    dense
                    hide-details
                    class="mt-0 pt-0 flex-grow-1"
                  >
                    <template v-slot:label>
                      <span class="d-inline-flex align-center">
                        <v-icon small :color="iconOf(file).color" class="mr-1">{{ iconOf(file).icon }}</v-icon>
                        <span class="gdv-admin__fname">{{ file.title }}</span>
                      </span>
                    </template>
                  </v-checkbox>
                  <a :href="'https://drive.google.com/uc?id=' + file.id + '&export=download'" target="_blank" rel="noopener" title="Download">
                    <v-icon small color="green">mdi-cloud-download</v-icon>
                  </a>
                  <a
                    class="ml-2"
                    :href="'https://drive.google.com/file/d/' + file.id + '/preview?usp=drivesdk'"
                    target="_blank"
                    rel="noopener"
                    title="Preview"
                  >
                    <v-icon small color="blue">mdi-eye</v-icon>
                  </a>
                </div>
              </v-col>
            </v-row>
            <div v-else class="caption grey--text mb-2">
              There is no folder for this request in Google Drive yet. It is created automatically with your first upload (see the Upload tab).
            </div>

            <div class="d-flex flex-wrap mt-2" style="gap: 8px">
              <v-btn small outlined color="green" @click="handleGetFiles(FOLDER_ID)">
                <v-icon left small>mdi-file-search</v-icon> Check files
              </v-btn>
              <v-btn small color="green darken-2" dark depressed :disabled="selectedRequestFiles.length === 0" @click="saveFiles">
                <v-icon left small>mdi-file-cloud</v-icon> Save selected to this request
              </v-btn>
              <v-btn small outlined color="indigo" :loading="dicomBusy" :disabled="selectedRequestFiles.length === 0" @click="saveAsDicom">
                <v-icon left small>mdi-image-multiple-outline</v-icon> Save as DICOM study (viewer)
              </v-btn>
            </div>
          </v-tab-item>

          <v-tab-item>
            <v-alert dense text border="left" :type="folderState === 'error' ? 'warning' : 'info'" class="mb-3 caption" data-test="drive-folder-note">
              <template v-if="folderState === 'looking'">Looking for this request's folder in Google Drive...</template>
              <template v-else-if="folderState === 'error'">Could not check Drive for this request's folder ({{ folderError }}). The upload will try again.</template>
              <template v-else-if="reqFolder">Files go to <b>My Drive &rsaquo; {{ reqFolder.base }} &rsaquo; {{ reqFolder.name }}</b><span v-if="reqFolder.created"> (just created)</span>.</template>
              <template v-else>Files go to <b>My Drive &rsaquo; Gamma-Dental &rsaquo; {{ rqNum || "this request" }}</b>. The folder is created automatically if it does not exist yet.</template>
            </v-alert>
            <v-select
              v-model="fileCateg"
              :items="fileCategItems"
              label="File category"
              item-text="categ_name"
              return-object
              dense
              outlined
              hide-details
              class="mb-3"
            ></v-select>
            <v-text-field v-model="saveComment" label="Comment (optional)" maxlength="100" dense outlined hide-details color="green" class="mb-3"></v-text-field>
            <v-file-input
              v-if="addFiles"
              v-model="files"
              color="light-green accent-4"
              counter
              clearable
              dense
              outlined
              label="Add files"
              multiple
              placeholder="Select your files"
              prepend-icon="mdi-paperclip"
              :show-size="1000"
            >
              <template v-slot:selection="{ index, text }">
                <v-chip v-if="index < 3" color="green accent-4" dark label small>{{ text }}</v-chip>
                <span v-else-if="index === 3" class="overline grey--text text--darken-3 mx-2">
                  +{{ files.length - 3 }} file(s)
                </span>
              </template>
            </v-file-input>
            <upload-items v-if="items.length" :items="items" :busy="driveBusy" @retry="retryDrive" @cancel="cancelDrive" />
            <upload-items v-if="extra.length" :items="extra" :busy="false" />
            <v-alert v-if="driveError" type="error" text dense class="mb-3">{{ driveError }}</v-alert>
            <div class="d-flex justify-end">
              <v-btn depressed dark color="blue-grey" :loading="driveBusy" :disabled="!files || files.length == 0 || !dest.online" data-test="drive-upload-btn" @click="driveUpload">
                Upload <v-icon right>mdi-cloud-upload</v-icon>
              </v-btn>
            </div>
          </v-tab-item>
        </v-tabs-items>
      </div>
    </v-card-text>

    <v-card-text class="pt-0" v-if="errorMessage || statusMessage || showUploadProgress">
      <v-alert v-if="errorMessage" v-model="errorMessage" dismissible border="top" dense text type="error" class="mb-2">
        {{ errorMessageTxt }}
      </v-alert>
      <v-alert v-if="statusMessage" v-model="statusMessage" dismissible dense text type="info" class="mb-2">
        {{ statusMessageTxt }}
      </v-alert>
      <v-alert
        v-model="showUploadProgress"
        dismissible
        color="cyan"
        border="left"
        elevation="2"
        colored-border
        icon="mdi-cloud-upload"
        class="mb-0"
      >
        <v-progress-linear color="light-green darken-4" height="10" :value="percentageValue" striped></v-progress-linear>
        <span>{{ uploadPercentageTxt }}</span>
      </v-alert>
    </v-card-text>
  </v-card>
</template>

<script>
// Google Drive result management for admins. The Drive logic is the one that
// used to live in pages/admin/requests/_id/index.vue (same mixin, same
// methods); only the presentation changed and every call is guarded so a
// blocked / unauthorised Google sign-in degrades to a friendly message.
import gapiMixins from "@/mixins/gapiMixins.js";
import ServicesConst from "@/services/ServicesConst";
import UploadDestinations from "@/components/uploads/UploadDestinations.vue";
import UploadItems from "@/components/uploads/UploadItems.vue";
import { dest, Uploads, isNetworkError, reportLater, apiStorage, DESTINATIONS, applyDefaults, syncPrimary } from "@/services/uploads";
import { createTask, enqueue } from "@/services/uploadManager";
import { fileIcon } from "./viewModel";

export default {
  name: "ResultsAdmin",
  components: { UploadDestinations, UploadItems },
  mixins: [gapiMixins],
  props: {
    id: { type: [Number, String], required: true },
    rqNum: { type: String, default: "" },
  },
  data() {
    return {
      dest,
      items: [],
      extra: [], // transfers to the other ticked places (they run at the same time as the Drive upload)
      driveBusy: false,
      driveError: "",
      driveSeq: 0,
      driveState: "idle", // idle | connecting | signin | ready | unavailable
      tab: 1, // opens on "Upload": the request folder is found or created for you
      reqFolder: null, // { id, name, base, created } once the request's Drive folder is known
      folderState: "idle", // idle | looking | found | missing | error
      folderError: "",
      fileCateg: { categ_name: "General", id: 1 },
      fileCategItems: [],
      selectedRequestFiles: [],
      dicomBusy: false,
      saveComment: "",
      FOLDER_ID: (window.GDS && window.GDS.driveFolderId) || (process.env.MIX_GDRIVE_FOLDER_ID ?? "root"),
      baseFolderCache: null,
      pollTimer: null,
    };
  },
  computed: {
    stateChip() {
      const map = {
        idle: { color: "grey", icon: "mdi-cloud-off-outline", text: "Not connected" },
        connecting: { color: "orange darken-1", icon: "mdi-cloud-sync-outline", text: "Connecting" },
        signin: { color: "blue-grey", icon: "mdi-account-key-outline", text: "Sign-in needed" },
        ready: { color: "green darken-2", icon: "mdi-cloud-check-outline", text: "Connected" },
        unavailable: { color: "grey darken-1", icon: "mdi-cloud-off-outline", text: "Unavailable" },
      };
      return map[this.driveState] || map.idle;
    },
  },
  watch: {
    driveState(v) {
      this.$emit("state", v);
      // tell the selector whether Google can be reached from this browser (it then picks the next best place by itself)
      if (v === "unavailable") {
        dest.driveOk = false;
        applyDefaults();
        syncPrimary();
      } else if (v === "ready" || v === "signin") dest.driveOk = true;
      if (v === "ready") this.autoFolder();
    },
  },
  created() {
    this.newFolderName = this.rqNum || null;
    this.addFiles = true;
    this.getScanCateg();
  },
  mounted() {
    this.connectDrive();
  },
  beforeDestroy() {
    if (this.pollTimer) clearInterval(this.pollTimer);
  },
  methods: {
    iconOf(file) {
      return fileIcon(file.fileExtension);
    },
    startSearch() {},
    afterGetFiles() {},

    /* ---- connection (guarded wrapper around the original gapi flow) ---- */
    connectDrive() {
      if (this.pollTimer) clearInterval(this.pollTimer);
      this.driveState = "connecting";
      try {
        if (typeof gapi === "undefined" || !gapi || !gapi.load) {
          throw new Error("Google API not loaded");
        }
        this.access_token = null;
        this.notSignedIn = false;
        this.handleClientLoad();
      } catch (e) {
        console.log(e);
        this.driveState = "unavailable";
        return;
      }
      const started = Date.now();
      this.pollTimer = setInterval(() => {
        if (this.access_token) {
          clearInterval(this.pollTimer);
          this.driveState = "ready";
          this.startGdrive();
        } else if (this.notSignedIn) {
          clearInterval(this.pollTimer);
          this.driveState = "signin";
        } else if (Date.now() - started > 12000) {
          clearInterval(this.pollTimer);
          this.driveState = "unavailable";
        }
      }, 400);
    },
    async signIn() {
      try {
        await this.handleAuthClick();
        this.connectDrive();
      } catch (e) {
        console.log(e);
        this.driveState = "unavailable";
        this.showErrorMessage(
          "Google sign-in was blocked or cancelled. Allow pop-ups for this site and try again.",
          6000
        );
      }
    },
    pickFolder(folder) {
      this.FOLDER_ID = folder.id;
      this.handleGetFiles(folder.id);
    },

    /* ---- uploads to Google Drive: one job per file in the Upload monitor, Retry after a failure ---- */
    async driveUpload() {
      const list = Array.from(this.files || []);
      if (!list.length || this.driveBusy) return;
      this.driveError = "";
      this.driveBusy = true;
      await this.sendToOthers(list); // the other ticked places start right away (or wait by themselves if they are offline)
      let jobs = [];
      try {
        // the request's own folder inside Gamma-Dental: used if it exists, created if not. Nothing is sent to the wrong place.
        const folder = await this.resolveRequestFolder(true);
        if (folder.created) this.folderState = "found";
      } catch (e) {
        this.driveBusy = false;
        this.driveError = "Could not prepare the Drive folder for this request: " + ((e && e.message) || "unknown problem") + " Nothing was uploaded.";
        return;
      }
      try {
        jobs = await Uploads.create(this.id, "gdrive", list);
      } catch (e) {
        this.driveBusy = false;
        this.driveError = isNetworkError(e) ? "Cannot reach the server. Check the connection and try again." : (e.response && e.response.data && e.response.data.message) || "Could not start the upload.";
        return;
      }
      this.items = list.map((f, i) => ({ uid: ++this.driveSeq, file: f, name: f.name, size: f.size, state: "queued", percent: 0, error: "", job: jobs[i] || null, worker: null, abort: null, lastReport: 0, canceled: false, after: "" }));
      this.files = [];
      for (const it of this.items) {
        if (!it.canceled) await this.driveRun(it);
      }
      this.driveBusy = false;
    },
    // every ticked place except Drive: one transfer per file and place, run by the upload engine
    async sendToOthers(list) {
      const places = dest.saveMany.filter((v) => v !== "gdrive");
      this.extra = [];
      for (const place of places) {
        try {
          const jobs = await Uploads.create(this.id, place, list);
          const label = (DESTINATIONS[place] || { label: place }).label;
          list.forEach((f, i) => {
            const t = createTask({
              job: jobs[i] || null,
              requestId: this.id,
              storage: apiStorage(place),
              file: f,
              categ: this.fileCateg,
              comment: this.saveComment,
              label,
              after: "saved to " + label,
              onDone: () => this.$emit("saved"),
            });
            this.extra.push(t);
            enqueue(t);
          });
        } catch (e) {
          this.driveError = ((DESTINATIONS[place] || { label: place }).label + ": " + ((e.response && e.response.data && e.response.data.message) || "could not start the upload.") + " ") + this.driveError;
        }
      }
    },
    driveToken() {
      return gapi.auth2.getAuthInstance().currentUser.get().getAuthResponse().access_token;
    },
    async driveRun(it) {
      it.state = "uploading";
      it.percent = 0;
      it.error = "";
      it.canceled = false;
      if (it.job) Uploads.report(it.job.id, { status: "uploading" }).catch(() => {});
      try {
        try {
          // a long session may hold an expired Google token: ask for a fresh one first
          await gapi.auth2.getAuthInstance().currentUser.get().reloadAuthResponse();
        } catch (e) {
          /* keep the token we have */
        }
        const response = await this.driveSend(it);
        it.state = "saving";
        it.percent = 100;
        if (it.job) await Uploads.report(it.job.id, { status: "completed", remote_ref: response && response.id }).catch(() => {});
        await this.attachUploaded(it, response);
        it.state = "done";
      } catch (e) {
        if (it.canceled) {
          it.state = "canceled";
          return;
        }
        it.state = "failed";
        it.error = (e && e.message) || "The upload to Google Drive failed.";
        if (it.job) reportLater(it.job.id, { status: "failed", error: it.error });
      }
    },
    // link the new Drive file to this request right away (the server ignores a file that is already linked)
    async attachUploaded(it, r) {
      const where = this.reqFolder ? this.reqFolder.base + " > " + this.reqFolder.name : "Google Drive";
      try {
        await this.$store.dispatch("scanResult/saveRequestFile", {
          requestFiles: [{ id: r.id, name: it.name }],
          request_id: this.id,
          file_categ: this.fileCateg,
          folder_id: this.FOLDER_ID,
          comment: this.saveComment || "",
        });
        it.after = "uploaded to " + where + " and saved to this request.";
        this.$emit("saved");
      } catch (e) {
        it.after = "uploaded to " + where + ", but it is not linked to this request yet. Open Folder and files, press Check files, then Save selected.";
      }
    },
    // one worker per file: resolves with Drive's answer, rejects with a readable message
    driveSend(it) {
      return new Promise((resolve, reject) => {
        let worker;
        try {
          worker = new Worker("/drive/uploadworker.js");
        } catch (e) {
          reject(new Error("This browser could not start the upload."));
          return;
        }
        it.worker = worker;
        const finish = (fn, v) => {
          worker.terminate();
          it.worker = null;
          it.abort = null;
          fn(v);
        };
        it.abort = () => finish(reject, new Error("Canceled"));
        worker.onmessage = (ev) => {
          const m = ev.data || {};
          if (m.message === "onProgress") {
            this.driveBytes(it, m.bytes || 0);
          } else if (m.message === "onComplete") {
            let r = {};
            try {
              r = JSON.parse(m.response);
            } catch (e) {}
            if (r.error || !r.id) finish(reject, new Error((r.error && r.error.message) || "Google Drive did not confirm the upload."));
            else finish(resolve, r);
          } else if (m.message === "onError") {
            let r = {};
            try {
              r = JSON.parse(m.response);
            } catch (e) {}
            finish(reject, new Error((r.error && r.error.message) || "Google Drive refused the upload."));
          }
        };
        worker.onerror = () => finish(reject, new Error("The upload stopped unexpectedly. Press Retry."));
        let token;
        try {
          token = this.driveToken();
        } catch (e) {
          finish(reject, new Error("Sign in to Google Drive again, then press Retry."));
          return;
        }
        worker.postMessage({
          files: [it.file],
          metadata: { description: "File Upload", parents: [{ kind: "drive#file", id: this.FOLDER_ID }] },
          token,
        });
      });
    },
    driveBytes(it, loaded) {
      it.percent = Math.min(99, Math.round((loaded / (it.size || 1)) * 100));
      const now = Date.now();
      if (!it.job || now - it.lastReport < 1500) return;
      it.lastReport = now;
      Uploads.progress(it.job.id, loaded)
        .then((r) => {
          if (r && r.cancel && it.abort) {
            it.canceled = true;
            it.abort();
          }
        })
        .catch(() => {});
    },
    cancelDrive(it) {
      it.canceled = true;
      if (it.job) Uploads.cancel(it.job.id).catch(() => {});
      if (it.abort) it.abort();
      it.state = "canceled";
    },
    async retryDrive(it) {
      if (this.driveBusy) return;
      this.driveBusy = true;
      this.driveError = "";
      if (it.job) await Uploads.retry(it.job.id).catch(() => {});
      await this.driveRun(it);
      this.driveBusy = false;
    },

    /* ---- original logic (moved as is, guarded) ---- */
    async getScanCateg() {
      try {
        const res = await this.$store.dispatch("scanResult/getScanCategs");
        (res.scanCategs || []).forEach((categ) => this.fileCategItems.push(categ));
        // select the real "General" item so the box is not shown empty
        this.fileCateg = this.fileCategItems.find((c) => c.id === 1) || this.fileCategItems[0] || this.fileCateg;
      } catch (err) {
        console.log(err);
      }
    },
    /* ---- the request's Drive folder: My Drive > Gamma-Dental > <request number>, found or created automatically ---- */
    async driveApi(method, path, { params, body } = {}) {
      const url = "https://www.googleapis.com/drive/v3/" + path + (params ? "?" + new URLSearchParams(params).toString() : "");
      let res;
      try {
        res = await fetch(url, {
          method,
          headers: Object.assign({ Authorization: "Bearer " + this.driveToken() }, body ? { "Content-Type": "application/json" } : {}),
          body: body ? JSON.stringify(body) : undefined,
        });
      } catch (e) {
        throw new Error("Cannot reach Google Drive. Check the internet connection.");
      }
      const data = await res.json().catch(() => ({}));
      if (!res.ok) {
        const err = new Error((data.error && data.error.message) || "Google Drive answered with an error (" + res.status + ").");
        err.status = res.status;
        throw err;
      }
      return data;
    },
    driveQ(text) {
      return String(text).replace(/\\/g, "\\\\").replace(/'/g, "\\'");
    },
    async findFolder(name, parentId) {
      const q = "name = '" + this.driveQ(name) + "' and mimeType = 'application/vnd.google-apps.folder' and '" + parentId + "' in parents and trashed = false";
      const r = await this.driveApi("GET", "files", {
        params: { q, fields: "files(id,name,createdTime)", orderBy: "createdTime", pageSize: "10", supportsAllDrives: "true", includeItemsFromAllDrives: "true" },
      });
      return (r.files || [])[0] || null; // if there are copies, the oldest one is the original
    },
    makeFolder(name, parentId) {
      return this.driveApi("POST", "files", {
        params: { fields: "id,name", supportsAllDrives: "true" },
        body: { name, mimeType: "application/vnd.google-apps.folder", parents: [parentId] },
      });
    },
    // the folder all request folders live in: the one set under Integrations, else "Gamma-Dental" in My Drive (made if missing)
    async baseFolder() {
      if (this.baseFolderCache) return this.baseFolderCache;
      const set = (window.GDS && window.GDS.driveFolderId) || process.env.MIX_GDRIVE_FOLDER_ID;
      let base = null;
      if (set && set !== "root") {
        try {
          const r = await this.driveApi("GET", "files/" + encodeURIComponent(set), { params: { fields: "id,name,trashed,mimeType", supportsAllDrives: "true" } });
          if (!r.trashed && r.mimeType === "application/vnd.google-apps.folder") base = { id: r.id, name: r.name };
        } catch (e) {
          if (e.status !== 404 && e.status !== 403) throw e; // not reachable with this sign-in: fall back to the named folder
        }
      }
      if (!base) base = (await this.findFolder("Gamma-Dental", "root")) || (await this.makeFolder("Gamma-Dental", "root"));
      this.baseFolderCache = { id: base.id, name: base.name };
      return this.baseFolderCache;
    },
    // find (and, when asked, create) the folder named after this request. Concurrent callers share one run, so a folder is never made twice.
    resolveRequestFolder(create) {
      if (this.reqFolder) return Promise.resolve(this.reqFolder);
      if (!this.rqNum) return Promise.reject(new Error("This request has no number yet, so its Drive folder cannot be named."));
      if (this._folderRun && (this._folderRun.create || !create)) return this._folderRun.promise;
      const run = { create };
      run.promise = (async () => {
        const base = await this.baseFolder();
        let f = await this.findFolder(this.rqNum, base.id);
        let created = false;
        if (!f && create) {
          f = await this.makeFolder(this.rqNum, base.id);
          created = true;
        }
        if (!f) return null;
        this.reqFolder = { id: f.id, name: f.name || this.rqNum, base: base.name, created };
        this.FOLDER_ID = f.id;
        this.FOLDER_ARRAY.splice(0, this.FOLDER_ARRAY.length, { id: f.id, title: this.reqFolder.name });
        return this.reqFolder;
      })();
      this._folderRun = run;
      const clear = () => {
        if (this._folderRun === run) this._folderRun = null;
      };
      run.promise.then(clear, clear);
      return run.promise;
    },
    // erase a file from Google Drive for good (already gone counts as done)
    async deleteDriveFile(fileId) {
      try {
        await this.driveApi("DELETE", "files/" + encodeURIComponent(fileId), { params: { supportsAllDrives: "true" } });
      } catch (e) {
        if (e.status !== 404) throw new Error(e.status === 403 ? "Google Drive says you may not delete this file: " + e.message : e.message);
      }
      return true;
    },
    // as soon as Drive is connected: look for the request's folder (never creates one) and list what is in it
    async autoFolder() {
      this.folderState = "looking";
      this.folderError = "";
      try {
        const f = await this.resolveRequestFolder(false);
        this.folderState = f ? "found" : "missing";
        if (f) this.getFiles(f.id);
      } catch (e) {
        this.folderState = "error";
        this.folderError = e.message;
      }
    },
    async searchItem() {
      if (!this.rqNum) return;
      this.reqFolder = null;
      await this.autoFolder();
    },
    handleSearchItem() {
      return this.autoFolder();
    },
    handleGetFiles(FOLDER_ID) {
      this.RequestFiles = [];
      this.selectedRequestFiles.length = 0;
      try {
        this.startGdrive();
        this.getFiles(FOLDER_ID);
      } catch (e) {
        console.log(e);
        this.showErrorMessage("Could not read the Drive folder. Please try again.", 5000);
      }
    },
    startGdrive() {
      try {
        if (!this.notSignedIn && !this.access_token) {
          this.handleClientLoad().then(() => {
            this.setAccessToken();
            this.handleSearchItem();
          });
        }
        return this.handleSearchItem();
      } catch (e) {
        console.log(e);
      }
    },
    async handleSearchItem() {
      try {
        await this.searchItem();
        if (this.FOLDER_ARRAY == 0) {
          this.showErrorMessage("Folder not exist - need to be created first", 3000);
        } else {
          this.showStatus("Folder available", 2000);
        }
      } catch (e) {
        console.log(e);
      }
    },
    // Shares one Drive file as "anyone with the link" (the viewer reads it through the Drive API), without toasts.
    grantQuiet(fileId) {
      return new Promise((resolve) => {
        try {
          gapi.load("client", () => {
            gapi.client.load("drive", "v2", () => {
              gapi.client.drive.permissions
                .insert({ fileId: fileId, resource: { type: "anyone", role: "reader", withLink: true } })
                .execute((e) => resolve(!(e && e.error)));
            });
          });
        } catch (e) {
          resolve(false);
        }
      });
    },
    // DICOM files already chosen from Drive: share them, then let the server read their headers and index the study for OHIF.
    async saveAsDicom() {
      this.dicomBusy = true;
      const files = this.selectedRequestFiles.slice();
      let registered = 0;
      const problems = [];
      try {
        for (let i = 0; i < files.length; i += 10) {
          const batch = files.slice(i, i + 10);
          await Promise.all(batch.map((f) => this.grantQuiet(f.id)));
          try {
            const res = await ServicesConst.myApiClient.post("dicom/register", {
              request_id: this.id,
              items: batch.map((f) => ({ storage: "gdrive", file_id: f.id, name: f.name })),
            });
            registered += res.data.registered;
            (res.data.errors || []).forEach((e) => problems.push(e.name + ": " + e.message));
          } catch (e) {
            const d = e.response && e.response.data;
            if (d && d.errors && d.errors.length) d.errors.forEach((x) => problems.push(x.name + ": " + x.message));
            else problems.push((d && d.message) || "Could not index the files.");
          }
        }
        if (registered) {
          this.$toasted.success(registered + " DICOM image(s) ready to view", { position: "top-center" }).goAway(3500);
          this.selectedRequestFiles = [];
          this.$emit("saved");
        }
        if (problems.length) this.showErrorMessage(problems.slice(0, 3).join("  |  "), 9000);
      } finally {
        this.dicomBusy = false;
      }
    },
    async saveFiles() {
      await this.$store
        .dispatch("scanResult/saveRequestFile", {
          requestFiles: this.selectedRequestFiles,
          request_id: this.id,
          file_categ: this.fileCateg,
          folder_id: this.FOLDER_ID,
          comment: this.saveComment || "",
        })
        .then((res) => {
          this.$toasted
            .success(res.message, {
              position: "top-right",
              className: "mytoast",
              type: "success",
              theme: "outline",
              iconPack: "mdi",
              icon: { name: "check", after: true },
            })
            .goAway(3000);
          this.selectedRequestFiles = [];
          this.$emit("saved");
        })
        .catch((err) => {
          this.$toasted
            .error(
              (err && err.response && err.response.data && err.response.data.message) ||
                "Could not save the files to this request.",
              { className: "mytoast", theme: "outline", iconPack: "mdi" }
            )
            .goAway(4000);
        });
    },
    GivePermission_Gdrive(fileId) {
      var _this = this;
      try {
        gapi.load("client", function () {
          gapi.client.load("drive", "v2", function () {
            var request = gapi.client.drive.permissions.insert({
              fileId: fileId,
              resource: {
                type: "anyone",
                role: "reader",
                withLink: true,
              },
            });
            request.execute(function (executed) {
              if (executed && executed.error) {
                _this.$toasted.error("Google Drive: " + executed.error.message, { className: "mytoast" }).goAway(4000);
                return;
              }
              _this.$toasted
                .success("Permission Granted", {
                  position: "top-right",
                  className: "mytoast",
                  type: "success",
                  theme: "outline",
                  iconPack: "mdi",
                  icon: { name: "eye-check", after: true },
                })
                .goAway(3000);
            });
          });
        });
      } catch (e) {
        this.showErrorMessage("Google Drive is not connected.", 4000);
      }
    },
    removePermission_Gdrive(fileId) {
      var _this = this;
      try {
        gapi.load("client", function () {
          gapi.client.load("drive", "v2", function () {
            var request = gapi.client.drive.permissions.delete({
              fileId: fileId,
              permissionId: "anyoneWithLink",
            });
            request.execute(function (executed) {
              if (executed && executed.error) {
                _this.$toasted.error("Google Drive: " + executed.error.message, { className: "mytoast" }).goAway(4000);
                return;
              }
              _this.$toasted
                .success("Link sharing removed", {
                  className: "mytoast",
                  theme: "outline",
                  iconPack: "mdi",
                })
                .goAway(3000);
            });
          });
        });
      } catch (e) {
        this.showErrorMessage("Google Drive is not connected.", 4000);
      }
    },
  },
};
</script>

<style>
.gdv-admin__scroll {
  max-height: 240px;
  overflow-y: auto;
}
.gdv-admin__fname {
  word-break: break-all;
}
</style>
