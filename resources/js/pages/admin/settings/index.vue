<template>
  <div class="gds-page">
    <gds-page-header
      title="Settings"
      subtitle="How the dashboard behaves for everyone"
      icon="mdi-cog-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Administration' }, { text: 'Settings' }]"
    />

    <div v-if="loading" class="gds-card pa-4"><gds-skeleton type="lines" :rows="3" /></div>
    <div v-else-if="loadError" class="gds-card pa-4">
      <gds-error-state title="Could not load the settings" :message="loadError" retry-text="Retry" @retry="load" />
    </div>

    <div v-else class="gds-card pa-4" style="max-width: 760px">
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
  </div>
</template>

<script>
import api from "@/services/ServicesConst";
import { setEnabled } from "@/layouts/nav/tabs";
import { errorText, toast } from "@/pages/admin/content/helpers";

export default {
  name: "AppSettings",
  data: () => ({ loading: true, loadError: "", pageTabs: false, busy: false }),
  created() {
    this.load();
  },
  methods: {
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
