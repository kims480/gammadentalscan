<template>
  <v-tooltip v-if="show" bottom>
    <template v-slot:activator="{ on, attrs }">
      <v-btn icon class="uploads-badge" :aria-label="title" v-bind="attrs" data-test="uploads-badge" v-on="on" @click="open">
        <v-badge :value="count > 0" :content="count > 99 ? '99+' : String(count)" :color="failed ? 'red darken-1' : 'blue darken-1'" overlap bordered>
          <v-icon :color="failed ? 'red lighten-1' : 'blue lighten-1'" :class="{ 'uploads-spin': !failed && uploading > 0 }">
            {{ failed ? "mdi-cloud-alert" : uploading > 0 ? "mdi-cloud-upload-outline" : "mdi-wifi-off" }}
          </v-icon>
        </v-badge>
      </v-btn>
    </template>
    <span>{{ title }}</span>
  </v-tooltip>
</template>

<script>
import { mapGetters } from "vuex";
import { Uploads } from "@/services/uploads";

// Top-bar indicator for the Upload monitor. Invisible when there is nothing running and nothing failed.
export default {
  name: "UploadsBadge",
  data() {
    return { sum: null, timer: null, denied: false };
  },
  computed: {
    ...mapGetters(["userPermissions"]),
    allowed() {
      const r = this.userPermissions || [];
      const names = (Array.isArray(r) ? r : [r]).map((x) => String((x && x.name) || x).toUpperCase());
      return names.some((n) => ["SUPER_ADMIN", "DEVELOPER", "ADMIN", "RADIOLOGIST"].includes(n));
    },
    uploading() {
      return this.sum ? this.sum.uploading : 0;
    },
    waiting() {
      return this.sum ? this.sum.waiting : 0;
    },
    failed() {
      return this.sum ? this.sum.failed : 0;
    },
    count() {
      return this.failed || this.uploading + this.waiting;
    },
    show() {
      return this.allowed && !this.denied && this.count > 0;
    },
    title() {
      const p = [];
      if (this.uploading) p.push(this.uploading + " uploading");
      if (this.waiting) p.push(this.waiting + " waiting for internet");
      if (this.failed) p.push(this.failed + " failed");
      return "Upload monitor: " + p.join(", ");
    },
  },
  watch: {
    allowed: { immediate: true, handler(v) { if (v) this.tick(); } },
  },
  mounted() {
    document.addEventListener("visibilitychange", this.onVisible);
  },
  beforeDestroy() {
    clearTimeout(this.timer);
    document.removeEventListener("visibilitychange", this.onVisible);
  },
  methods: {
    onVisible() {
      if (!document.hidden && this.allowed) this.tick();
    },
    tick() {
      clearTimeout(this.timer);
      if (!this.allowed || this.denied) return;
      const next = () => {
        this.timer = setTimeout(this.tick, this.sum && this.sum.active > 0 ? 5000 : 30000);
      };
      if (document.hidden) return next();
      Uploads.summary()
        .then((s) => (this.sum = s))
        .catch((e) => {
          if (e && e.response && e.response.status === 403) this.denied = true;
        })
        .then(next);
    },
    open() {
      this.$router.push({ name: "uploads", query: this.failed && !this.uploading ? { status: "failed" } : {} }).catch(() => {});
    },
  },
};
</script>

<style scoped>
.uploads-spin {
  animation: upl-badge-pulse 1.4s ease-in-out infinite;
}
@keyframes upl-badge-pulse {
  50% {
    opacity: 0.45;
  }
}
</style>
