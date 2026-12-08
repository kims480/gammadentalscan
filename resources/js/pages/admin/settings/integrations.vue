<template>
  <div class="gds-page">
    <gds-page-header
      title="Integrations"
      subtitle="Keys and settings for storage and messaging"
      icon="mdi-connection"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Administration' }, { text: 'Integrations' }]"
    >
      <template #primary>
        <v-btn color="primary" outlined :to="{ name: 'storage-settings' }">
          <v-icon left>mdi-swap-horizontal-circle-outline</v-icon>Choose active storage
        </v-btn>
      </template>
    </gds-page-header>

    <div v-if="loading" class="gds-card pa-4"><gds-skeleton type="lines" :rows="6" /></div>
    <div v-else-if="loadError" class="gds-card pa-4">
      <gds-error-state title="Could not load the settings" :message="loadError" retry-text="Retry" @retry="load" />
    </div>

    <template v-else>
      <v-alert text type="info" dense border="left" class="mb-4">
        Passwords and keys are stored encrypted and are never shown again. Leave a secret box empty to keep the saved one.
        An empty setting falls back to the server's own configuration.
      </v-alert>
      <v-row>
        <v-col v-for="g in groups" :key="g.id" cols="12" lg="6" xl="4">
          <form class="gds-card pa-4 int-card" :data-group="g.id" @submit.prevent="save(g)">
            <div class="d-flex align-center mb-3">
              <v-avatar size="40" :color="g.tint" class="mr-3"><v-icon :color="g.color">{{ g.icon }}</v-icon></v-avatar>
              <div class="flex-grow-1">
                <div class="gds-h2">{{ g.title }}</div>
                <div class="gds-caption">{{ g.caption }}</div>
              </div>
              <v-chip small label :color="ready[g.id] ? 'green lighten-5' : 'grey lighten-3'" :text-color="ready[g.id] ? 'green darken-3' : 'grey darken-2'">
                {{ ready[g.id] ? "Ready" : "Not set up" }}
              </v-chip>
            </div>

            <template v-for="f in g.fields">
              <v-switch
                v-if="f.type === 'switch'"
                :key="f.id"
                v-model="form[g.id][f.id]"
                true-value="1"
                false-value="0"
                :label="f.label"
                dense
                hide-details
                class="mt-0 mb-3"
              ></v-switch>
              <v-select
                v-else-if="f.type === 'select'"
                v-show="visible(g, f)"
                :key="f.id"
                v-model="form[g.id][f.id]"
                :items="f.items"
                :label="f.label"
                dense
                outlined
                hide-details
                class="mb-3"
              ></v-select>
              <v-text-field
                v-else
                v-show="visible(g, f)"
                :key="f.id"
                v-model="form[g.id][f.id]"
                :label="f.label"
                :type="meta(g.id, f.id).secret ? 'password' : 'text'"
                :placeholder="meta(g.id, f.id).secret && meta(g.id, f.id).set ? '•••••••• saved' : f.placeholder || ''"
                :hint="f.hint"
                :persistent-hint="!!f.hint"
                :hide-details="!f.hint && !errors[g.id + '.' + f.id]"
                :error-messages="errors[g.id + '.' + f.id]"
                persistent-placeholder
                autocomplete="new-password"
                dense
                outlined
                class="mb-3"
              ></v-text-field>
            </template>

            <div v-if="g.test" class="d-flex align-center mb-2" style="gap: 8px">
              <v-text-field v-if="g.test === 'to'" v-model="testTo[g.id]" :label="g.testLabel" dense outlined hide-details></v-text-field>
              <v-btn small outlined :loading="busy === g.id + ':test'" @click="test(g)">
                <v-icon left small>mdi-send-check-outline</v-icon>{{ g.test === "to" ? "Send test" : "Test connection" }}
              </v-btn>
            </div>
            <v-alert v-if="result[g.id]" :type="result[g.id].ok ? 'success' : 'error'" text dense class="mb-2">{{ result[g.id].message }}</v-alert>
            <div class="d-flex justify-end">
              <v-btn type="submit" small depressed color="green darken-2" dark :loading="busy === g.id">
                <v-icon left small>mdi-content-save-outline</v-icon>Save {{ g.title }}
              </v-btn>
            </div>
          </form>
        </v-col>
      </v-row>
    </template>
  </div>
</template>

<script>
import ServicesConst from "@/services/ServicesConst";

const GROUPS = [
  {
    id: "email", title: "Email", caption: "Used to send results and notifications", icon: "mdi-email-outline", color: "blue darken-2", tint: "blue lighten-5",
    test: "to", testLabel: "Send a test to (email)",
    fields: [
      { id: "host", label: "SMTP host", placeholder: "smtp.hostinger.com" },
      { id: "port", label: "Port", placeholder: "465" },
      { id: "encryption", label: "Encryption", type: "select", items: [{ text: "SSL", value: "ssl" }, { text: "TLS", value: "tls" }] },
      { id: "username", label: "User name" },
      { id: "password", label: "Password" },
      { id: "from_address", label: "From address" },
      { id: "from_name", label: "From name", placeholder: "Gamma Dental Scan" },
    ],
  },
  {
    id: "whatsapp", title: "WhatsApp", caption: "Meta WhatsApp Cloud API (business account)", icon: "mdi-whatsapp", color: "green darken-2", tint: "green lighten-5",
    test: "to", testLabel: "Send a test to (phone with country code)",
    fields: [
      { id: "enabled", label: "Send from the server (off: open WhatsApp on the user's device)", type: "switch" },
      { id: "phone_number_id", label: "Phone number ID" },
      { id: "token", label: "Access token" },
      { id: "template", label: "Approved template name", hint: "The template needs one body variable: the link. Without it Meta only delivers to people who wrote to you in the last 24 hours." },
      { id: "language", label: "Template language", placeholder: "en" },
    ],
  },
  {
    id: "sms", title: "SMS", caption: "Twilio or your local gateway", icon: "mdi-message-text-outline", color: "deep-purple", tint: "deep-purple lighten-5",
    test: "to", testLabel: "Send a test to (phone with country code)",
    fields: [
      { id: "provider", label: "Provider", type: "select", items: [{ text: "None (open the phone's SMS app)", value: "none" }, { text: "Twilio", value: "twilio" }, { text: "HTTP gateway", value: "http" }] },
      { id: "twilio_sid", label: "Twilio account SID", when: "twilio" },
      { id: "twilio_token", label: "Twilio auth token", when: "twilio" },
      { id: "twilio_from", label: "Twilio sender number or name", when: "twilio" },
      { id: "http_url", label: "Gateway URL", when: "http", hint: "https://...  with {to} and {message} where the number and text go" },
      { id: "http_auth", label: "Authorization header (optional)", when: "http" },
    ],
  },
  {
    id: "s3", title: "Amazon S3", caption: "Private bucket for scan files", icon: "mdi-aws", color: "orange darken-3", tint: "orange lighten-5",
    test: "connection",
    fields: [
      { id: "key", label: "Access key ID" },
      { id: "secret", label: "Secret access key" },
      { id: "region", label: "Region", placeholder: "eu-north-1" },
      { id: "bucket", label: "Bucket name" },
      { id: "endpoint", label: "Endpoint (leave empty for Amazon)" },
    ],
  },
  {
    id: "gdrive", title: "Google Drive", caption: "Sign-in, upload folder and viewer access", icon: "mdi-google-drive", color: "green darken-2", tint: "green lighten-5",
    fields: [
      { id: "client_id", label: "OAuth client ID", hint: "Empty: the built-in project is used" },
      { id: "folder_id", label: "Upload folder ID" },
      { id: "api_key", label: "API key", hint: "Needed only to view Drive DICOM files" },
    ],
  },
  {
    id: "onprem", title: "Clinic file server", caption: "The server inside Gamma Dental", icon: "mdi-nas", color: "teal darken-3", tint: "teal lighten-5",
    test: "connection",
    fields: [
      { id: "url", label: "HTTPS address", placeholder: "https://files.example.com/" },
      { id: "secret", label: "Shared secret (32+ characters)" },
    ],
  },
];

export default {
  name: "AdminIntegrations",
  data() {
    const empty = () => GROUPS.reduce((o, g) => Object.assign(o, { [g.id]: {} }), {});
    return { groups: GROUPS, loading: true, loadError: "", info: empty(), form: empty(), ready: {}, testTo: {}, result: {}, errors: {}, busy: "" };
  },
  created() {
    this.load();
  },
  methods: {
    meta(group, field) {
      return (this.info[group] && this.info[group][field]) || {};
    },
    visible(group, field) {
      return !field.when || this.form[group.id].provider === field.when;
    },
    apply(data, only) {
      this.info = data.groups;
      this.ready = data.ready;
      GROUPS.forEach((g) => {
        if (only && g.id !== only) return;
        const values = {};
        g.fields.forEach((f) => (values[f.id] = this.meta(g.id, f.id).value || ""));
        this.$set(this.form, g.id, values);
      });
    },
    load() {
      ServicesConst.myApiClient
        .get("integrations")
        .then((res) => {
          this.apply(res.data);
          this.loadError = "";
        })
        .catch((e) => {
          this.loadError = this.message(e);
        })
        .finally(() => {
          this.loading = false;
        });
    },
    message(e) {
      return (e.response && e.response.data && e.response.data.message) || "Please try again.";
    },
    save(g) {
      this.busy = g.id;
      this.errors = {};
      this.$delete(this.result, g.id);
      ServicesConst.myApiClient
        .put("integrations/" + g.id, { values: this.form[g.id] })
        .then((res) => {
          this.apply(res.data, g.id);
          this.$set(this.result, g.id, { ok: true, message: "Saved." });
        })
        .catch((e) => {
          const list = (e.response && e.response.data && e.response.data.errors) || {};
          Object.keys(list).forEach((k) => this.$set(this.errors, g.id + "." + k, list[k][0]));
          this.$set(this.result, g.id, { ok: false, message: this.message(e) });
        })
        .finally(() => {
          this.busy = "";
        });
    },
    test(g) {
      this.busy = g.id + ":test";
      this.$delete(this.result, g.id);
      ServicesConst.myApiClient
        .post("integrations/" + g.id + "/test", { to: this.testTo[g.id] })
        .then((res) => this.$set(this.result, g.id, { ok: true, message: res.data.message }))
        .catch((e) => this.$set(this.result, g.id, { ok: false, message: this.message(e) }))
        .finally(() => {
          this.busy = "";
        });
    },
  },
};
</script>

<style>
.int-card {
  height: 100%;
}
</style>
