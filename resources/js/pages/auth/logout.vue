<template>
  <auth-shell>
    <div class="gs-signin gs-state" role="status" aria-live="polite">
      <span class="gs-state__icon">
        <v-progress-circular v-if="!finished" indeterminate color="#138012" :size="36" :width="3"></v-progress-circular>
        <v-icon v-else size="40" color="#138012">mdi-check-circle-outline</v-icon>
      </span>
      <h1 class="gs-signin__title">{{ finished ? $t("login.loDone") : $t("login.loSigningOut") }}</h1>
      <p class="gs-signin__sub">{{ finished ? $t("login.loRedirecting") : "" }}</p>
      <v-btn v-if="finished" block x-large color="#138012" dark depressed class="gs-signin__submit" href="/dashboard/signin">
        {{ $t("login.loSignInAgain") }}
      </v-btn>
    </div>
  </auth-shell>
</template>

<script>
import AuthShell from "@/components/auth/AuthShell.vue";

export default {
  name: "Logout",
  components: { AuthShell },
  layout: "auth",
  data() {
    return { finished: false };
  },
  created() {
    this.logout();
  },
  methods: {
    clearLocal() {
      try {
        ["token", "user", "permissions", "userInfo", "gds-theme"].forEach((k) => localStorage.removeItem(k));
      } catch (e) {
        /* storage unavailable */
      }
    },
    async logout() {
      try {
        await this.$store.dispatch("auth/logout");
      } catch (err) {
        // already signed out on the server (401) or offline: clear local state anyway
        this.clearLocal();
      }
      this.finished = true;
      // full reload so every store module starts clean (same as before)
      setTimeout(() => {
        this.$router.push({ name: "sign-in" }).catch(() => {});
        setTimeout(() => location.reload(), 50);
      }, 1200);
    },
  },
};
</script>

<style lang="scss">
.gs-state {
  text-align: center;
}
.gs-state__icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 72px;
  height: 72px;
  border-radius: 50%;
  background: #e8f5e9;
  margin-bottom: 16px;
}
.gs-state__icon--warn {
  background: #fff4e5;
}
.gs-state .gs-signin__sub {
  margin-bottom: 24px;
}
</style>
