<template>
  <div class="gds-page drive-page">
    <gds-page-header
      title="Google Drive"
      subtitle="Scan files stored on the clinic's Google Drive"
      icon="mdi-google-drive"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Storage' }]"
    >
      <template v-if="state === 'ready' && canUpload" #primary>
        <v-btn color="primary" depressed @click="uploadDialog = true">
          <v-icon left>mdi-cloud-upload-outline</v-icon>Upload
        </v-btn>
      </template>
      <template v-if="state === 'ready'" #actions>
        <v-btn v-if="canUpload" outlined @click="openFolderDialog">
          <v-icon left>mdi-folder-plus-outline</v-icon>New folder
        </v-btn>
        <v-btn outlined :loading="setShowLoading" @click="buttonReload">
          <v-icon left>mdi-refresh</v-icon>Refresh
        </v-btn>
        <v-btn outlined color="red" @click="signOut">
          <v-icon left>mdi-logout</v-icon>Sign out
        </v-btn>
      </template>
    </gds-page-header>

    <!-- connecting -->
    <div v-if="state === 'loading'" class="gds-card pa-4" aria-busy="true">
      <p class="gds-caption mb-3">Connecting to Google Drive...</p>
      <gds-skeleton type="lines" :rows="5" />
    </div>

    <!-- Google unavailable on this domain / script blocked -->
    <div v-else-if="state === 'unavailable'" class="gds-card pa-4">
      <gds-error-state
        title="Google sign-in is unavailable"
        message="We could not connect to Google. Sign-in may not be enabled for this web address, or Google's script is blocked by your browser or network. Please retry, or open the dashboard from the official address."
        retry-text="Retry"
        @retry="init"
      />
    </div>

    <!-- sign in -->
    <div v-else-if="state === 'signin'" class="gds-card drive-signin">
      <v-avatar size="72" color="green lighten-5" class="mb-4">
        <v-icon size="40" color="green darken-2">mdi-google-drive</v-icon>
      </v-avatar>
      <h2 class="gds-h2 mb-1">Connect your Google account</h2>
      <p class="gds-caption mb-6">Sign in with the Google account that owns the clinic's scan folder.</p>
      <v-btn color="primary" depressed large :loading="signingIn" @click="signIn">
        <v-icon left>mdi-google</v-icon>Sign in with Google
      </v-btn>
    </div>

    <!-- drive -->
    <template v-else>
      <!-- account + quota -->
      <div class="gds-card drive-account">
        <v-avatar size="44" color="green lighten-5">
          <v-icon color="green darken-2">mdi-account-circle-outline</v-icon>
        </v-avatar>
        <div class="drive-account__info">
          <div class="font-weight-medium text-truncate">{{ userName || "Google account" }}</div>
          <div class="gds-caption">
            {{ spanUsedQuota || "-" }} used of {{ spanTotalQuota || "-" }}
          </div>
        </div>
        <v-progress-linear
          class="drive-account__bar"
          :value="utilization"
          :color="utilization > 90 ? 'red' : 'green darken-1'"
          background-color="green lighten-5"
          rounded
          height="8"
          aria-label="Storage used"
        />
      </div>

      <v-alert v-model="errorMessage" dismissible text type="error" class="mt-4 mb-0">
        {{ errorMessageTxt }}
      </v-alert>

      <div class="gds-card mt-4 drive-main">
        <v-tabs v-model="viewIndex" show-arrows color="primary" @change="setView">
          <v-tab><v-icon left small>mdi-folder-outline</v-icon>My Drive</v-tab>
          <v-tab><v-icon left small>mdi-account-multiple-outline</v-icon>Shared with me</v-tab>
          <v-tab><v-icon left small>mdi-delete-outline</v-icon>Trash</v-tab>
        </v-tabs>
        <v-divider />

        <div class="drive-bar">
          <nav class="drive-crumbs" aria-label="Folder path">
            <template v-for="(c, i) in crumbs">
              <v-icon v-if="i > 0" :key="'s' + i" small class="drive-crumbs__sep">
                {{ $vuetify.rtl ? "mdi-chevron-left" : "mdi-chevron-right" }}
              </v-icon>
              <span v-if="i === crumbs.length - 1" :key="'c' + i" class="drive-crumbs__current" aria-current="page">{{ c.text }}</span>
              <button v-else :key="'c' + i" type="button" class="drive-crumbs__link" @click="goCrumb(i)">{{ c.text }}</button>
            </template>
          </nav>
          <v-text-field
            v-model="search"
            outlined
            dense
            hide-details
            clearable
            label="Search this folder"
            prepend-inner-icon="mdi-magnify"
            class="drive-search"
          />
          <v-btn-toggle v-model="viewMode" mandatory dense class="drive-toggle" aria-label="Layout">
            <v-btn value="grid" aria-label="Grid view" title="Grid view"><v-icon>mdi-view-grid-outline</v-icon></v-btn>
            <v-btn value="list" aria-label="List view" title="List view"><v-icon>mdi-format-list-bulleted</v-icon></v-btn>
          </v-btn-toggle>
        </div>

        <v-progress-linear v-if="setShowLoading" indeterminate color="green darken-1" height="3" />
        <p v-if="statusMessage" class="gds-caption px-4 mb-0" role="status">{{ statusMessageTxt }}</p>

        <div class="drive-content">
          <gds-skeleton v-if="setShowLoading && !DRIVE_FILES.length" type="cards" :rows="6" />
          <gds-empty-state
            v-else-if="!visibleFiles.length"
            :icon="search ? 'mdi-file-search-outline' : view === 'trash' ? 'mdi-delete-empty-outline' : 'mdi-folder-open-outline'"
            :title="search ? 'No matching files' : view === 'trash' ? 'Trash is empty' : 'This folder is empty'"
            :text="search ? 'Try a different name.' : view === 'drive' ? 'Upload files or create a folder to get started.' : ''"
          >
            <v-btn v-if="!search && canUpload" color="primary" depressed @click="uploadDialog = true">
              <v-icon left>mdi-cloud-upload-outline</v-icon>Upload files
            </v-btn>
          </gds-empty-state>

          <!-- grid -->
          <v-row v-else-if="viewMode === 'grid'" dense>
            <v-col v-for="f in visibleFiles" :key="f.id" cols="6" sm="4" md="3" lg="2">
              <div class="drive-tile">
                <button type="button" class="drive-tile__main" :aria-label="(isFolder(f) ? 'Open folder ' : 'Open ') + f.title" @click="openItem(f)">
                  <span class="drive-tile__thumb" :class="{ 'is-folder': isFolder(f) }">
                    <img v-if="f.thumbnailLink && !isFolder(f)" :src="f.thumbnailLink" :alt="''" loading="lazy" referrerpolicy="no-referrer" />
                    <v-icon v-else size="52" :color="iconColor(f)">{{ fileIcon(f) }}</v-icon>
                  </span>
                  <span class="drive-tile__title">{{ f.title }}</span>
                  <span class="drive-tile__meta">{{ isFolder(f) ? "Folder" : sizeText(f) }}</span>
                </button>
                <v-menu bottom offset-y left>
                  <template v-slot:activator="{ on, attrs }">
                    <v-btn icon small class="drive-tile__menu" v-bind="attrs" :aria-label="'Actions for ' + f.title" :title="'Actions for ' + f.title" v-on="on">
                      <v-icon>mdi-dots-vertical</v-icon>
                    </v-btn>
                  </template>
                  <v-list dense>
                    <v-list-item v-for="a in fileActions(f)" :key="a.key" @click="menuAction(a.key, f)">
                      <v-list-item-icon class="me-3"><v-icon :color="a.danger ? 'red' : undefined">{{ a.icon }}</v-icon></v-list-item-icon>
                      <v-list-item-title :class="{ 'red--text': a.danger }">{{ a.label }}</v-list-item-title>
                    </v-list-item>
                  </v-list>
                </v-menu>
              </div>
            </v-col>
          </v-row>

          <!-- list -->
          <gds-data-list
            v-else
            :headers="listHeaders"
            :items="listItems"
            :searchable="false"
            :items-per-page="25"
            @row-click="r => openItem(r.file)"
          >
            <template #item.title="{ item }">
              <span class="drive-row-name">
                <v-icon :color="iconColor(item.file)" class="me-2">{{ fileIcon(item.file) }}</v-icon>
                <span>{{ item.title }}</span>
              </span>
            </template>
            <template #actions="{ item }">
              <gds-row-actions :actions="fileActions(item.file)" :item="item.file" @action="doAction" />
            </template>
          </gds-data-list>
        </div>
      </div>
    </template>

    <!-- upload progress -->
    <v-card v-if="showUploadProgress" class="drive-progress" elevation="8" role="status">
      <v-card-text class="pb-2">
        <div class="d-flex align-center mb-2">
          <v-icon color="green darken-2" class="me-2">mdi-cloud-upload-outline</v-icon>
          <span class="font-weight-medium">Uploading...</span>
        </div>
        <v-progress-linear :value="percentageValue" color="green darken-1" height="10" rounded striped />
        <div class="gds-caption mt-1 text-truncate">{{ uploadPercentageTxt }}</div>
      </v-card-text>
    </v-card>

    <!-- upload dialog -->
    <v-dialog v-model="uploadDialog" max-width="560" :fullscreen="$vuetify.breakpoint.xsOnly" scrollable>
      <v-card>
        <v-card-title class="d-flex">
          Upload files
          <v-spacer />
          <v-btn icon aria-label="Close" title="Close" @click="uploadDialog = false"><v-icon>mdi-close</v-icon></v-btn>
        </v-card-title>
        <v-card-text>
          <div
            class="drive-drop"
            :class="{ 'is-over': dragOver }"
            @dragover.prevent="dragOver = true"
            @dragleave.prevent="dragOver = false"
            @drop.prevent="onDrop"
          >
            <v-icon size="44" color="green darken-1">mdi-cloud-upload-outline</v-icon>
            <p class="mb-2 mt-2">Drag files here or</p>
            <v-btn outlined color="primary" @click="$refs.picker.click()">Choose files</v-btn>
            <input ref="picker" type="file" multiple class="drive-picker" @change="onPick" />
          </div>
          <ul v-if="files.length" class="drive-files">
            <li v-for="(f, i) in files" :key="f.name + i">
              <v-icon class="me-2" small>mdi-file-outline</v-icon>
              <span class="drive-files__name">{{ f.name }}</span>
              <span class="gds-caption mx-2">{{ formatBytes(f.size) }}</span>
              <v-btn icon small :aria-label="'Remove ' + f.name" :title="'Remove ' + f.name" @click="files.splice(i, 1)">
                <v-icon small>mdi-close</v-icon>
              </v-btn>
            </li>
          </ul>
        </v-card-text>
        <v-card-actions class="pa-4">
          <v-spacer />
          <v-btn text @click="uploadDialog = false">Cancel</v-btn>
          <v-btn color="primary" depressed :disabled="!files.length" @click="startUpload">
            Upload {{ files.length ? files.length + (files.length === 1 ? " file" : " files") : "" }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- new folder dialog -->
    <v-dialog v-model="folderDialog" max-width="420">
      <v-card>
        <v-form ref="folderForm" @submit.prevent="createFolder">
          <v-card-title>New folder</v-card-title>
          <v-card-text>
            <v-text-field
              v-model="newFolderName"
              label="Folder name"
              outlined
              dense
              autofocus
              counter="100"
              :rules="[v => !!(v && v.trim()) || 'Enter a folder name', v => !v || v.length <= 100 || 'Use 100 characters or fewer']"
            />
          </v-card-text>
          <v-card-actions class="pa-4">
            <v-spacer />
            <v-btn text @click="folderDialog = false">Cancel</v-btn>
            <v-btn type="submit" color="primary" depressed>Create</v-btn>
          </v-card-actions>
        </v-form>
      </v-card>
    </v-dialog>

    <!-- details dialog -->
    <v-dialog v-model="detailsDialog" max-width="480">
      <v-card v-if="detailFile">
        <v-card-title class="d-flex align-start">
          <v-icon class="me-2" :color="iconColor(detailFile)">{{ fileIcon(detailFile) }}</v-icon>
          <span class="drive-details-title">{{ detailFile.title }}</span>
          <v-spacer />
          <v-btn icon aria-label="Close" title="Close" @click="detailsDialog = false"><v-icon>mdi-close</v-icon></v-btn>
        </v-card-title>
        <v-card-text>
          <dl class="drive-dl">
            <dt>Type</dt><dd>{{ isFolder(detailFile) ? "Folder" : detailFile.fileExtension || "File" }}</dd>
            <dt>Size</dt><dd>{{ isFolder(detailFile) ? "-" : sizeText(detailFile) }}</dd>
            <dt>Owner</dt><dd>{{ ownerOf(detailFile) }}</dd>
            <dt>Created</dt><dd>{{ fmtDate(detailFile.createdDate) }}</dd>
            <dt>Modified</dt><dd>{{ fmtDate(detailFile.modifiedDate) }}</dd>
          </dl>
        </v-card-text>
        <v-card-actions class="pa-4">
          <v-btn v-if="detailFile.alternateLink" text color="primary" :href="detailFile.alternateLink" target="_blank" rel="noopener">
            <v-icon left>mdi-open-in-new</v-icon>Open in Google Drive
          </v-btn>
          <v-spacer />
          <v-btn text @click="detailsDialog = false">Close</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- preview dialog -->
    <v-dialog v-model="previewDialog" max-width="960">
      <v-card v-if="previewFile">
        <v-card-title class="d-flex align-start">
          <span class="drive-details-title">{{ previewFile.title }}</span>
          <v-spacer />
          <v-btn icon aria-label="Close" title="Close" @click="previewDialog = false"><v-icon>mdi-close</v-icon></v-btn>
        </v-card-title>
        <v-card-text class="text-center">
          <img :src="previewUrl(previewFile)" :alt="previewFile.title" class="drive-preview" referrerpolicy="no-referrer" />
        </v-card-text>
        <v-card-actions class="pa-4">
          <v-btn text color="primary" @click="download(previewFile)"><v-icon left>mdi-download</v-icon>Download</v-btn>
          <v-spacer />
          <v-btn text @click="previewDialog = false">Close</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script>
import gapiMixins from "@/mixins/gapiMixins.js";

const FOLDER_MIME = "application/vnd.google-apps.folder";
const VIEWS = ["drive", "shared", "trash"];

export default {
  name: "AdminStorage",
  mixins: [gapiMixins],
  data() {
    return {
      FOLDER_ID: "root",
      DELETE_FROM_TRASH: false,
      userName: "",
      spanTotalQuota: "",
      spanUsedQuota: "",
      totalQuota: 0,
      usedQuota: 0,
      ShowSharedFiles: false,
      ShowTrashFiles: false,
      initFailed: false,
      initTimer: null,
      signingIn: false,
      viewIndex: 0,
      viewMode: "grid",
      search: "",
      uploadDialog: false,
      dragOver: false,
      folderDialog: false,
      detailsDialog: false,
      detailFile: null,
      previewDialog: false,
      previewFile: null,
      listHeaders: [
        { text: "Name", value: "title", mobile: "title" },
        { text: "Modified", value: "modified", mobile: "meta" },
        { text: "Size", value: "size", mobile: "meta" }
      ]
    };
  },
  computed: {
    state() {
      if (this.driveBox) return "ready";
      if (this.notSignedIn) return "signin";
      if (this.initFailed) return "unavailable";
      return "loading";
    },
    view() {
      return VIEWS[this.viewIndex] || "drive";
    },
    canUpload() {
      return this.view === "drive" && this.FOLDER_PERMISSION !== false;
    },
    utilization() {
      return this.totalQuota > 0 ? Math.min(100, (this.usedQuota / this.totalQuota) * 100) : 0;
    },
    rootLabel() {
      return { drive: "My Drive", shared: "Shared with me", trash: "Trash" }[this.view];
    },
    crumbs() {
      return [{ text: this.rootLabel }].concat(
        this.FOLDER_ARRAY.map(f => ({ text: f.text || f.Name || "Folder" }))
      );
    },
    visibleFiles() {
      const q = (this.search || "").toLowerCase().trim();
      return (this.DRIVE_FILES || [])
        .filter(f => !q || String(f.title || "").toLowerCase().indexOf(q) > -1)
        .slice()
        .sort((a, b) => {
          const fa = this.isFolder(a) ? 0 : 1;
          const fb = this.isFolder(b) ? 0 : 1;
          return fa - fb || String(a.title).localeCompare(String(b.title));
        });
    },
    listItems() {
      return this.visibleFiles.map(f => ({
        id: f.id,
        title: f.title,
        modified: this.fmtDate(f.modifiedDate),
        size: this.isFolder(f) ? "-" : this.sizeText(f),
        file: f
      }));
    }
  },
  watch: {
    gapiInitError(v) {
      if (v) this.initFailed = true;
    },
    errorMessage(v) {
      if (v) {
        this.hideLoading();
        this.hideStatus();
      }
    },
    viewMode(v) {
      try {
        localStorage.setItem("gds-drive-view", v);
      } catch (e) {
        /* storage unavailable */
      }
    }
  },
  created() {
    try {
      const saved = localStorage.getItem("gds-drive-view");
      if (saved === "grid" || saved === "list") this.viewMode = saved;
    } catch (e) {
      /* storage unavailable */
    }
  },
  mounted() {
    this.init();
  },
  beforeDestroy() {
    clearTimeout(this.initTimer);
  },
  methods: {
    /* ---------- connection ---------- */
    async init() {
      clearTimeout(this.initTimer);
      this.initFailed = false;
      this.gapiInitError = null;
      this.notSignedIn = false;
      this.errorMessage = false;
      try {
        await this.handleClientLoad();
      } catch (e) {
        this.initFailed = true;
        return;
      }
      // Google never answers when the script is blocked or the origin is not allowed
      this.initTimer = setTimeout(() => {
        if (!this.driveBox && !this.notSignedIn) this.initFailed = true;
      }, 15000);
    },
    async signIn() {
      this.signingIn = true;
      try {
        await this.handleAuthClick();
      } catch (e) {
        const code = e && e.error;
        const msg =
          code === "popup_closed_by_user"
            ? "The Google sign-in window was closed."
            : code === "popup_blocked_by_browser"
            ? "Your browser blocked the sign-in window. Please allow pop-ups and try again."
            : "Google sign-in failed. Please try again.";
        this.$gds.toast(msg, "error");
      } finally {
        this.signingIn = false;
      }
    },
    async signOut() {
      const ok = await this.$gds.confirm({
        title: "Sign out of Google?",
        text: "You will need to sign in again to browse the files.",
        confirmText: "Sign out"
      });
      if (ok) this.handleSignoutClick(null, true);
    },

    /* ---------- listing (Drive logic unchanged) ---------- */
    afterButtonReload() {
      this.getDriveFiles();
    },
    startSearch() {
      this.showLoading();
      this.getDriveFiles();
    },
    getDriveFiles() {
      this.showStatus("Loading Google Drive files...");
      var _this = this;
      gapi.load("client", function() {
        gapi.client.load("drive", "v2", _this.getFiles());
      });
    },
    showUserInfo() {
      let request = gapi.client.drive.about.get();
      request.execute(resp => {
        if (!resp.error) {
          this.userName = resp.name;
          this.spanTotalQuota = this.formatBytes(resp.quotaBytesTotal);
          this.spanUsedQuota = this.formatBytes(resp.quotaBytesUsed);
          this.totalQuota = Number(resp.quotaBytesTotal) || 0;
          this.usedQuota = Number(resp.quotaBytesUsed) || 0;
        } else {
          this.showErrorMessage("Error: " + resp.error.message);
        }
      });
    },
    getFiles() {
      var query = "";
      if (this.ShowSharedFiles) {
        this.optBtn = false;
        this.DELETE_FROM_TRASH = false;
        query =
          this.FOLDER_ID == "root"
            ? "trashed=false and sharedWithMe"
            : "trashed=false and '" + this.FOLDER_ID + "' in parents";
      } else if (this.ShowTrashFiles) {
        this.optBtn = false;
        this.DELETE_FROM_TRASH = true;
        query = "trashed=true";
      } else {
        this.DELETE_FROM_TRASH = false;
        query = "trashed=false and '" + this.FOLDER_ID + "' in parents";
        this.optBtn = true;
      }
      var _this = this;
      gapi.load("client", function() {
        gapi.client.load("drive", "v2", function() {
          var request = gapi.client.drive.files.list({
            maxResults: _this.NO_OF_FILES,
            q: query
          });
          request.execute(resp => {
            if (!resp.error) {
              _this.showUserInfo();
              _this.DRIVE_FILES = resp.items;
              _this.buildFiles();
              _this.hideLoading();
              _this.hideStatus();
            } else {
              _this.showErrorMessage("Error: " + resp.error.message);
            }
          });
        });
      });
    },
    buildFiles() {
      if (this.DRIVE_FILES && this.DRIVE_FILES.length > 0) {
        for (var i = 0; i < this.DRIVE_FILES.length; i++) {
          const f = this.DRIVE_FILES[i];
          f.textContentURL = "";
          f.level = (parseInt(this.FOLDER_LEVEL) + 1).toString();
          f.parentID = f.parents && f.parents.length > 0 ? f.parents[0].id : "";
          f.thumbnailLink = f.thumbnailLink || "";
          f.fileType = f.fileExtension == null ? "folder" : "file";
          f.permissionRole = f.userPermission ? f.userPermission.role : "";
          f.hasPermission = f.permissionRole == "owner" || f.permissionRole == "writer";
          if (f["exportLinks"] != null) {
            f.fileType = "file";
            f.textContentURL = f["exportLinks"]["text/plain"];
          }
        }
      } else {
        this.DRIVE_FILES = [];
      }
    },
    OnErrorUpload() {
      this.getDriveFiles();
    },
    onCompleteDone() {
      this.files = [];
      this.showStatus("Loading Google Drive files...");
      this.getDriveFiles();
    },

    /* ---------- navigation ---------- */
    setView(i) {
      const v = VIEWS[i] || "drive";
      this.search = "";
      this.ShowSharedFiles = v === "shared";
      this.ShowTrashFiles = v === "trash";
      this.FOLDER_PERMISSION = true;
      this.browseFolder();
    },
    browseFolder(folder) {
      if (typeof folder === "undefined") {
        this.FOLDER_NAME = "";
        this.FOLDER_ID = "root";
        this.FOLDER_LEVEL = 0;
        this.FOLDER_PERMISSION = true;
        this.FOLDER_ARRAY = [];
      } else {
        this.FOLDER_ID = folder.id;
        this.FOLDER_NAME = folder.title;
        this.FOLDER_LEVEL = parseInt(folder.level);
        this.FOLDER_PERMISSION = folder.hasPermission;
        if (this.FOLDER_LEVEL == this.FOLDER_ARRAY.length && this.FOLDER_LEVEL > 0) {
          // already the last crumb
        } else if (this.FOLDER_LEVEL < this.FOLDER_ARRAY.length) {
          const kept = [];
          for (var i = 0; i < this.FOLDER_ARRAY.length; i++) {
            kept.push(this.FOLDER_ARRAY[i]);
            if (this.FOLDER_ARRAY[i].Level >= this.FOLDER_LEVEL) break;
          }
          this.FOLDER_ARRAY = kept;
        } else {
          this.FOLDER_ARRAY.push({
            Name: this.FOLDER_NAME,
            folderId: this.FOLDER_ID,
            Level: this.FOLDER_LEVEL,
            Permission: this.FOLDER_PERMISSION,
            text: folder.title
          });
        }
      }
      this.search = "";
      this.showLoading();
      this.showStatus("Loading Google Drive files...");
      this.getDriveFiles();
    },
    goCrumb(i) {
      if (i === 0) return this.browseFolder();
      const f = this.FOLDER_ARRAY[i - 1];
      if (!f) return;
      this.browseFolder({ id: f.folderId, title: f.text, level: f.Level, hasPermission: f.Permission });
    },
    openItem(f) {
      if (this.isFolder(f)) {
        this.browseFolder(f);
      } else if (f.thumbnailLink && /image\//.test(f.mimeType || "")) {
        this.previewFile = f;
        this.previewDialog = true;
      } else {
        this.showDetails(f);
      }
    },

    /* ---------- actions ---------- */
    fileActions(f) {
      const list = [];
      if (this.isFolder(f)) list.push({ key: "open", icon: "mdi-folder-open-outline", label: "Open" });
      else {
        if (f.thumbnailLink && /image\//.test(f.mimeType || ""))
          list.push({ key: "preview", icon: "mdi-eye-outline", label: "Preview" });
        list.push({ key: "download", icon: "mdi-download-outline", label: "Download" });
      }
      list.push({ key: "details", icon: "mdi-information-outline", label: "Details" });
      if (this.view === "trash" && f.hasPermission)
        list.push({ key: "restore", icon: "mdi-delete-restore", label: "Restore" });
      if (f.hasPermission)
        list.push({
          key: "delete",
          icon: this.view === "trash" ? "mdi-delete-forever-outline" : "mdi-delete-outline",
          label: this.view === "trash" ? "Delete forever" : "Move to trash",
          danger: true,
          confirmTitle: this.view === "trash" ? "Delete forever?" : "Move to trash?",
          confirmText: this.view === "trash" ? "This permanently deletes \"" + f.title + "\"." : "\"" + f.title + "\" will be moved to the Google Drive trash."
        });
      return list;
    },
    async menuAction(key, f) {
      if (key === "delete") {
        const a = this.fileActions(f).find(x => x.key === "delete");
        const ok = await this.$gds.confirm({
          title: a.confirmTitle,
          text: a.confirmText,
          confirmText: a.label,
          danger: true
        });
        if (!ok) return;
      }
      this.doAction(key, f);
    },
    doAction(key, f) {
      switch (key) {
        case "open":
          return this.browseFolder(f);
        case "preview":
          this.previewFile = f;
          this.previewDialog = true;
          return;
        case "download":
          return this.download(f);
        case "details":
          return this.showDetails(f);
        case "restore":
          return this.restoreFile(f);
        case "delete":
          return this.buttonDelete({ target: { dataset: { id: f.id } } }, true);
      }
    },
    download(f) {
      try {
        if (f.webContentLink == null && !(f.exportLinks && f.exportLinks["text/plain"])) {
          if (f.alternateLink) window.open(f.alternateLink, "_blank", "noopener");
          else this.$gds.toast("This file cannot be downloaded.", "error");
          return;
        }
        this.buttonDownload({ target: { dataset: { fileCounter: this.DRIVE_FILES.indexOf(f) } } });
      } catch (e) {
        this.$gds.toast("The download could not be started.", "error");
      }
    },
    restoreFile(f) {
      this.showLoading();
      this.showStatus("Restoring file in progress...");
      var request = gapi.client.drive.files.untrash({ fileId: f.id });
      request.execute(resp => {
        this.hideStatus();
        if (resp.error) this.showErrorMessage("Error: " + resp.error.message);
        this.getDriveFiles();
      });
    },
    showDetails(f) {
      this.detailFile = f;
      this.detailsDialog = true;
    },
    openFolderDialog() {
      this.newFolderName = "";
      this.folderDialog = true;
      this.$nextTick(() => this.$refs.folderForm && this.$refs.folderForm.resetValidation());
    },
    createFolder() {
      if (!this.$refs.folderForm.validate()) return;
      this.newFolderName = this.newFolderName.trim();
      this.folderDialog = false;
      this.btnAddFolder();
    },

    /* ---------- upload ---------- */
    onPick(e) {
      this.queueFiles(Array.from(e.target.files || []));
      e.target.value = "";
    },
    onDrop(e) {
      this.dragOver = false;
      this.queueFiles(Array.from((e.dataTransfer && e.dataTransfer.files) || []));
    },
    queueFiles(list) {
      this.files = this.files.concat(list);
    },
    startUpload() {
      this.uploadDialog = false;
      this.workerfUpload();
    },

    /* ---------- presentation helpers ---------- */
    isFolder(f) {
      return f.fileType === "folder" || f.mimeType === FOLDER_MIME;
    },
    fileIcon(f) {
      if (this.isFolder(f)) return "mdi-folder";
      const ext = String(f.fileExtension || "").toLowerCase();
      const mime = String(f.mimeType || "");
      if (/^image\//.test(mime) || ["jpg", "jpeg", "png", "gif", "bmp", "tif", "tiff", "webp"].indexOf(ext) > -1) return "mdi-file-image-outline";
      if (/^video\//.test(mime)) return "mdi-file-video-outline";
      if (ext === "pdf") return "mdi-file-pdf-box";
      if (["doc", "docx"].indexOf(ext) > -1) return "mdi-file-word-outline";
      if (["xls", "xlsx", "csv"].indexOf(ext) > -1) return "mdi-file-excel-outline";
      if (["ppt", "pptx"].indexOf(ext) > -1) return "mdi-file-powerpoint-outline";
      if (["zip", "rar", "7z"].indexOf(ext) > -1) return "mdi-folder-zip-outline";
      if (ext === "txt") return "mdi-file-document-outline";
      return "mdi-file-outline";
    },
    iconColor(f) {
      if (this.isFolder(f)) return "amber darken-1";
      const icon = this.fileIcon(f);
      if (/pdf/.test(icon)) return "red darken-1";
      if (/word/.test(icon)) return "blue darken-2";
      if (/excel/.test(icon)) return "green darken-2";
      if (/powerpoint/.test(icon)) return "orange darken-2";
      if (/image|video/.test(icon)) return "teal";
      return "grey darken-1";
    },
    sizeText(f) {
      return f.fileSize == null ? "-" : this.formatBytes(Number(f.fileSize));
    },
    ownerOf(f) {
      return f.owners && f.owners[0] && f.owners[0].displayName ? f.owners[0].displayName : "-";
    },
    fmtDate(d) {
      const dt = d ? new Date(d) : null;
      return dt && !isNaN(dt) ? dt.toLocaleString() : "-";
    },
    previewUrl(f) {
      return String(f.thumbnailLink || "").replace(/=s\d+$/, "=s1000").replace("s220", "s800");
    }
  }
};
</script>

<style lang="scss" scoped>
.drive-signin {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  padding: 48px 16px;
}
.drive-account {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px 16px;
  padding: 16px;
}
.drive-account__info {
  flex: 1;
  min-width: 0;
}
.drive-account__bar {
  flex-basis: 100%;
}
@media (min-width: 960px) {
  .drive-account__bar {
    flex-basis: 280px;
  }
}
.drive-main {
  overflow: hidden;
}
.drive-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  padding: 12px 16px;
}
.drive-crumbs {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  flex: 1 1 240px;
  min-width: 0;
  gap: 2px;
}
.drive-crumbs__link {
  min-height: 36px;
  padding: 0 8px;
  border-radius: 8px;
  color: #138012;
  font-weight: 500;
  &:hover {
    background: #e8f5e9;
  }
  &:focus-visible {
    outline: 2px solid #138012;
  }
}
.drive-crumbs__current {
  padding: 0 8px;
  font-weight: 600;
  overflow-wrap: anywhere;
}
.drive-search {
  flex: 1 1 220px;
  max-width: 320px;
}
.drive-content {
  padding: 8px 16px 20px;
}
.drive-tile {
  position: relative;
  height: 100%;
}
.drive-tile__main {
  display: flex;
  flex-direction: column;
  width: 100%;
  height: 100%;
  padding: 8px;
  text-align: start;
  border: 1px solid var(--gds-line);
  border-radius: 12px;
  background: var(--gds-surface);
  transition: box-shadow 0.15s, border-color 0.15s;
  &:hover {
    border-color: #4caf50;
    box-shadow: 0 4px 14px rgba(19, 128, 18, 0.12);
  }
  &:focus-visible {
    outline: 2px solid #138012;
    outline-offset: 2px;
  }
}
.drive-tile__thumb {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 110px;
  border-radius: 8px;
  background: #f4f7f4;
  overflow: hidden;
  &.is-folder {
    background: #fff8e1;
  }
  img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }
}
.drive-tile__title {
  margin-top: 8px;
  font-size: 14px;
  font-weight: 500;
  line-height: 1.3;
  padding-inline-end: 24px;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  overflow-wrap: anywhere;
}
.drive-tile__meta {
  font-size: 12px;
  opacity: 0.6;
}
.drive-tile__menu {
  position: absolute !important;
  inset-inline-end: 6px;
  inset-block-end: 6px;
  width: 36px !important;
  height: 36px !important;
}
.drive-row-name {
  display: inline-flex;
  align-items: center;
  min-width: 0;
  overflow-wrap: anywhere;
}
.drive-progress {
  position: fixed;
  inset-inline-end: 16px;
  inset-block-end: 16px;
  width: min(360px, calc(100vw - 32px));
  z-index: 20;
}
.drive-drop {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 32px 16px;
  border: 2px dashed #a5d6a7;
  border-radius: 14px;
  background: #f6fbf6;
  text-align: center;
  &.is-over {
    border-color: #138012;
    background: #e8f5e9;
  }
}
.drive-picker {
  display: none;
}
.drive-files {
  list-style: none;
  margin: 16px 0 0;
  padding: 0;
  li {
    display: flex;
    align-items: center;
    min-height: 44px;
    border-bottom: 1px solid rgba(0, 0, 0, 0.06);
  }
}
.drive-files__name {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.drive-details-title {
  font-size: 1.1rem;
  line-height: 1.3;
  overflow-wrap: anywhere;
  word-break: break-word;
}
.drive-dl {
  display: grid;
  grid-template-columns: 110px 1fr;
  gap: 10px 12px;
  margin: 0;
  dt {
    opacity: 0.6;
  }
  dd {
    margin: 0;
    overflow-wrap: anywhere;
  }
}
.drive-preview {
  max-width: 100%;
  max-height: 70vh;
  border-radius: 8px;
}
</style>
