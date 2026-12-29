<template>
  <div class="gds-page">
    <gds-page-header
      title="Settings"
      subtitle="Your own theme, and how the dashboard behaves for everyone"
      icon="mdi-cog-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Administration' }, { text: 'Settings' }]"
    />

    <theme-picker class="mb-3" />

    <div v-if="loading" class="gds-card pa-4"><gds-skeleton type="lines" :rows="3" /></div>
    <div v-else-if="loadError" class="gds-card pa-4">
      <gds-error-state title="Could not load the settings" :message="loadError" retry-text="Retry" @retry="load" />
    </div>

    <div v-else class="gds-card pa-4">
      <div class="d-flex align-start">
        <v-avatar size="40" color="green lighten-5" class="mr-3"><v-icon color="green darken-3">mdi-tab</v-icon></v-avatar>
        <div class="flex-grow-1">
          <div class="gds-h2">Open pages in tabs</div>
          <div class="gds-caption">
            Each page you open gets its own closable tab in the top bar and keeps what you typed while you work in another one.
            This applies to all users, from their next page load.
          </div>
        </div>
        <v-switch
          :input-value="pageTabs"
          :loading="busy"
          :disabled="busy"
          inset
          hide-details
          class="mt-0"
          aria-label="Open pages in tabs"
          @change="save"
        ></v-switch>
      </div>
    </div>

    <div v-if="profile" class="gds-card pa-4 mt-3">
      <div class="gds-h2">Invoice header</div>
      <div class="gds-caption mb-3">Printed at the top of every invoice and insurance claim.</div>
      <v-row dense>
        <v-col v-for="f in profileFields" :key="f.key" cols="12" :sm="f.cols" :md="f.md">
          <v-text-field v-model="profile[f.key]" :label="f.label" :type="f.type || 'text'" :dir="f.dir" dense outlined hide-details></v-text-field>
        </v-col>
      </v-row>
      <v-btn depressed color="primary" class="mt-3" :loading="savingProfile" @click="saveProfile">Save invoice header</v-btn>
    </div>
  </div>
</template>

<script>
import api from "@/services/ServicesConst";
import ThemePicker from "@/components/ThemePicker";
import { setEnabled } from "@/layouts/nav/tabs";
import { errorText, toast } from "@/pages/admin/content/helpers";

const PROFILE_FIELDS = [
  ["name_en", "Clinic name (English)", 6, 6], ["name_ar", "Clinic name (Arabic)", 6, 6, "rtl"],
  ["address_en", "Address (English)", 6, 6], ["address_ar", "Address (Arabic)", 6, 6, "rtl"],
  ["phone", "Telephone", 6, 3], ["whatsapp", "WhatsApp", 6, 3], ["cr_no", "Commercial registration no.", 6, 3], ["tax_card_no", "Tax card no.", 6, 3],
  ["vatin", "VATIN", 6, 6], ["vat_percent", "VAT", 6, 3, null, "number"], ["vat_code", "VAT code", 6, 3],
].map(([key, label, cols, md, dir, type]) => ({ key, label: key === "vat_percent" ? label + " %" : label, cols, md, dir, type }));

export default {
  name: "AppSettings",
  components: { ThemePicker },
  data: () => ({ loading: true, loadError: "", pageTabs: false, busy: false, profile: null, savingProfile: false, profileFields: PROFILE_FIELDS }),
  created() {
    this.load();
    api.myApiClient
      .get("billing/invoice-profile", { silent: true })
      .then((r) => (this.profile = r.data.profile))
      .catch(() => {});
  },
  methods: {
    saveProfile() {
      this.savingProfile = true;
      api.myApiClient
        .put("billing/invoice-profile", Object.assign({}, this.profile, { vat_percent: Number(this.profile.vat_percent) || 0 }))
        .then((r) => {
          this.profile = r.data.profile;
          toast(this, "Invoice header saved.");
        })
        .catch((e) => toast(this, errorText(e), true))
        .finally(() => (this.savingProfile = false));
    },
    load() {
      this.loading = true;
      this.loadError = "";
      api.myApiClient
        .get("app-settings")
        .then((r) => (this.pageTabs = r.data.page_tabs))
        .catch((e) => (this.loadError = errorText(e)))
        .finally(() => (this.loading = false));
    },
    save(value) {
      this.busy = true;
      api.myApiClient
        .put("app-settings", { page_tabs: !!value })
        .then((r) => {
          this.pageTabs = r.data.page_tabs;
          toast(this, this.pageTabs ? "Tabs are on." : "Tabs are off.");
          setEnabled(this.pageTabs); // apply to this window right away
        })
        .catch((e) => toast(this, errorText(e), true))
        .finally(() => (this.busy = false));
    },
  },
};
</script>
