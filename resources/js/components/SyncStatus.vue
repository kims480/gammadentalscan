<template>
  <v-menu v-model="open" offset-y :left="!$vuetify.rtl" :right="$vuetify.rtl" :close-on-content-click="false" min-width="280" max-width="92vw">
    <template v-slot:activator="{ on: menuOn }">
      <v-tooltip bottom>
        <template v-slot:activator="{ on: tipOn }">
          <v-btn icon v-on="{ ...tipOn, ...menuOn }" :aria-label="view.title" class="sync-status" :class="'sync-status--' + view.key">
            <v-badge :value="view.badge > 0" :content="view.badge > 99 ? '99+' : String(view.badge)" color="orange darken-2" overlap>
              <v-icon :color="view.color" :class="{ 'sync-spin': view.key === 'syncing' }">{{ view.icon }}</v-icon>
            </v-badge>
          </v-btn>
        </template>
        <span>{{ view.title }}</span>
      </v-tooltip>
    </template>

    <v-card class="pa-3" min-width="280">
      <div class="d-flex align-center mb-2">
        <v-icon :color="view.color" class="mr-2">{{ view.icon }}</v-icon>
        <div>
          <div class="subtitle-2">{{ view.title }}</div>
          <div class="caption grey--text text--darken-1">{{ view.hint }}</div>
        </div>
      </div>
      <v-divider class="mb-2"></v-divider>
      <template v-if="st && st.role === 'clinic'">
        <div class="caption d-flex justify-space-between"><span>Changes waiting</span><b>{{ st.pending }}</b></div>
        <div class="caption d-flex justify-space-between"><span>Files waiting to go online</span><b>{{ st.files_waiting }}</b></div>
        <div class="caption d-flex justify-space-between"><span>Last sync</span><b>{{ when(st.last_sync_at) }}</b></div>
        <div v-if="st.conflicts" class="caption d-flex justify-space-between orange--text text--darken-3">
          <span>Records needing a look</span><b>{{ st.conflicts }}</b>
        </div>
        <div v-if="st.last_error" class="caption red--text mt-1">{{ st.last_error }}</div>
        <v-btn v-if="canSyncNow" small depressed color="green darken-2" dark block class="mt-3" :loading="running" :disabled="!connected" @click="syncNow">
          <v-icon left small>mdi-sync</v-icon> Sync now
        </v-btn>
      </template>
      <template v-else>
        <div class="caption">
          {{ connected ? "Connected to the server." : "No connection to the server." }}
          <span v-if="fromCache">Showing the last saved data; changes cannot be saved until you are back online.</span>
        </div>
      </template>
    </v-card>
  </v-menu>
</template>

<script>
import ServicesConst from "@/services/ServicesConst";
import { mapGetters } from "vuex";

// The top-bar connection indicator (Ph3).
//   online / offline   the browser can or cannot reach THIS server (the clinic server on a clinic PC)
//   waiting / syncing  clinic PC only: changes not yet sent to the online server
//   cloud-down         clinic PC only: the clinic server is fine, the internet link to the online server is not
export default {
  name: "SyncStatus",
  data() {
    return { st: null, reachable: true, browserOnline: navigator.onLine, fromCache: false, open: false, running: false, timer: null, cacheTimer: null };
  },
  computed: {
    ...mapGetters(["userPermissions"]),
    connected() {
      return this.reachable && this.browserOnline;
    },
    canSyncNow() {
      let roles = [];
      try {
        roles = this.userPermissions || [];
      } catch (e) {
        roles = [];
      }
      const names = (Array.isArray(roles) ? roles : [roles]).map((r) => String((r && r.name) || r).toUpperCase());
      return names.some((n) => ["SUPER_ADMIN", "DEVELOPER", "ADMIN"].includes(n));
    },
    view() {
      const s = this.st;
      if (!this.connected) {
        return { key: "offline", icon: "mdi-cloud-off-outline", color: "red darken-1", badge: 0, title: "Offline", hint: s && s.role === "clinic" ? "Cannot reach the clinic server." : "No connection. Saved data stays readable." };
      }
      if (s && s.role === "clinic") {
        const waiting = (s.pending || 0) + (s.files_waiting || 0);
        if (s.syncing) return { key: "syncing", icon: "mdi-sync", color: "blue darken-1", badge: 0, title: "Syncing...", hint: "Sending changes to the online server." };
        if (!s.cloud_reachable) {
          return { key: "cloud-down", icon: "mdi-cloud-off-outline", color: "orange darken-2", badge: waiting, title: "Working offline", hint: "Everything is saved on the clinic server and will sync when the internet is back." };
        }
        if (waiting > 0) return { key: "waiting", icon: "mdi-cloud-upload-outline", color: "orange darken-2", badge: waiting, title: waiting + " waiting to sync", hint: "They are sent automatically." };
        return { key: "synced", icon: "mdi-cloud-check-outline", color: "green darken-1", badge: 0, title: "Online - all synced", hint: "Clinic server and online server match." };
      }
      if (this.fromCache) return { key: "cache", icon: "mdi-cloud-alert", color: "orange darken-2", badge: 0, title: "Showing saved data", hint: "Part of this page came from this device's saved copy." };
      return { key: "online", icon: "mdi-cloud-check-outline", color: "green darken-1", badge: 0, title: "Online", hint: "Connected to the server." };
    },
  },
  mounted() {
    window.addEventListener("online", this.onNet);
    window.addEventListener("offline", this.onNet);
    if (navigator.serviceWorker) navigator.serviceWorker.addEventListener("message", this.onWorker);
    this.refresh();
    this.timer = setInterval(this.refresh, 15000);
  },
  beforeDestroy() {
    window.removeEventListener("online", this.onNet);
    window.removeEventListener("offline", this.onNet);
    if (navigator.serviceWorker) navigator.serviceWorker.removeEventListener("message", this.onWorker);
    clearInterval(this.timer);
    clearTimeout(this.cacheTimer);
  },
  methods: {
    when(iso) {
      if (!iso) return "never";
      const d = new Date(iso);
      return isNaN(d) ? iso : d.toLocaleString();
    },
    onNet() {
      this.browserOnline = navigator.onLine;
      this.refresh();
    },
    onWorker(e) {
      if (e.data && e.data.type === "served-from-cache") {
        this.fromCache = true;
        clearTimeout(this.cacheTimer);
        this.cacheTimer = setTimeout(() => (this.fromCache = false), 60000);
      }
    },
    refresh() {
      if (!this.browserOnline) {
        this.reachable = false;
        return;
      }
      ServicesConst.myApiClient
        .get("sync/status", { silent: true, timeout: 8000 })
        .then((res) => {
          this.reachable = true;
          this.st = res.data;
        })
        .catch((e) => {
          // an HTTP answer (even 401) proves the server is there; only a missing answer means offline
          this.reachable = !!(e && e.response);
        });
    },
    syncNow() {
      this.running = true;
      ServicesConst.myApiClient
        .post("sync/run-now", {}, { timeout: 180000 })
        .then((res) => (this.st = res.data))
        .catch(() => {})
        .finally(() => (this.running = false));
    },
  },
};
</script>

<style scoped>
.sync-spin {
  animation: gds-spin 1.2s linear infinite;
}
@keyframes gds-spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
