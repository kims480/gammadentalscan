<template>
  <section class="gdv-card gdv-results" aria-labelledby="gdv-results-title">
    <header class="gdv-card__head">
      <v-icon color="green darken-2" class="mr-2">mdi-folder-multiple-image</v-icon>
      <h2 id="gdv-results-title" class="gdv-card__title">Results and files</h2>
      <v-chip x-small class="ml-2" color="green lighten-5" text-color="green darken-3" v-if="results.length">
        {{ results.length }}
      </v-chip>
      <v-spacer></v-spacer>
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
      <div v-if="results.length === 0" class="gdv-empty">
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

      <ul v-else class="gdv-files">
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
                  <span class="d-none d-sm-inline">{{ f.storage === "s3" ? "Open file" : "Open in Google Drive" }}</span>
                  <span class="d-sm-none">Open</span>
                </v-btn>
              </template>
              <span>{{ f.storage === "s3" ? "Open file" : "Open in Google Drive" }}</span>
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
            <template v-if="canManage">
              <v-tooltip bottom v-if="driveState === 'ready' && f.storage !== 's3'">
                <template v-slot:activator="{ on, attrs }">
                  <v-btn icon small aria-label="Share with link" v-bind="attrs" v-on="on" @click="grant(f)">
                    <v-icon small>mdi-fingerprint</v-icon>
                  </v-btn>
                </template>
                <span>Allow anyone with the link to view</span>
              </v-tooltip>
              <v-tooltip bottom v-if="driveState === 'ready' && f.storage !== 's3'">
                <template v-slot:activator="{ on, attrs }">
                  <v-btn icon small aria-label="Stop link sharing" v-bind="attrs" v-on="on" @click="revoke(f)">
                    <v-icon small color="orange darken-2">mdi-link-variant-off</v-icon>
                  </v-btn>
                </template>
                <span>Stop link sharing</span>
              </v-tooltip>
              <v-tooltip bottom>
                <template v-slot:activator="{ on, attrs }">
                  <v-btn icon small aria-label="Remove from request" v-bind="attrs" v-on="on" @click="remove(f)">
                    <v-icon small color="red darken-1">mdi-delete-outline</v-icon>
                  </v-btn>
                </template>
                <span>Remove from this request (the stored file is kept)</span>
              </v-tooltip>
            </template>
          </div>
        </li>
      </ul>

      <div v-if="canManage && showAdmin" class="mt-4 no-print">
        <s3-uploader v-if="storageDriver === 's3'" :id="requestId" @saved="$emit('refresh')" />
        <results-admin
          v-else
          ref="admin"
          :id="requestId"
          :rq-num="rqNum"
          @saved="$emit('refresh')"
          @state="driveState = $event"
        />
      </div>
    </div>
  </section>
</template>

<script>
import ServicesConst from "@/services/ServicesConst";
import { fileIcon, formatDateTime, apiError } from "./viewModel";

export default {
  name: "ResultsPanel",
  components: {
    // loaded only for admins that open the upload tools (pulls in the Google API code)
    ResultsAdmin: () => import("./ResultsAdmin.vue"),
    S3Uploader: () => import("./S3Uploader.vue"),
  },
  props: {
    results: { type: Array, default: () => [] },
    canManage: { type: Boolean, default: false },
    requestId: { type: [Number, String], required: true },
    rqNum: { type: String, default: "" },
  },
  data() {
    return { showAdmin: false, driveState: "idle", storageDriver: "gdrive" };
  },
  computed: {
    storageName() {
      return this.storageDriver === "s3" ? "to Amazon S3" : "to Google Drive";
    },
  },
  created() {
    // which storage new uploads use (admins can switch it under Storage > Storage settings)
    if (this.canManage) {
      ServicesConst.myApiClient
        .get("storage-settings")
        .then((res) => {
          this.storageDriver = res.data.driver === "s3" ? "s3" : "gdrive";
        })
        .catch(() => {});
    }
  },
  methods: {
    icon(f) {
      return fileIcon(f.file_ext);
    },
    fmt(v) {
      return formatDateTime(v);
    },
    grant(f) {
      if (this.$refs.admin) this.$refs.admin.GivePermission_Gdrive(f.file_id);
    },
    revoke(f) {
      if (this.$refs.admin) this.$refs.admin.removePermission_Gdrive(f.file_id);
    },
    remove(f) {
      this.$swal
        .fire({
          title: "Remove this file from the request?",
          text: f.file_name + " will no longer be listed here. The stored file is kept.",
          icon: "warning",
          showCancelButton: true,
          confirmButtonText: "Remove",
          confirmButtonColor: "#d33",
        })
        .then((r) => {
          if (!r.isConfirmed) return null;
          return this.$store
            .dispatch("scanResult/delRequestFile", f.id)
            .then((res) => {
              this.$toasted
                .success((res && res.message) || "File removed", { position: "top-center" })
                .goAway(3000);
              this.$emit("refresh");
            })
            .catch((err) => {
              this.$toasted.error(apiError(err), { position: "top-center" }).goAway(4000);
            });
        });
    },
  },
};
</script>

<style>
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
  flex: 1 1 auto;
  min-width: 0;
}
.gdv-file__name {
  font-weight: 600;
  font-size: 14px;
  overflow: hidden;
  text-overflow: ellipsis;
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
  }
  .gdv-file__actions {
    width: 100%;
    justify-content: flex-end;
  }
}
</style>
