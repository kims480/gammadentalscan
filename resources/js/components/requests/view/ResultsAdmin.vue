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
              No folder named "{{ newFolderName }}" was found yet. Create it first, then upload the result files.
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
import { dest, Uploads, isNetworkError, reportLater } from "@/services/uploads";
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
      driveBusy: false,
      driveError: "",
      driveSeq: 0,
      driveState: "idle", // idle | connecting | signin | ready | unavailable
      tab: 0,
      fileCateg: { categ_name: "General", id: 1 },
      fileCategItems: [],
      selectedRequestFiles: [],
      dicomBusy: false,
      saveComment: "",
      FOLDER_ID: (window.GDS && window.GDS.driveFolderId) || (process.env.MIX_GDRIVE_FOLDER_ID ?? "root"),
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
    },
  },
  created() {
    this.newFolderName = this.rqNum || null;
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
      let jobs = [];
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
        it.state = "done";
        it.percent = 100;
        it.after = "uploaded to Google Drive. Use Check files to attach it to this request.";
        if (it.job) Uploads.report(it.job.id, { status: "completed", remote_ref: response && response.id }).catch(() => {});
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
    async searchItem() {
      var pageToken = null;

      if (!this.access_token) return;
      var query = {
        q:
          this.newFolderName == null
            ? this.rqNum
            : this.newFolderName +
              "' and mimeType='application/vnd.google-apps.folder'",
        fields: "nextPageToken, files(id, name)",
        spaces: "drive",
        pageToken: pageToken,
      };
      var _this = this;
      var request = gapi.client
        ? gapi.client.request({
            path:
              "/drive/v2/files?q=" +
              "trashed=false and title contains '" +
              query.q,

            method: "GET",
            headers: {
              "Content-Type": "application/json",
              Authorization: "Bearer " + _this.access_token,
            },
            body: {
              query,
            },
          })
        : null;
      return new Promise((resolve, reject) => {
        request
          ? request.execute((resp) => {
              if (!resp.error) {
                _this.FOLDER_ARRAY.length = 0;
                (resp.items || []).forEach(function (file) {
                  _this.FOLDER_ARRAY.push(file);
                  if (file.title == _this.newFolderName) {
                    _this.FOLDER_ID = file.id;
                  }
                });
                pageToken = resp.nextPageToken;
                resolve(resp);
              } else {
                console.error(resp.error.message);
                _this.showErrorMessage("Google Drive: " + resp.error.message, 6000);
                resolve(resp);
              }
            })
          : resolve(null);
      });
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
