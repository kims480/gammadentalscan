<template>
  <v-card outlined class="gdv-admin rounded-lg">
    <v-card-title class="subtitle-1 font-weight-medium py-2">
      <v-icon left :color="target.color">{{ target.icon }}</v-icon>
      Upload results to {{ target.name }}
      <v-spacer></v-spacer>
      <v-chip small label color="green darken-2" text-color="white">
        <v-icon left x-small>mdi-cloud-check-outline</v-icon>
        Connected
      </v-chip>
    </v-card-title>
    <v-divider></v-divider>
    <v-card-text>
      <v-checkbox
        v-model="dicom"
        dense
        hide-details
        color="indigo"
        class="mt-0 mb-3"
        label="These are DICOM images (.dcm) - open them in the viewer"
      ></v-checkbox>
      <v-select
        v-if="!dicom"
        v-model="categ"
        :items="categs"
        label="File category"
        item-text="categ_name"
        return-object
        dense
        outlined
        hide-details
        class="mb-3"
      ></v-select>
      <v-text-field
        v-if="!dicom"
        v-model="comment"
        label="Comment (optional)"
        maxlength="100"
        dense
        outlined
        hide-details
        color="green"
        class="mb-3"
      ></v-text-field>
      <v-switch
        v-if="clinicMode"
        v-model="pushToCloud"
        dense
        inset
        hide-details
        color="green"
        class="mt-0 mb-3"
        :label="'Also push to the cloud' + (cloudTarget ? ' (' + cloudTarget + ')' : '') + ' when online'"
      ></v-switch>
      <v-file-input
        v-model="files"
        color="light-green accent-4"
        counter
        clearable
        dense
        outlined
        multiple
        :disabled="busy"
        label="Add files"
        placeholder="Select your files"
        prepend-icon="mdi-paperclip"
        :show-size="1000"
      ></v-file-input>

      <div v-if="busy || progressText" class="mb-3">
        <v-progress-linear :value="percent" color="light-green darken-4" height="10" striped rounded></v-progress-linear>
        <div class="caption mt-1">{{ progressText }}</div>
      </div>
      <v-alert v-if="error" type="error" text dense class="mb-3">{{ error }}</v-alert>

      <div class="d-flex justify-end">
        <v-btn depressed color="green darken-2" dark :loading="busy" :disabled="!files || !files.length" @click="upload">
          Upload <v-icon right>mdi-cloud-upload</v-icon>
        </v-btn>
      </div>
    </v-card-text>
  </v-card>
</template>

<script>
// Direct upload with signed URLs (Amazon S3, hosting server or clinic file server): the website only signs the
// request and later records the file.
import ServicesConst from "@/services/ServicesConst";

export default {
  name: "DirectUploader",
  props: {
    id: { type: [Number, String], required: true },
    storage: { type: String, required: true },
  },
  computed: {
    target() {
      const map = {
        s3: { name: "Amazon S3", icon: "mdi-aws", color: "orange darken-3" },
        server: { name: "the hosting server", icon: "mdi-server", color: "blue darken-3" },
        onprem: { name: "the clinic file server", icon: "mdi-nas", color: "teal darken-3" },
      };
      return map[this.storage] || map.s3;
    },
  },
  data() {
    return {
      categ: { categ_name: "General", id: 1 },
      categs: [],
      comment: "",
      dicom: false,
      files: [],
      clinicMode: false,
      pushToCloud: false,
      cloudTarget: "",
      busy: false,
      percent: 0,
      progressText: "",
      error: "",
    };
  },
  created() {
    // Ph3: on the clinic PC the files stay on its own file server; this switch also sends them online later
    ServicesConst.myApiClient
      .get("clinic-files/mode")
      .then((res) => {
        this.clinicMode = !!res.data.clinic;
        this.pushToCloud = !!res.data.push_default;
        this.cloudTarget = res.data.target === "gdrive" ? "Google Drive" : "online storage";
      })
      .catch(() => {});
    this.$store
      .dispatch("scanResult/getScanCategs")
      .then((res) => {
        const list = (res && res.scanCategs) || [];
        if (Array.isArray(list) && list.length) {
          this.categs = list;
          this.categ = list.find((c) => c.id === 1) || list[0];
        }
      })
      .catch(() => {});
  },
  methods: {
    message(e, fallback) {
      return (e && e.response && e.response.data && (e.response.data.message || e.response.data.error)) || fallback;
    },
    // target: {url, chunked, content_type}. The hosting and clinic servers take the file in 5 MB pieces.
    async send(target, file, type, onProgress) {
      if (!target.chunked) return this.put(target.url, file, type, onProgress);
      const step = 5 * 1024 * 1024;
      let offset = 0;
      do {
        const piece = file.slice(offset, offset + step);
        const url = target.url + "&offset=" + offset + "&total=" + file.size;
        await this.put(url, piece, "application/octet-stream", (loaded) => onProgress(offset + loaded));
        offset += piece.size;
      } while (offset < file.size);
      return null;
    },
    put(url, file, type, onProgress) {
      return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open("PUT", url);
        xhr.setRequestHeader("Content-Type", type);
        xhr.upload.onprogress = (ev) => ev.lengthComputable && onProgress(ev.loaded);
        xhr.onload = () => (xhr.status >= 200 && xhr.status < 300 ? resolve() : reject(new Error("Upload rejected (" + xhr.status + ")")));
        xhr.onerror = () =>
          reject(new Error("Could not reach " + this.target.name + ". Check it is online and allows this website (CORS)."));
        xhr.send(file);
      });
    },
    // DICOM: upload every file to storage, then let the server read the headers and index the study for OHIF.
    async uploadDicom(list) {
      const keys = [];
      let storage = this.storage;
      const total = list.reduce((n, f) => n + f.size, 0) || 1;
      let done = 0;
      for (let i = 0; i < list.length; i += 50) {
        const chunk = list.slice(i, i + 50);
        const { data } = await ServicesConst.myApiClient.post("dicom/presign", {
          request_id: this.id,
          files: chunk.map((f) => ({ name: f.name })),
        });
        storage = data.storage;
        let next = 0;
        const worker = async () => {
          while (next < chunk.length) {
            const k = next++;
            this.progressText = "Uploading " + (i + k + 1) + " of " + list.length;
            await this.send(data.files[k], chunk[k], "application/dicom", () => {});
            done += chunk[k].size;
            this.percent = Math.round((done / total) * 90);
            keys.push({ storage: storage, key: data.files[k].key, name: chunk[k].name });
          }
        };
        await Promise.all([worker(), worker(), worker(), worker()]);
      }
      let registered = 0;
      const problems = [];
      for (let i = 0; i < keys.length; i += 25) {
        this.progressText = "Reading DICOM headers " + Math.min(i + 25, keys.length) + " of " + keys.length;
        try {
          const res = await ServicesConst.myApiClient.post("dicom/register", { request_id: this.id, items: keys.slice(i, i + 25) });
          registered += res.data.registered;
          (res.data.errors || []).forEach((e) => problems.push(e.name + ": " + e.message));
        } catch (e) {
          const d = e.response && e.response.data;
          (d && d.errors ? d.errors : []).forEach((x) => problems.push(x.name + ": " + x.message));
          if (!d || !d.errors) throw e;
        }
        this.percent = 90 + Math.round(((i + 25) / keys.length) * 10);
      }
      this.percent = 100;
      this.progressText = registered + " DICOM image(s) ready to view" + (problems.length ? ". Skipped " + problems.length + " file(s)." : ".");
      if (problems.length) this.error = problems.slice(0, 5).join("  |  ");
      this.files = [];
      this.$emit("saved");
    },
    async upload() {
      const list = Array.from(this.files || []);
      if (!list.length) return;
      if (this.dicom) {
        this.busy = true;
        this.error = "";
        this.percent = 0;
        this.progressText = "Preparing...";
        try {
          await this.uploadDicom(list);
        } catch (e) {
          this.error = this.message(e, "The DICOM upload failed.");
          this.progressText = "";
        } finally {
          this.busy = false;
        }
        return;
      }
      this.busy = true;
      this.error = "";
      this.percent = 0;
      this.progressText = "Preparing...";
      try {
        const { data } = await ServicesConst.myApiClient.post("results/upload/presign", {
          request_id: this.id,
          files: list.map((f) => ({ name: f.name, type: f.type || "application/octet-stream" })),
        });
        const total = list.reduce((n, f) => n + f.size, 0) || 1;
        let done = 0;
        const saved = [];
        for (let i = 0; i < list.length; i++) {
          const f = list[i];
          const target = data.files[i];
          this.progressText = "Uploading " + (i + 1) + " of " + list.length + ": " + f.name;
          await this.send(target, f, target.content_type, (loaded) => {
            this.percent = Math.round(((done + loaded) / total) * 100);
          });
          done += f.size;
          saved.push({ key: target.key, name: f.name });
        }
        this.progressText = "Saving to the request...";
        const res = await ServicesConst.myApiClient.post("results/upload/save", {
          request_id: this.id,
          storage: data.storage,
          file_categ: this.categ,
          comment: this.comment || "",
          push_to_cloud: this.clinicMode ? this.pushToCloud : undefined,
          files: saved,
        });
        this.percent = 100;
        this.progressText = res.data.message || "Done";
        this.files = [];
        this.comment = "";
        this.$emit("saved");
      } catch (e) {
        this.error = this.message(e, "The upload failed.");
        this.progressText = "";
      } finally {
        this.busy = false;
      }
    },
  },
};
</script>
