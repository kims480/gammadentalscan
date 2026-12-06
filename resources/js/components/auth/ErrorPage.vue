<template>
  <div class="gs-err" :dir="rtl ? 'rtl' : 'ltr'" :class="{ 'gs-err--ar': rtl }">
    <div class="gs-err__top"><lang-toggle /></div>
    <main class="gs-err__main" role="main">
      <div class="gs-err__art" aria-hidden="true">
        <svg viewBox="0 0 320 200" class="gs-err__svg" focusable="false">
          <ellipse cx="160" cy="182" rx="96" ry="9" fill="#d3e6d3" />
          <circle cx="58" cy="52" r="7" fill="#c8e6c9" />
          <circle cx="268" cy="38" r="10" fill="#c8e6c9" />
          <circle cx="282" cy="120" r="5" fill="#a5d6a7" />
          <circle cx="40" cy="130" r="4" fill="#a5d6a7" />
          <text x="160" y="104" text-anchor="middle" class="gs-err__num" dir="ltr">{{ code }}</text>
          <!-- tooth -->
          <g class="gs-err__tooth">
            <path
              d="M160 100c-18-14-46-6-46 22 0 18 8 26 12 44 2 8 6 14 12 14 7 0 8-14 11-26 1-4 7-4 8 0 3 12 4 26 11 26 6 0 10-6 12-14 4-18 12-26 12-44 0-28-28-36-46-22z"
              fill="#fff"
              stroke="#138012"
              stroke-width="5"
              stroke-linejoin="round"
            />
            <path d="M140 124c0-6 4-10 9-10" fill="none" stroke="#a5d6a7" stroke-width="4" stroke-linecap="round" />
            <circle cx="148" cy="132" r="3.5" fill="#0b3d0b" />
            <circle cx="172" cy="132" r="3.5" fill="#0b3d0b" />
            <path d="M151 146c5 5 13 5 18 0" fill="none" stroke="#0b3d0b" stroke-width="3.5" stroke-linecap="round" v-if="code === 404 || code === 403" />
            <path d="M151 150c5-5 13-5 18 0" fill="none" stroke="#0b3d0b" stroke-width="3.5" stroke-linecap="round" v-else />
          </g>
        </svg>
      </div>

      <h1 class="gs-err__title">{{ $t("login.nfTitle" + key) }}</h1>
      <p class="gs-err__text">{{ $t("login.nfText" + key) }}</p>

      <div class="gs-err__actions">
        <v-btn x-large depressed color="#138012" dark class="gs-err__btn" to="/">
          <v-icon left>mdi-home-outline</v-icon>{{ $t("login.nfHome") }}
        </v-btn>
        <v-btn x-large outlined color="#138012" class="gs-err__btn" @click="goBack">
          <v-icon left>{{ rtl ? "mdi-arrow-right" : "mdi-arrow-left" }}</v-icon>{{ $t("login.nfBack") }}
        </v-btn>
        <v-btn x-large text color="#0f5f10" class="gs-err__btn" href="/#contact">
          <v-icon left>mdi-email-outline</v-icon>{{ $t("login.nfContact") }}
        </v-btn>
      </div>
    </main>
  </div>
</template>

<script>
import LangToggle from "./LangToggle.vue";

export default {
  name: "ErrorPage",
  components: { LangToggle },
  props: { code: { type: Number, default: 404 } },
  computed: {
    rtl() {
      return this.$store.getters.lng === "ar";
    },
    key() {
      return [403, 500].indexOf(this.code) !== -1 ? this.code : 404;
    },
  },
  methods: {
    goBack() {
      if (window.history.length > 1) this.$router.back();
      else this.$router.push("/");
    },
  },
};
</script>

<style lang="scss">
.gs-err {
  min-height: 100vh;
  min-height: 100dvh;
  display: flex;
  flex-direction: column;
  background: radial-gradient(circle at 50% 0%, #e8f5e9 0%, #f4f8f4 55%);
  color: #1e1e1e;
  padding: 16px max(16px, env(safe-area-inset-right)) calc(16px + env(safe-area-inset-bottom)) max(16px, env(safe-area-inset-left));
}
.gs-err--ar {
  font-family: "Tajawal", "Cairo", "Segoe UI", Tahoma, sans-serif;
}
.gs-err__top {
  display: flex;
  justify-content: flex-end;
}
.gs-err__main {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  text-align: center;
  max-width: 560px;
  width: 100%;
  margin: 0 auto;
  padding: 16px 0 32px;
}
.gs-err__art {
  width: min(360px, 88%);
  margin-bottom: 8px;
}
.gs-err__svg {
  width: 100%;
  height: auto;
  display: block;
}
.gs-err__num {
  font-size: 84px;
  font-weight: 800;
  fill: #c8e6c9;
  font-family: "Segoe UI", Arial, sans-serif;
  letter-spacing: 4px;
}
.gs-err__tooth {
  transform-box: fill-box;
  transform-origin: 50% 100%;
  animation: gs-err-bob 3.2s ease-in-out infinite;
}
@keyframes gs-err-bob {
  0%, 100% { transform: translateY(0) rotate(-2deg); }
  50% { transform: translateY(-6px) rotate(2deg); }
}
.gs-err__title {
  font-size: 1.6rem;
  line-height: 1.25;
  font-weight: 700;
  color: #0b3d0b;
  margin: 0 0 8px;
}
.gs-err__text {
  color: #4a5a4a;
  margin: 0 0 28px;
  max-width: 44ch;
}
.gs-err__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  justify-content: center;
  width: 100%;
}
.gs-err__btn {
  min-height: 48px !important;
  font-weight: 700;
  border-radius: 10px !important;
}
@media (max-width: 599px) {
  .gs-err__actions { flex-direction: column; }
  .gs-err__btn { width: 100%; }
}
@media (prefers-reduced-motion: reduce) {
  .gs-err__tooth { animation: none; }
}
</style>
