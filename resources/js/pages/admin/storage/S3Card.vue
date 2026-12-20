<template>
  <div class="gds-card s3card pa-4 mt-6">
    <div class="d-flex align-center flex-wrap s3card__head">
      <v-avatar size="44" color="orange lighten-5" class="mr-3">
        <v-icon color="orange darken-3">mdi-aws</v-icon>
      </v-avatar>
      <div class="flex-grow-1 s3card__title">
        <div class="gds-h2">Amazon S3 connection</div>
        <div class="gds-caption">Where the app finds your bucket. Owners only. Saved keys are kept encrypted and are never shown again.</div>
      </div>
      <v-chip v-if="!loading && !forbidden" small label :color="chip.color" :text-color="chip.text" class="s3card__chip">
        <v-icon left x-small>{{ chip.icon }}</v-icon>{{ chip.label }}
      </v-chip>
    </div>

    <div v-if="loading" class="mt-4" aria-busy="true"><gds-skeleton type="lines" :rows="3" /></div>
    <v-alert v-else-if="loadError" type="error" text dense class="mt-4 mb-0">{{ loadError }}</v-alert>

    <template v-else-if="!forbidden">
      <v-alert v-if="state.decrypt_failed" type="warning" text dense class="mt-4 mb-0">{{ state.message }}</v-alert>

      <v-form class="mt-4" @submit.prevent="save">
        <v-row dense>
          <v-col cols="12" md="6">
            <v-text-field v-model="form.bucket" label="Bucket name" outlined dense :error-messages="err('bucket')" hint="Copy it from the S3 console, for example my-clinic-scans" persistent-hint autocomplete="off" spellcheck="false" />
          </v-col>
          <v-col cols="12" md="6">
            <v-combobox v-model="form.region" :items="regions" label="Region" outlined dense :error-messages="err('region')" hint="Pick one or type it, for example eu-north-1" persistent-hint autocomplete="off" />
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field v-model="form.key" label="Access key id" outlined dense :error-messages="err('key')" :placeholder="keyPlaceholder" :hint="state.key_hint ? 'Leave blank to keep the saved key (ends with ' + state.key_hint + ')' : 'Starts with AKIA...'" persistent-hint autocomplete="off" spellcheck="false" />
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              v-model="form.secret"
              label="Secret access key"
              outlined
              dense
              :type="showSecret ? 'text' : 'password'"
              :append-icon="showSecret ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
              :error-messages="err('secret')"
              :placeholder="state.has_secret ? 'Saved - leave blank to keep it' : ''"
              :hint="state.has_secret ? 'A secret is saved. Leave blank to keep it.' : 'Shown only once by AWS when the key is created'"
              persistent-hint
              autocomplete="new-password"
              spellcheck="false"
              @click:append="showSecret = !showSecret"
            />
          </v-col>
        </v-row>

        <v-expansion-panels flat class="s3card__adv mt-2">
          <v-expansion-panel>
            <v-expansion-panel-header class="px-0">Advanced (only for S3-compatible storage)</v-expansion-panel-header>
            <v-expansion-panel-content>
              <v-text-field v-model="form.endpoint" label="Endpoint address" outlined dense :error-messages="err('endpoint')" hint="Leave empty for Amazon S3" persistent-hint autocomplete="off" spellcheck="false" />
              <v-checkbox v-model="form.path_style" dense hide-details label="Use path-style addresses (needed by most S3-compatible servers)" class="mt-2" />
            </v-expansion-panel-content>
          </v-expansion-panel>
        </v-expansion-panels>

        <div class="d-flex flex-wrap align-center mt-4 s3card__actions">
          <v-btn color="primary" depressed type="submit" :loading="saving"><v-icon left>mdi-content-save-outline</v-icon>Save</v-btn>
          <v-btn outlined :loading="testing" @click="runTest"><v-icon left>mdi-connection</v-icon>Test connection</v-btn>
          <v-btn v-if="state.source === 'app'" text color="red darken-1" :loading="removing" @click="confirmRemove = true">
            <v-icon left>mdi-delete-outline</v-icon>Remove saved settings
          </v-btn>
        </div>
        <p class="gds-caption mt-2 mb-0">Test connection uses what is typed above, so you can try the settings before saving them.</p>
      </v-form>

      <v-alert v-if="note" :type="note.type" text dense class="mt-4 mb-0">{{ note.text }}</v-alert>

      <!-- the checklist -->
      <div v-if="checks" class="mt-4" role="status">
        <v-alert :type="allOk ? 'success' : 'error'" text dense class="mb-3">
          {{ allOk ? (hasWarn ? "Everything needed works. One item (orange) could not be checked." : "Everything needed works.") : "Some checks did not pass. Fix the red items, then test again." }}
        </v-alert>
        <ul class="s3card__checks">
          <li v-for="c in checks" :key="c.id" class="s3card__check">
            <v-icon :color="iconColor(c.status)" class="s3card__icon">{{ icon(c.status) }}</v-icon>
            <div class="s3card__body">
              <div class="font-weight-medium">{{ c.label }}</div>
              <div class="s3card__msg">{{ c.message }}</div>
              <div v-if="c.fix && c.status !== 'ok'" class="s3card__fix"><v-icon x-small class="mr-1">mdi-wrench-outline</v-icon>{{ c.fix }}</div>
            </div>
          </li>
        </ul>
      </div>

      <!-- what to paste into AWS -->
      <v-expansion-panels flat class="s3card__help mt-4" multiple>
        <v-expansion-panel>
          <v-expansion-panel-header>IAM policy to give the access key (least privilege)</v-expansion-panel-header>
          <v-expansion-panel-content>
            <p class="gds-caption">In AWS open IAM &gt; Users &gt; your user &gt; Add permissions &gt; Create inline policy &gt; JSON, and paste this. It only allows this bucket ({{ bucketShown }}). The <code>s3:GetBucketCors</code> line is optional; it lets Test connection check the CORS rule.</p>
            <guide-code :code="policy" label="IAM policy (JSON)" />
          </v-expansion-panel-content>
        </v-expansion-panel>
        <v-expansion-panel>
          <v-expansion-panel-header>CORS rule for the bucket</v-expansion-panel-header>
          <v-expansion-panel-content>
            <p class="gds-caption">In the S3 console open the bucket &gt; Permissions &gt; Cross-origin resource sharing (CORS) &gt; Edit, and paste this. It lets browsers on this site ({{ origin }}) upload files and open large files in pieces. Keep <strong>Block all public access</strong> ON; the app opens files with short-lived signed links.</p>
            <guide-code :code="cors" label="CORS configuration (JSON)" />
          </v-expansion-panel-content>
        </v-expansion-panel>
      </v-expansion-panels>

      <v-dialog v-model="confirmRemove" max-width="440">
        <v-card>
          <v-card-title class="text-h6">Remove the saved S3 settings?</v-card-title>
          <v-card-text>
            The bucket, region and keys saved here are deleted. The app then uses the values in the server file (.env) if there are any; otherwise Amazon S3 shows as not configured. Files already in the bucket are not touched.
          </v-card-text>
          <v-card-actions>
            <v-spacer />
            <v-btn text @click="confirmRemove = false">Cancel</v-btn>
            <v-btn color="red darken-1" dark depressed :loading="removing" @click="remove">Remove</v-btn>
          </v-card-actions>
        </v-card>
      </v-dialog>
    </template>
  </div>
</template>

<script>
import ServicesConst from "@/services/ServicesConst";
import GuideCode from "@/components/admin/GuideCode.vue";

const REGIONS = [
  "eu-north-1", "eu-west-1", "eu-west-2", "eu-west-3", "eu-central-1", "eu-south-1", "eu-south-2", "eu-central-2",
  "me-south-1", "me-central-1", "il-central-1", "af-south-1",
  "us-east-1", "us-east-2", "us-west-1", "us-west-2", "ca-central-1", "sa-east-1",
  "ap-south-1", "ap-south-2", "ap-southeast-1", "ap-southeast-2", "ap-southeast-3", "ap-northeast-1", "ap-northeast-2", "ap-northeast-3", "ap-east-1",
];

export default {
  name: "S3Card",
  components: { GuideCode },
  data() {
    return {
      loading: true,
      loadError: "",
      forbidden: false,
      state: { source: "none", key_hint: null, has_secret: false, decrypt_failed: false },
      form: { bucket: "", region: "", key: "", secret: "", endpoint: "", path_style: false },
      errors: {},
      showSecret: false,
      saving: false,
      testing: false,
      removing: false,
      confirmRemove: false,
      note: null,
      checks: null,
      allOk: false,
      regions: REGIONS,
    };
  },
  computed: {
    origin() {
      return window.location.origin;
    },
    bucketShown() {
      return this.form.bucket || "your-bucket-name";
    },
    keyPlaceholder() {
      return this.state.key_hint ? "Saved - ends with " + this.state.key_hint : "";
    },
    hasWarn() {
      return (this.checks || []).some((c) => c.status === "warn");
    },
    chip() {
      if (this.state.source === "app") return { label: "Saved in the app", color: "green lighten-5", text: "green darken-3", icon: "mdi-check-circle-outline" };
      if (this.state.source === "env") return { label: "Configured from the server file", color: "blue lighten-5", text: "blue darken-3", icon: "mdi-file-cog-outline" };
      return { label: "Not configured", color: "orange lighten-5", text: "orange darken-3", icon: "mdi-alert-outline" };
    },
    policy() {
      const b = this.bucketShown;
      return JSON.stringify(
        {
          Version: "2012-10-17",
          Statement: [
            {
              Sid: "BucketLevel",
              Effect: "Allow",
              Action: ["s3:ListBucket", "s3:GetBucketLocation", "s3:ListBucketMultipartUploads", "s3:GetBucketCors"],
              Resource: "arn:aws:s3:::" + b,
            },
            {
              Sid: "ObjectLevel",
              Effect: "Allow",
              Action: ["s3:PutObject", "s3:GetObject", "s3:DeleteObject", "s3:AbortMultipartUpload", "s3:ListMultipartUploadParts"],
              Resource: "arn:aws:s3:::" + b + "/*",
            },
          ],
        },
        null,
        2
      );
    },
    cors() {
      return JSON.stringify(
        [
          {
            AllowedOrigins: [this.origin],
            AllowedMethods: ["GET", "HEAD", "PUT"],
            AllowedHeaders: ["Range", "*"],
            ExposeHeaders: ["Content-Range", "Accept-Ranges", "Content-Length", "ETag"],
            MaxAgeSeconds: 3000,
          },
        ],
        null,
        2
      );
    },
  },
  created() {
    this.load();
  },
  methods: {
    err(f) {
      return this.errors[f] || [];
    },
    icon(s) {
      return { ok: "mdi-check-circle", fail: "mdi-close-circle", warn: "mdi-alert-circle", skip: "mdi-minus-circle-outline", info: "mdi-information" }[s] || "mdi-help-circle";
    },
    iconColor(s) {
      return { ok: "green darken-1", fail: "red darken-1", warn: "orange darken-1", skip: "grey", info: "blue" }[s] || "grey";
    },
    apply(d) {
      this.state = d;
      this.form.bucket = d.bucket || "";
      this.form.region = d.region || "";
      this.form.endpoint = d.endpoint || "";
      this.form.path_style = !!d.path_style;
      this.form.key = "";
      this.form.secret = "";
    },
    load() {
      this.loading = true;
      ServicesConst.myApiClient
        .get("storage-settings/s3")
        .then((res) => this.apply(res.data))
        .catch((e) => {
          if (e.response && e.response.status === 403) this.forbidden = true;
          else this.loadError = (e.response && e.response.data && e.response.data.message) || "Could not load the Amazon S3 settings.";
        })
        .finally(() => {
          this.loading = false;
        });
    },
    payload() {
      return {
        bucket: (this.form.bucket || "").trim(),
        region: (this.form.region || "").trim(),
        key: (this.form.key || "").trim(),
        secret: (this.form.secret || "").trim(),
        endpoint: (this.form.endpoint || "").trim(),
        path_style: !!this.form.path_style,
      };
    },
    failText(e, fallback) {
      const d = e.response && e.response.data;
      this.errors = (d && d.errors) || {};
      return (d && d.message) || fallback;
    },
    save() {
      this.saving = true;
      this.note = null;
      this.errors = {};
      ServicesConst.myApiClient
        .put("storage-settings/s3", this.payload())
        .then((res) => {
          this.apply(res.data);
          this.note = { type: "success", text: res.data.message + " Press Test connection to check it." };
          this.$emit("changed");
        })
        .catch((e) => {
          this.note = { type: "error", text: this.failText(e, "Could not save the settings.") };
        })
        .finally(() => {
          this.saving = false;
        });
    },
    runTest() {
      this.testing = true;
      this.note = null;
      this.errors = {};
      this.checks = null;
      ServicesConst.myApiClient
        .post("storage-settings/s3/test", Object.assign(this.payload(), { origin: this.origin }))
        .then((res) => {
          this.checks = res.data.checks;
          this.allOk = !!res.data.all_ok;
        })
        .catch((e) => {
          this.note = { type: "error", text: this.failText(e, "The test could not run.") };
        })
        .finally(() => {
          this.testing = false;
        });
    },
    remove() {
      this.removing = true;
      this.note = null;
      ServicesConst.myApiClient
        .delete("storage-settings/s3")
        .then((res) => {
          this.apply(res.data);
          this.checks = null;
          this.note = { type: "success", text: res.data.message };
          this.$emit("changed");
        })
        .catch((e) => {
          this.note = { type: "error", text: this.failText(e, "Could not remove the settings.") };
        })
        .finally(() => {
          this.removing = false;
          this.confirmRemove = false;
        });
    },
  },
};
</script>

<style>
.s3card__head { gap: 8px; }
.s3card__title { min-width: 200px; }
.s3card__actions { gap: 8px; }
.s3card__checks { list-style: none; margin: 0; padding: 0; }
.s3card__check { display: flex; align-items: flex-start; gap: 10px; padding: 10px 0; border-bottom: 1px solid #eceff1; }
.s3card__check:last-child { border-bottom: 0; }
.s3card__icon { flex: 0 0 auto; }
.s3card__body { min-width: 0; overflow-wrap: anywhere; }
.s3card__msg { font-size: 13px; color: #455a64; }
.s3card__fix { font-size: 13px; color: #8d4b00; margin-top: 2px; }
.s3card__help .v-expansion-panel,
.s3card__adv .v-expansion-panel { background: transparent !important; border-top: 1px solid #eceff1; }
.s3card__help .v-expansion-panel-content__wrap,
.s3card__adv .v-expansion-panel-content__wrap { padding-left: 0; padding-right: 0; }
</style>
