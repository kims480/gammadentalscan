<template>
  <div class="patient-profile">
    <v-alert v-if="error" type="error" outlined prominent border="left">
      {{ error }}
    </v-alert>

    <v-skeleton-loader
      v-if="loading && !patient"
      type="card, list-item-three-line"
    ></v-skeleton-loader>

    <template v-if="patient">
      <!-- Header -->
      <v-card class="mb-4 profile-header">
        <v-card-text>
          <v-row align="center">
            <v-col cols="12" sm="auto" class="text-center">
              <div class="avatar-wrap" @click="$refs.photoInput.click()">
                <v-avatar size="120" color="grey lighten-3">
                  <img v-if="photoSrc" :src="photoSrc" alt="" />
                  <v-icon v-else size="72" color="grey">mdi-account</v-icon>
                </v-avatar>
                <div class="avatar-overlay">
                  <v-icon color="white">mdi-camera</v-icon>
                </div>
                <v-progress-circular
                  v-if="photoUploading"
                  indeterminate
                  color="success"
                  class="avatar-spinner"
                ></v-progress-circular>
              </div>
              <input
                ref="photoInput"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                class="d-none"
                @change="onPhotoPicked"
              />
              <div class="caption grey--text mt-1">
                Click to change photo
              </div>
            </v-col>
            <v-col cols="12" sm>
              <h2 class="profile-name" dir="auto">{{ patientName(patient) }}</h2>
              <div v-if="patientOtherName(patient)" class="subtitle-1 grey--text text--darken-1">
                {{ patientOtherName(patient) }}
              </div>
              <div class="body-2 font-weight-bold green--text text--darken-2" dir="ltr">{{ patient.code }}</div>
              <v-chip v-if="!isArabic(patient.name_ar)" small label color="orange lighten-4" class="mt-1" @click="fixName">
                <v-icon left small>mdi-alert-outline</v-icon>Arabic name missing. Add it
              </v-chip>
              <div class="mt-2 chips">
                <v-chip v-if="patient.telephone" small outlined class="ma-1">
                  <v-icon left small>mdi-phone</v-icon>{{ patient.telephone }}
                </v-chip>
                <v-chip v-if="patient.whatsapp" small outlined class="ma-1">
                  <v-icon left small color="green">mdi-whatsapp</v-icon
                  >{{ patient.whatsapp }}
                </v-chip>
                <v-chip v-if="patient.email" small outlined class="ma-1">
                  <v-icon left small>mdi-email-outline</v-icon
                  >{{ patient.email }}
                </v-chip>
                <v-chip small outlined class="ma-1">
                  <v-icon left small>mdi-gender-male-female</v-icon
                  >{{ patient.gender }}
                </v-chip>
                <v-chip v-if="age !== null" small outlined class="ma-1">
                  <v-icon left small>mdi-cake-variant</v-icon>{{ age }} yrs
                </v-chip>
                <v-chip v-if="patient.dob" small outlined class="ma-1">
                  <v-icon left small>mdi-calendar</v-icon>{{ patient.dob }}
                </v-chip>
              </div>
              <div v-if="patient.referrer" class="mt-2 body-2">
                <v-icon small>mdi-doctor</v-icon>
                Referred by: <strong>{{ patient.referrer.name }}</strong>
              </div>
              <div class="mt-2">
                <v-chip small color="success" class="ma-1" @click="tab = 1">
                  <v-icon left small>mdi-file-document-outline</v-icon>
                  {{ documents.length }} documents
                </v-chip>
                <v-chip small color="primary" class="ma-1" @click="tab = 2">
                  <v-icon left small>mdi-clipboard-text-outline</v-icon>
                  {{ requests.length }} requests
                </v-chip>
              </div>
            </v-col>
          </v-row>
        </v-card-text>
      </v-card>

      <!-- Tabs -->
      <v-card>
        <v-tabs v-model="tab" show-arrows grow>
          <v-tab><v-icon left>mdi-account-details</v-icon>Overview</v-tab>
          <v-tab><v-icon left>mdi-file-document-multiple</v-icon>Documents</v-tab>
          <v-tab><v-icon left>mdi-clipboard-list</v-icon>Requests</v-tab>
        </v-tabs>

        <v-tabs-items v-model="tab">
          <!-- Overview -->
          <v-tab-item>
            <v-card-text>
              <div v-if="!editing">
                <div class="d-flex mb-3">
                  <v-spacer></v-spacer>
                  <v-btn color="success" small @click="editing = true">
                    <v-icon left small>mdi-pencil</v-icon>Edit
                  </v-btn>
                </div>
                <v-row>
                  <v-col
                    v-for="f in overviewFields"
                    :key="f.label"
                    cols="12"
                    sm="6"
                    md="4"
                  >
                    <div class="caption grey--text">{{ f.label }}</div>
                    <div class="body-1" dir="auto">{{ f.value || "-" }}</div>
                  </v-col>
                </v-row>
              </div>
              <div v-else>
                <div class="d-flex mb-2">
                  <v-spacer></v-spacer>
                  <v-btn text small @click="editing = false">
                    <v-icon left small>mdi-close</v-icon>Cancel
                  </v-btn>
                </div>
                <patient-form
                  :id="patient.id"
                  :name="patientName(patient)"
                  :embedded="true"
                  @updated="onUpdated"
                />
              </div>
            </v-card-text>
          </v-tab-item>

          <!-- Documents -->
          <v-tab-item>
            <v-card-text>
              <v-card outlined class="mb-4 pa-3">
                <v-row align="center">
                  <v-col cols="12" sm="4" md="3">
                    <v-select
                      v-model="upload.type"
                      :items="typeItems"
                      label="Document type"
                      dense
                      hide-details
                      outlined
                    ></v-select>
                  </v-col>
                  <v-col cols="12" sm="8" md="4">
                    <v-text-field
                      v-model="upload.title"
                      label="Title (optional)"
                      dense
                      hide-details
                      outlined
                      maxlength="255"
                    ></v-text-field>
                  </v-col>
                  <v-col cols="12" md="5">
                    <div
                      class="drop-zone"
                      :class="{ 'drop-over': dragOver }"
                      @click="$refs.docInput.click()"
                      @dragover.prevent="dragOver = true"
                      @dragleave.prevent="dragOver = false"
                      @drop.prevent="onDrop"
                    >
                      <template v-if="upload.preview">
                        <img :src="upload.preview" class="drop-preview" />
                      </template>
                      <v-icon v-else-if="upload.file" large color="red"
                        >mdi-file-pdf-box</v-icon
                      >
                      <v-icon v-else large>mdi-cloud-upload-outline</v-icon>
                      <div class="caption text-truncate">
                        {{
                          upload.file
                            ? upload.file.name
                            : "Drop a file here or click (JPG, PNG, WEBP, PDF, max 10 MB)"
                        }}
                      </div>
                    </div>
                    <input
                      ref="docInput"
                      type="file"
                      accept="image/jpeg,image/png,image/webp,application/pdf"
                      class="d-none"
                      @change="onDocPicked"
                    />
                  </v-col>
                </v-row>
                <div v-if="uploadError" class="error--text caption mt-2">
                  {{ uploadError }}
                </div>
                <div class="d-flex mt-3">
                  <v-spacer></v-spacer>
                  <v-btn
                    text
                    small
                    class="me-2"
                    :disabled="!upload.file || uploading"
                    @click="resetUpload"
                    >Clear</v-btn
                  >
                  <v-btn
                    color="success"
                    :disabled="!upload.file"
                    :loading="uploading"
                    @click="uploadDoc"
                  >
                    <v-icon left>mdi-upload</v-icon>Upload
                  </v-btn>
                </div>
                <v-progress-linear
                  v-if="uploading"
                  :value="uploadPercent"
                  class="mt-2"
                  color="success"
                ></v-progress-linear>
              </v-card>

              <div v-if="!documents.length" class="text-center grey--text pa-6">
                <v-icon x-large color="grey lighten-1"
                  >mdi-file-document-outline</v-icon
                >
                <div>No documents yet</div>
              </div>

              <v-row>
                <v-col
                  v-for="d in documents"
                  :key="d.id"
                  cols="12"
                  sm="6"
                  md="4"
                  lg="3"
                >
                  <v-card outlined class="doc-card">
                    <div class="doc-thumb" @click="viewDoc(d)">
                      <img
                        v-if="d.is_image && thumbs[d.id]"
                        :src="thumbs[d.id]"
                        alt=""
                      />
                      <v-icon v-else-if="d.is_image" x-large color="grey"
                        >mdi-image</v-icon
                      >
                      <v-icon v-else x-large color="red"
                        >mdi-file-pdf-box</v-icon
                      >
                    </div>
                    <v-card-text class="pb-0">
                      <v-chip x-small color="success" outlined>{{
                        typeLabel(d.type)
                      }}</v-chip>
                      <div class="subtitle-2 text-truncate mt-1">
                        {{ d.title || d.original_name }}
                      </div>
                      <div class="caption grey--text">
                        {{ d.uploader ? d.uploader.name : "" }}
                        <span v-if="d.created_at"
                          >&middot; {{ formatDate(d.created_at) }}</span
                        >
                      </div>
                    </v-card-text>
                    <v-card-actions>
                      <v-btn icon small title="View" @click="viewDoc(d)">
                        <v-icon>mdi-eye</v-icon>
                      </v-btn>
                      <v-btn icon small title="Download" @click="downloadDoc(d)">
                        <v-icon>mdi-download</v-icon>
                      </v-btn>
                      <v-spacer></v-spacer>
                      <v-btn
                        icon
                        small
                        color="error"
                        title="Delete"
                        @click="deleteDoc(d)"
                      >
                        <v-icon>mdi-delete</v-icon>
                      </v-btn>
                    </v-card-actions>
                  </v-card>
                </v-col>
              </v-row>
            </v-card-text>
          </v-tab-item>

          <!-- Requests -->
          <v-tab-item>
            <v-card-text>
              <v-data-table
                :headers="requestHeaders"
                :items="requests"
                :items-per-page="10"
                class="elevation-0"
                no-data-text="No scan requests for this patient"
              >
                <template v-slot:item.rq_num="{ item }">
                  <router-link :to="requestRoute(item)">{{
                    item.rq_num
                  }}</router-link>
                  <div class="caption" dir="auto">{{ patientName(patient) }}</div>
                </template>
                <template v-slot:item.status="{ item }">
                  <v-chip
                    v-if="item.status"
                    small
                    dark
                    :color="statusColor(item.status.id)"
                    >{{ item.status.text }}</v-chip
                  >
                </template>
                <template v-slot:item.purpose="{ item }">
                  {{ purposeText(item.purpose) }}
                </template>
                <template v-slot:item.created_at="{ item }">
                  {{ formatDate(item.created_at) }}
                </template>
              </v-data-table>
            </v-card-text>
          </v-tab-item>
        </v-tabs-items>
      </v-card>
    </template>
  </div>
</template>

<script>
import PatientServices from "@/services/PatientServices";
import { isArabic, patientName, patientOtherName, settleProfileUrl } from "@/utils/people";
import PatientForm from "@/pages/admin/patients/add.vue";

const TYPES = [
  { text: "ID Card", value: "id_card" },
  { text: "Passport", value: "passport" },
  { text: "Personal Photo", value: "photo" },
  { text: "Medical Record", value: "medical" },
  { text: "Other", value: "other" },
];

export default {
  name: "PatientProfile",
  components: { PatientForm },
  props: {
    id: { type: [Number, String], required: true },
    portal: { type: String, default: "admin" }, // admin | doctor
  },
  data() {
    return {
      loading: false,
      error: null,
      patient: null,
      documents: [],
      requests: [],
      tab: 0,
      editing: false,
      thumbs: {},
      photoSrc: null,
      photoUploading: false,
      typeItems: TYPES,
      dragOver: false,
      uploading: false,
      uploadPercent: 0,
      uploadError: null,
      upload: { type: "id_card", title: "", file: null, preview: null },
      requestHeaders: [
        { text: "Request #", value: "rq_num" },
        { text: "Status", value: "status", sortable: false },
        { text: "Purpose", value: "purpose", sortable: false },
        { text: "Created", value: "created_at" },
      ],
    };
  },
  computed: {
    age() {
      if (!this.patient || !this.patient.dob) return null;
      const d = new Date(this.patient.dob);
      if (isNaN(d.getTime())) return null;
      const diff = Date.now() - d.getTime();
      return Math.max(0, Math.floor(diff / (365.25 * 24 * 3600 * 1000)));
    },
    overviewFields() {
      const p = this.patient || {};
      return [
        { label: "Patient ID", value: p.code },
        { label: "Name (Arabic)", value: p.name_ar },
        { label: "Name (English)", value: p.name_en },
        { label: "Phone", value: p.telephone },
        { label: "WhatsApp", value: p.whatsapp },
        { label: "Email", value: p.email },
        { label: "Gender", value: p.gender },
        { label: "Date of birth", value: p.dob },
        { label: "Address", value: p.address },
        { label: "Referred by", value: p.referrer ? p.referrer.name : "" },
        { label: "Points", value: p.points },
        { label: "Registered", value: this.formatDate(p.created_at) },
        { label: "Notes", value: p.others },
      ];
    },
  },
  watch: {
    id() {
      this.load();
    },
  },
  created() {
    this.load();
  },
  beforeDestroy() {
    this.revokeAll();
  },
  methods: {
    patientName,
    patientOtherName,
    isArabic,
    fixName() {
      this.tab = 0;
      this.editing = true;
    },
    errMessage(err) {
      const r = err && err.response;
      if (r && r.data) {
        return (
          r.data.message ||
          r.data.Message ||
          (r.status === 403
            ? "You are not authorized to access this patient."
            : "Request failed")
        );
      }
      return (err && err.message) || "Network error";
    },
    notify(type, msg) {
      if (this.$toasted && this.$toasted[type]) {
        this.$toasted[type](msg, {
          theme: "bubble",
          position: "top-right",
          duration: 4000,
        });
      }
    },
    revokeAll() {
      Object.values(this.thumbs).forEach((u) => URL.revokeObjectURL(u));
      this.thumbs = {};
      if (this.photoSrc) URL.revokeObjectURL(this.photoSrc);
      this.photoSrc = null;
    },
    load() {
      this.loading = true;
      this.error = null;
      return PatientServices.getPatientProfile(this.id)
        .then((res) => {
          const d = res.data;
          this.patient = d.patient;
          this.documents = d.documents || [];
          this.requests = d.requests || [];
          settleProfileUrl(this, d.patient, patientName(d.patient));
          this.loadBlobs();
        })
        .catch((err) => {
          this.patient = null;
          this.error = this.errMessage(err);
        })
        .then(() => {
          this.loading = false;
        });
    },
    fetchBlobUrl(docId) {
      return PatientServices.getDocumentBlob(docId).then((res) =>
        URL.createObjectURL(res.data)
      );
    },
    loadBlobs() {
      this.revokeAll();
      const photoId = this.patient && this.patient.photo_document_id;
      if (photoId) {
        this.fetchBlobUrl(photoId)
          .then((u) => (this.photoSrc = u))
          .catch(() => {});
      }
      this.documents
        .filter((d) => d.is_image)
        .forEach((d) => {
          this.fetchBlobUrl(d.id)
            .then((u) => this.$set(this.thumbs, d.id, u))
            .catch(() => {});
        });
    },
    onUpdated() {
      this.editing = false;
      this.notify("success", "Patient updated");
      this.load();
    },
    // ---- uploads ----
    validateFile(file) {
      const ok = ["image/jpeg", "image/png", "image/webp", "application/pdf"];
      if (!ok.includes(file.type)) return "Only JPG, PNG, WEBP or PDF files are allowed.";
      if (file.size > 10 * 1024 * 1024) return "File is larger than 10 MB.";
      return null;
    },
    setFile(file) {
      this.uploadError = null;
      if (this.upload.preview) URL.revokeObjectURL(this.upload.preview);
      this.upload.preview = null;
      if (!file) {
        this.upload.file = null;
        return;
      }
      const msg = this.validateFile(file);
      if (msg) {
        this.upload.file = null;
        this.uploadError = msg;
        return;
      }
      this.upload.file = file;
      if (file.type.indexOf("image/") === 0) {
        this.upload.preview = URL.createObjectURL(file);
      }
    },
    onDocPicked(e) {
      this.setFile(e.target.files[0]);
      e.target.value = "";
    },
    onDrop(e) {
      this.dragOver = false;
      const f = e.dataTransfer && e.dataTransfer.files[0];
      if (f) this.setFile(f);
    },
    resetUpload() {
      this.setFile(null);
      this.upload.title = "";
    },
    doUpload(file, type, title, onProgress) {
      const fd = new FormData();
      fd.append("file", file);
      fd.append("type", type);
      if (title) fd.append("title", title);
      return PatientServices.uploadDocument(this.id, fd, onProgress);
    },
    uploadDoc() {
      if (!this.upload.file) return;
      this.uploading = true;
      this.uploadPercent = 0;
      this.uploadError = null;
      this.doUpload(
        this.upload.file,
        this.upload.type,
        this.upload.title,
        (e) => {
          if (e.total) this.uploadPercent = Math.round((e.loaded * 100) / e.total);
        }
      )
        .then(() => {
          this.notify("success", "Document uploaded");
          this.resetUpload();
          return this.load();
        })
        .catch((err) => {
          this.uploadError = this.errMessage(err);
        })
        .then(() => {
          this.uploading = false;
        });
    },
    onPhotoPicked(e) {
      const file = e.target.files[0];
      e.target.value = "";
      if (!file) return;
      if (file.type.indexOf("image/") !== 0) {
        this.notify("error", "Please choose an image file.");
        return;
      }
      const msg = this.validateFile(file);
      if (msg) {
        this.notify("error", msg);
        return;
      }
      this.photoUploading = true;
      this.doUpload(file, "photo", "")
        .then(() => {
          this.notify("success", "Photo updated");
          return this.load();
        })
        .catch((err) => this.notify("error", this.errMessage(err)))
        .then(() => {
          this.photoUploading = false;
        });
    },
    // ---- documents ----
    viewDoc(d) {
      // open the tab synchronously to avoid popup blockers
      const w = window.open("", "_blank");
      PatientServices.getDocumentBlob(d.id)
        .then((res) => {
          const url = URL.createObjectURL(res.data);
          if (w) w.location.href = url;
          else window.location.href = url;
          setTimeout(() => URL.revokeObjectURL(url), 60000);
        })
        .catch((err) => {
          if (w) w.close();
          this.notify("error", this.errMessage(err));
        });
    },
    downloadDoc(d) {
      PatientServices.getDocumentBlob(d.id, true)
        .then((res) => {
          const url = URL.createObjectURL(res.data);
          const a = document.createElement("a");
          a.href = url;
          a.download = d.original_name || "document";
          document.body.appendChild(a);
          a.click();
          document.body.removeChild(a);
          setTimeout(() => URL.revokeObjectURL(url), 10000);
        })
        .catch((err) => this.notify("error", this.errMessage(err)));
    },
    deleteDoc(d) {
      const run = () =>
        PatientServices.deleteDocument(d.id)
          .then(() => {
            this.notify("success", "Document deleted");
            return this.load();
          })
          .catch((err) => this.notify("error", this.errMessage(err)));
      if (this.$swal) {
        this.$swal
          .fire({
            title: "Delete this document?",
            text: d.title || d.original_name,
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#d33",
            confirmButtonText: "Delete",
          })
          .then((r) => {
            if (r.isConfirmed || r.value) run();
          });
      } else if (window.confirm("Delete this document?")) {
        run();
      }
    },
    // ---- helpers ----
    typeLabel(t) {
      const f = TYPES.find((x) => x.value === t);
      return f ? f.text : t;
    },
    formatDate(v) {
      if (!v) return "";
      const d = new Date(String(v).replace(" ", "T"));
      return isNaN(d.getTime()) ? v : d.toLocaleDateString();
    },
    statusColor(id) {
      return (
        { 1: "blue-grey", 2: "blue", 3: "orange", 4: "green", 5: "teal", 9: "red", 10: "grey" }[id] ||
        "grey"
      );
    },
    purposeText(p) {
      if (!p) return "";
      if (typeof p === "string") return p;
      const arr = Array.isArray(p) ? p : Object.values(p);
      return arr
        .map((x) => (x && typeof x === "object" ? x.name || x.text || x.title || "" : x))
        .filter(Boolean)
        .join(", ");
    },
    requestRoute(item) {
      if (this.portal === "doctor") {
        return {
          name: "doctor-request-view",
          params: { rqNum: item.rq_num, id: item.id },
        };
      }
      return { name: "request-view", params: { id: item.id } };
    },
  },
};
</script>

<style lang="scss" scoped>
.profile-name {
  font-weight: 600;
}
.avatar-wrap {
  position: relative;
  display: inline-block;
  cursor: pointer;
  border-radius: 50%;
  .avatar-overlay {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    background: rgba(0, 0, 0, 0.35);
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.2s;
  }
  &:hover .avatar-overlay {
    opacity: 1;
  }
  .avatar-spinner {
    position: absolute;
    top: 40px;
    left: 40px;
  }
}
.drop-zone {
  border: 2px dashed #138012;
  border-radius: 8px;
  min-height: 84px;
  padding: 8px;
  text-align: center;
  cursor: pointer;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  &.drop-over {
    background: rgba(19, 128, 18, 0.08);
  }
  .drop-preview {
    max-height: 64px;
    max-width: 100%;
    object-fit: contain;
  }
}
.doc-thumb {
  height: 140px;
  background: #f4f4f4;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  overflow: hidden;
  img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }
}
</style>
