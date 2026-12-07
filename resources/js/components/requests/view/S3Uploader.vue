<template>
  <v-card outlined class="gdv-admin rounded-lg">
    <v-card-title class="subtitle-1 font-weight-medium py-2">
      <v-icon left color="orange darken-3">mdi-aws</v-icon>
      Upload results to Amazon S3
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
// Browser -> S3 upload with presigned URLs: the server only signs the request and later records the file.
import ServicesConst from "@/services/ServicesConst";

export default {
  name: "S3Uploader",
  props: {
    id: { type: [Number, String], required: true },
  },
  data() {
    return {
      categ: { categ_name: "General", id: 1 },
      categs: [],
      comment: "",
      dicom: false,
      files: [],
      busy: false,
      percent: 0,
      progressText: "",
      error: "",
    };
  },
  created() {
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
    put(url, file, type, onProgress) {
      return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open("PUT", url);
        xhr.setRequestHeader("Content-Type", type);
        xhr.upload.onprogress = (ev) => ev.lengthComputable && onProgress(ev.loaded);
        xhr.onload = () => (xhr.status >= 200 && xhr.status < 300 ? resolve() : reject(new Error("Upload rejected (" + xhr.status + ")")));
        xhr.onerror = () =>
          reject(new Error("Could not reach S3. Check the bucket's CORS settings allow this website."));
        xhr.send(file);
      });
    },
    // DICOM: upload every file to storage, then let the server read the headers and index the study for OHIF.
    async uploadDicom(list) {
      const keys = [];
      const total = list.reduce((n, f) => n + f.size, 0) || 1;
      let done = 0;
      for (let i = 0; i < list.length; i += 50) {
        const chunk = list.slice(i, i + 50);
        const { data } = await ServicesConst.myApiClient.post("dicom/presign", {
          request_id: this.id,
          files: chunk.map((f) => ({ name: f.name })),
        });
        let next = 0;
        const worker = async () => {
          while (next < chunk.length) {
            const k = next++;
            this.progressText = "Uploading " + (i + k + 1) + " of " + list.length;
            await this.put(data.files[k].url, chunk[k], "application/dicom", () => {});
            done += chunk[k].size;
            this.percent = Math.round((done / total) * 90);
            keys.push({ storage: "s3", key: data.files[k].key, name: chunk[k].name });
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
        const { data } = await ServicesConst.myApiClient.post("results/s3/presign", {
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
          await this.put(target.url, f, target.content_type, (loaded) => {
            this.percent = Math.round(((done + loaded) / total) * 100);
          });
          done += f.size;
          saved.push({ key: target.key, name: f.name });
        }
        this.progressText = "Saving to the request...";
        const res = await ServicesConst.myApiClient.post("results/s3/save", {
          request_id: this.id,
          file_categ: this.categ,
          comment: this.comment || "",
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
