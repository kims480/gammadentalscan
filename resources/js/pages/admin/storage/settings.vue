<template>
  <div class="gds-page">
    <gds-page-header
      title="Storage settings"
      subtitle="Choose where new scan result files are stored"
      icon="mdi-swap-horizontal-circle-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Storage' }, { text: 'Settings' }]"
    />

    <div v-if="loading" class="gds-card pa-4" aria-busy="true">
      <gds-skeleton type="lines" :rows="4" />
    </div>

    <div v-else-if="loadError" class="gds-card pa-4">
      <gds-error-state title="Could not load the storage settings" :message="loadError" retry-text="Retry" @retry="load" />
    </div>

    <template v-else>
      <v-alert text type="info" dense border="left" class="mb-4">
        The choice applies to <strong>new uploads only</strong>. Files that are already saved stay where they are and
        keep opening normally, whichever storage is selected.
      </v-alert>

      <v-row>
        <v-col v-for="o in options" :key="o.id" cols="12" md="6">
          <div
            class="gds-card storage-option pa-4"
            :class="{ 'storage-option--active': driver === o.id }"
            role="radio"
            :aria-checked="driver === o.id ? 'true' : 'false'"
            tabindex="0"
            @click="choose(o.id)"
            @keydown.enter.prevent="choose(o.id)"
            @keydown.space.prevent="choose(o.id)"
          >
            <div class="d-flex align-center mb-2">
              <v-avatar size="44" :color="o.tint" class="mr-3">
                <v-icon :color="o.color">{{ o.icon }}</v-icon>
              </v-avatar>
              <div class="flex-grow-1">
                <div class="gds-h2">{{ o.title }}</div>
                <div class="gds-caption">{{ o.caption }}</div>
              </div>
              <v-chip v-if="driver === o.id" small color="green darken-2" dark label>
                <v-icon left x-small>mdi-check</v-icon>Active
              </v-chip>
            </div>
            <ul class="storage-option__list">
              <li v-for="line in o.lines" :key="line">{{ line }}</li>
            </ul>
            <div v-if="o.id === 's3'" class="mt-3">
              <v-chip v-if="s3.configured" small label color="green lighten-5" text-color="green darken-3">
                <v-icon left x-small>mdi-check-circle-outline</v-icon>
                Credentials found - {{ s3.bucket }} ({{ s3.region }})
              </v-chip>
              <v-chip v-else small label color="orange lighten-5" text-color="orange darken-3">
                <v-icon left x-small>mdi-alert-outline</v-icon>
                Not configured on the server yet
              </v-chip>
            </div>
          </div>
        </v-col>
      </v-row>

      <div class="d-flex flex-wrap align-center mt-4" style="gap: 8px">
        <v-btn color="primary" depressed :loading="saving" :disabled="driver === saved" @click="save">
          <v-icon left>mdi-content-save-outline</v-icon>Save choice
        </v-btn>
        <v-btn outlined :loading="testing" @click="test">
          <v-icon left>mdi-connection</v-icon>Test S3 connection
        </v-btn>
        <span v-if="driver !== saved" class="gds-caption">Unsaved change</span>
      </div>

      <v-alert v-if="result" :type="result.ok ? 'success' : 'error'" text dense class="mt-4 mb-0">
        {{ result.message }}
      </v-alert>
    </template>
  </div>
</template>

<script>
import ServicesConst from "@/services/ServicesConst";

export default {
  name: "AdminStorageSettings",
  data() {
    return {
      loading: true,
      loadError: "",
      saving: false,
      testing: false,
      saved: "gdrive",
      driver: "gdrive",
      s3: { configured: false, bucket: null, region: null },
      result: null,
      options: [
        {
          id: "gdrive",
          title: "Google Drive",
          caption: "Files go to the clinic's Google Drive folder",
          icon: "mdi-google-drive",
          color: "green darken-2",
          tint: "green lighten-5",
          lines: [
            "Uploaded from the browser after signing in with Google",
            "Needs the admin to sign in to Google each session",
            "Sharing is controlled with Drive links",
          ],
        },
        {
          id: "s3",
          title: "Amazon S3",
          caption: "Files go to a private AWS S3 bucket",
          icon: "mdi-aws",
          color: "orange darken-3",
          tint: "orange lighten-5",
          lines: [
            "No Google sign-in; uploads go straight to the bucket",
            "Large scans do not pass through the web server",
            "Files stay private and open through short-lived secure links",
          ],
        },
      ],
    };
  },
  created() {
    this.load();
  },
  methods: {
    apply(d) {
      this.saved = d.driver;
      this.driver = d.driver;
      this.s3 = d.s3 || this.s3;
    },
    load() {
      this.loading = true;
      this.loadError = "";
      ServicesConst.myApiClient
        .get("storage-settings")
        .then((res) => this.apply(res.data))
        .catch((e) => {
          this.loadError = (e.response && e.response.data && e.response.data.message) || "Please try again.";
        })
        .finally(() => {
          this.loading = false;
        });
    },
    choose(id) {
      this.driver = id;
      this.result = null;
    },
    save() {
      this.saving = true;
      this.result = null;
      ServicesConst.myApiClient
        .put("storage-settings", { driver: this.driver })
        .then((res) => {
          this.apply(res.data);
          this.result = { ok: true, message: res.data.message };
        })
        .catch((e) => {
          this.result = {
            ok: false,
            message: (e.response && e.response.data && e.response.data.message) || "Could not save the setting.",
          };
          this.driver = this.saved;
        })
        .finally(() => {
          this.saving = false;
        });
    },
    test() {
      this.testing = true;
      this.result = null;
      ServicesConst.myApiClient
        .post("storage-settings/test")
        .then((res) => {
          this.result = { ok: true, message: res.data.message };
        })
        .catch((e) => {
          this.result = {
            ok: false,
            message: (e.response && e.response.data && e.response.data.message) || "The connection test failed.",
          };
        })
        .finally(() => {
          this.testing = false;
        });
    },
  },
};
</script>

<style>
.storage-option {
  cursor: pointer;
  height: 100%;
  border: 2px solid transparent;
  transition: border-color 0.15s, box-shadow 0.15s;
}
.storage-option:hover,
.storage-option:focus-visible {
  border-color: #c8e6c9;
  outline: none;
}
.storage-option--active {
  border-color: #2e7d32;
}
.storage-option__list {
  margin: 0;
  padding-left: 18px;
  font-size: 13px;
  color: #455a64;
}
</style>
