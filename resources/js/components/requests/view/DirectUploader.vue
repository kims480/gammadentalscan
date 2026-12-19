<template>
  <v-card outlined class="gdv-admin rounded-lg">
    <v-card-title class="subtitle-1 font-weight-medium py-2">
      <v-icon left :color="target.color">{{ target.icon }}</v-icon>
      Upload results to {{ target.name }}
      <v-spacer></v-spacer>
      <v-chip small label :color="netChip.color" text-color="white">
        <v-icon left x-small>{{ netChip.icon }}</v-icon>
        {{ netChip.text }}
      </v-chip>
    </v-card-title>
    <v-divider></v-divider>
    <v-card-text>
      <upload-destinations :disabled="busy" class="mb-1" />
      <v-checkbox
        v-model="dicom"
        dense
        hide-details
        color="indigo"
        class="mt-0 mb-3"
        label="These are DICOM images (.dcm) - open them in the viewer"
      ></v-checkbox>
      <v-alert v-if="dicom" type="info" text dense class="mb-3 caption">
        DICOM images are saved to the default storage of this server{{ dest.clinic ? " (the clinic file server)" : "" }} and read by the viewer from there.
      </v-alert>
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

      <div v-if="dicomBusy" class="mb-3">
        <v-progress-linear :value="percent" color="light-green darken-4" height="10" striped rounded></v-progress-linear>
        <div class="caption mt-1">{{ progressText }}</div>
      </div>

      <upload-items v-if="items.length" :items="items" :busy="busy" @retry="retry" @cancel="cancelItem" />
      <v-alert v-if="error" type="error" text dense class="mb-3">{{ error }}</v-alert>

      <div class="d-flex justify-end">
        <v-btn depressed color="green darken-2" dark :loading="busy" :disabled="!files || !files.length || !!blocked" data-test="upload-btn" @click="upload">
          Upload <v-icon right>mdi-cloud-upload</v-icon>
        </v-btn>
      </div>
    </v-card-text>
  </v-card>
</template>

<script>
// Direct upload with signed URLs (Amazon S3, hosting server, clinic file server): the website only signs the
// request and later records the file. Every file is its own transfer in the Upload monitor, saved as soon as it
// has arrived, and a failed one keeps a Retry button (never a silent 0%).
import ServicesConst from "@/services/ServicesConst";
import UploadDestinations from "@/components/uploads/UploadDestinations.vue";
import UploadItems from "@/components/uploads/UploadItems.vue";
import { dest, DESTINATIONS, Uploads, apiStorage, apiMessage, isNetworkError, reportLater } from "@/services/uploads";

let seq = 0;

export default {
  name: "DirectUploader",
  components: { UploadDestinations, UploadItems },
  props: {
    id: { type: [Number, String], required: true },
    storage: { type: String, required: true },
  },
  data() {
    return {
      dest,
      categ: { categ_name: "General", id: 1 },
      categs: [],
      comment: "",
      dicom: false,
      files: [],
      busy: false,
      dicomBusy: false,
      percent: 0,
      progressText: "",
      error: "",
      items: [],
    };
  },
  computed: {
    // the storage name the API wants: what the person chose in "Save to", else what the page was opened with
    apiStore() {
      return this.dicom ? this.storage : apiStorage(dest.saveTo) || this.storage;
    },
    target() {
      const d = DESTINATIONS[this.dicom ? (dest.clinic ? "clinic" : this.storage) : dest.saveTo || (this.storage === "server" && dest.clinic ? "clinic" : this.storage)] || DESTINATIONS.s3;
      return { name: d.label, icon: d.icon, color: d.color };
    },
    netChip() {
      if (!dest.online) return dest.clinic ? { color: "orange darken-2", icon: "mdi-wifi-off", text: "Offline - saving at the clinic" } : { color: "red darken-1", icon: "mdi-wifi-off", text: "Offline" };
      return { color: "green darken-2", icon: "mdi-cloud-check-outline", text: "Connected" };
    },
    blocked() {
      // from the online address nothing can be sent without the internet; the branch PC address still can
      if (!dest.clinic && !dest.online) return "You are offline, so files cannot be uploaded from this page.";
      return "";
    },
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
      return apiMessage(e, fallback);
    },
    // target: {url, chunked, content_type}. The hosting and clinic servers take the file in 5 MB pieces.
    async send(target, file, type, onProgress, it) {
      if (!target.chunked) return this.put(target.url, file, type, onProgress, it);
      const step = 5 * 1024 * 1024;
      let offset = 0;
      do {
        const piece = file.slice(offset, offset + step);
        const url = target.url + "&offset=" + offset + "&total=" + file.size;
        await this.put(url, piece, "application/octet-stream", (loaded) => onProgress(offset + loaded), it);
        offset += piece.size;
      } while (offset < file.size);
      return null;
    },
    put(url, file, type, onProgress, it) {
      return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        if (it) it.xhr = xhr;
        xhr.open("PUT", url);
        xhr.setRequestHeader("Content-Type", type);
        xhr.upload.onprogress = (ev) => ev.lengthComputable && onProgress(ev.loaded);
        xhr.onload = () => (xhr.status >= 200 && xhr.status < 300 ? resolve() : reject(new Error("Upload rejected (" + xhr.status + ")")));
        const lost = () => {
          const err = new Error("Lost the connection to " + this.target.name + ". Check the network, then press Retry.");
          err.network = true;
          reject(err);
        };
        xhr.onerror = lost;
        xhr.ontimeout = lost;
        xhr.onabort = () => reject(Object.assign(new Error("Canceled"), { canceled: true }));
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
      if (!list.length || this.blocked) return;
      this.error = "";
      if (this.dicom) {
        this.busy = this.dicomBusy = true;
        this.percent = 0;
        this.progressText = "Preparing...";
        try {
          await this.uploadDicom(list);
        } catch (e) {
          this.error = isNetworkError(e) || (e && e.network) ? "Lost the connection. Check the network and upload again." : this.message(e, "The DICOM upload failed.");
          this.progressText = "";
        } finally {
          this.busy = this.dicomBusy = false;
        }
        return;
      }
      this.busy = true;
      const destination = dest.saveTo || (dest.clinic ? "clinic" : this.storage);
      let jobs = [];
      try {
        jobs = await Uploads.create(this.id, destination, list);
      } catch (e) {
        this.busy = false;
        this.error = isNetworkError(e) ? "Cannot reach the server. Check the connection and try again." : this.message(e, "Could not start the upload.");
        return;
      }
      this.items = list.map((f, i) => ({
        uid: ++seq, file: f, name: f.name, size: f.size, state: "queued", percent: 0, error: "", job: jobs[i] || null,
        xhr: null, lastReport: 0, canceled: false, after: "saved",
      }));
      this.files = [];
      let saved = 0;
      for (const it of this.items) {
        if (it.canceled) continue;
        if (await this.runItem(it)) saved++;
      }
      this.busy = false;
      if (saved) {
        this.comment = "";
        this.$emit("saved");
      }
    },
    async runItem(it) {
      it.state = "uploading";
      it.percent = 0;
      it.error = "";
      it.canceled = false;
      try {
        if (it.job) await Uploads.report(it.job.id, { status: "uploading" }).catch(() => {});
        const { data } = await ServicesConst.myApiClient.post(
          "results/upload/presign",
          { request_id: this.id, storage: this.apiStore, files: [{ name: it.name, type: it.file.type || "application/octet-stream" }] },
          { localLoading: true, silent: true }
        );
        const t = data.files[0];
        await this.send(t, it.file, t.content_type, (loaded) => this.onBytes(it, loaded), it);
        it.state = "saving";
        it.percent = 100;
        const copy = dest.clinic ? dest.copyTo : undefined;
        const res = await ServicesConst.myApiClient.post(
          "results/upload/save",
          {
            request_id: this.id,
            storage: data.storage,
            file_categ: this.categ,
            comment: this.comment || "",
            push_target: copy,
            files: [{ key: t.key, name: it.name, job_id: it.job ? it.job.id : undefined }],
          },
          { localLoading: true, silent: true }
        );
        it.state = "done";
        it.after = dest.clinic
          ? "saved on the clinic file server" + (copy && copy !== "none" ? "; copy to " + DESTINATIONS[copy].label + " queued" : "")
          : "saved to " + this.target.name;
        return !!res;
      } catch (e) {
        if (it.canceled || (e && e.canceled)) {
          it.state = "canceled";
          return false;
        }
        it.state = "failed";
        it.error = isNetworkError(e) || (e && e.network) ? "Lost the connection. Check the network, then press Retry." : this.message(e, (e && e.message) || "The upload failed.");
        if (it.job) reportLater(it.job.id, { status: "failed", error: it.error });
        return false;
      }
    },
    // throttled: the live numbers go to the server about every 1.5 s (never to the synced table)
    onBytes(it, loaded) {
      it.percent = Math.min(99, Math.round((loaded / (it.size || 1)) * 100));
      const now = Date.now();
      if (!it.job || now - it.lastReport < 1500) return;
      it.lastReport = now;
      Uploads.progress(it.job.id, loaded)
        .then((r) => {
          if (r && r.cancel && it.xhr) {
            it.canceled = true;
            it.xhr.abort();
          }
        })
        .catch(() => {});
    },
    cancelItem(it) {
      it.canceled = true;
      if (it.job) Uploads.cancel(it.job.id).catch(() => {});
      if (it.xhr && it.state === "uploading") it.xhr.abort();
      else it.state = "canceled";
    },
    async retry(it) {
      if (this.busy) return;
      this.busy = true;
      this.error = "";
      if (it.job) await Uploads.retry(it.job.id).catch(() => {});
      const ok = await this.runItem(it);
      this.busy = false;
      if (ok) this.$emit("saved");
    },
  },
};
</script>

