<template>
  <div class="gs-auth" :dir="rtl ? 'rtl' : 'ltr'" :class="{ 'gs-auth--ar': rtl }">
    <aside class="gs-brand">
      <span class="gs-brand__blob gs-brand__blob--a" aria-hidden="true"></span>
      <span class="gs-brand__blob gs-brand__blob--b" aria-hidden="true"></span>
      <ul class="gs-brand__dots" aria-hidden="true">
        <li v-for="n in 8" :key="n"></li>
      </ul>
      <div class="gs-brand__inner">
        <a href="/" class="gs-brand__logo" :aria-label="$t('login.backToSite')">
          <img src="/landing/logo-light.svg" alt="Gamma Dental Scan" width="186" height="66" />
        </a>
        <div class="gs-brand__body">
          <h2 class="gs-brand__tag">{{ $t("login.tagline") }}</h2>
          <ul class="gs-brand__list">
            <li v-for="f in features" :key="f.k">
              <v-icon color="#a5e6a8" size="22">{{ f.icon }}</v-icon>
              <span>{{ $t("login." + f.k) }}</span>
            </li>
          </ul>
        </div>
        <a href="/" class="gs-brand__back">
          <v-icon small color="#d8f3d9">{{ rtl ? "mdi-arrow-right" : "mdi-arrow-left" }}</v-icon>
          {{ $t("login.backToSite") }}
        </a>
      </div>
    </aside>

    <main class="gs-main">
      <header class="gs-mobilehead">
        <a href="/" class="gs-mobilehead__logo" :aria-label="$t('login.backToSite')">
          <img src="/landing/logo-light.svg" alt="Gamma Dental Scan" width="186" height="66" />
        </a>
      </header>
      <div class="gs-main__panel">
        <div class="gs-main__top"><lang-toggle /></div>
        <div class="gs-main__center">
          <div class="gs-card"><slot /></div>
        </div>
        <footer class="gs-main__foot">
          <span>&copy; 2026 {{ $t("login.footer") }}</span>
          <a href="/">{{ $t("login.website") }}</a>
        </footer>
      </div>
    </main>
  </div>
</template>

<script>
import LangToggle from "./LangToggle.vue";
export default {
  name: "AuthShell",
  components: { LangToggle },
  data() {
    return {
      features: [
        { k: "feature1", icon: "mdi-file-document-edit-outline" },
        { k: "feature2", icon: "mdi-progress-clock" },
        { k: "feature3", icon: "mdi-shield-lock-outline" },
      ],
    };
  },
  computed: {
    rtl() {
      return this.$store.getters.lng === "ar";
    },
  },
};
</script>

<style lang="scss">
.gs-auth {
  display: flex;
  min-height: 100vh;
  min-height: 100dvh;
  width: 100%;
  background: #f4f8f4;
  color: #1e1e1e;
}
.gs-auth--ar {
  font-family: "Tajawal", "Cairo", "Segoe UI", Tahoma, sans-serif;
}
.gs-brand {
  display: none;
  position: relative;
  overflow: hidden;
  flex: 0 0 44%;
  max-width: 640px;
  color: #fff;
  background: linear-gradient(155deg, #0b3d0b 0%, #0f5f10 55%, #138012 100%);
}
.gs-brand__inner {
  position: relative;
  z-index: 1;
  display: flex;
  flex-direction: column;
  height: 100%;
  min-height: 100vh;
  min-height: 100dvh;
  padding: 40px 48px;
}
.gs-brand__logo img {
  width: 190px;
  height: auto;
  display: block;
}
.gs-brand__logo:focus-visible,
.gs-brand__back:focus-visible,
.gs-main__foot a:focus-visible,
.gs-mobilehead__logo:focus-visible {
  outline: 3px solid #a5e6a8;
  outline-offset: 3px;
  border-radius: 6px;
}
.gs-brand__body {
  margin: auto 0;
}
.gs-brand__tag {
  font-size: 2.1rem;
  line-height: 1.2;
  font-weight: 700;
  margin: 0 0 28px;
  max-width: 20ch;
}
.gs-brand__list {
  list-style: none;
  padding: 0;
  margin: 0;
}
.gs-brand__list li {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 14px;
  font-size: 1.05rem;
  color: #e6f6e7;
}
.gs-brand__back,
.gs-brand__back:visited {
  color: #d8f3d9 !important;
  text-decoration: none;
  font-weight: 500;
  align-self: flex-start;
  padding: 8px 0;
}
.gs-brand__back:hover {
  color: #fff;
  text-decoration: underline;
}
.gs-brand__blob {
  position: absolute;
  border-radius: 50%;
  filter: blur(60px);
  opacity: 0.35;
  animation: gs-float 14s ease-in-out infinite alternate;
}
.gs-brand__blob--a {
  width: 340px;
  height: 340px;
  background: #39ff6a;
  top: -80px;
  inset-inline-end: -100px;
}
.gs-brand__blob--b {
  width: 280px;
  height: 280px;
  background: #4caf50;
  bottom: -60px;
  inset-inline-start: -80px;
  animation-delay: -6s;
}
.gs-brand__dots {
  list-style: none;
  margin: 0;
  padding: 0;
  position: absolute;
  top: 0;
  right: 0;
  bottom: 0;
  left: 0;
  overflow: hidden;
}
.gs-brand__dots li {
  position: absolute;
  bottom: -10px;
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: rgba(165, 230, 168, 0.55);
  animation: gs-rise 12s linear infinite;
}
.gs-brand__dots li:nth-child(1) { left: 7%; animation-duration: 11s; animation-delay: -2s; }
.gs-brand__dots li:nth-child(2) { left: 18%; animation-duration: 13s; animation-delay: -5s; width: 9px; height: 9px; }
.gs-brand__dots li:nth-child(3) { left: 29%; animation-duration: 9s; animation-delay: -7s; }
.gs-brand__dots li:nth-child(4) { left: 41%; animation-duration: 15s; animation-delay: -1s; }
.gs-brand__dots li:nth-child(5) { left: 53%; animation-duration: 10s; animation-delay: -4s; width: 8px; height: 8px; }
.gs-brand__dots li:nth-child(6) { left: 66%; animation-duration: 14s; animation-delay: -9s; }
.gs-brand__dots li:nth-child(7) { left: 78%; animation-duration: 12s; animation-delay: -3s; width: 4px; height: 4px; }
.gs-brand__dots li:nth-child(8) { left: 90%; animation-duration: 16s; animation-delay: -6s; }
@keyframes gs-float {
  from { transform: translate(0, 0) scale(1); }
  to { transform: translate(30px, 24px) scale(1.12); }
}
@keyframes gs-rise {
  from { transform: translateY(0); opacity: 0; }
  15% { opacity: 1; }
  to { transform: translateY(-105vh); opacity: 0; }
}

.gs-main {
  flex: 1 1 auto;
  display: flex;
  flex-direction: column;
  min-width: 0;
}
.gs-mobilehead {
  display: flex;
  justify-content: center;
  padding: calc(env(safe-area-inset-top, 0px) + 18px) 16px 56px;
  background: linear-gradient(155deg, #0b3d0b 0%, #138012 100%);
}
.gs-mobilehead__logo img {
  display: block;
  width: 150px;
  height: auto;
}
.gs-main__panel {
  flex: 1 1 auto;
  display: flex;
  flex-direction: column;
  padding: 0 16px calc(env(safe-area-inset-bottom, 0px) + 12px);
  padding-left: max(16px, env(safe-area-inset-left, 0px));
  padding-right: max(16px, env(safe-area-inset-right, 0px));
}
.gs-main__top {
  display: flex;
  justify-content: flex-end;
  margin-top: -44px; /* sits over the mobile header */
  position: relative;
  z-index: 2;
}
.gs-main__top .gs-lang {
  background: #fff;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.12);
}
.gs-main__center {
  flex: 1 1 auto;
  display: flex;
  align-items: flex-start;
  justify-content: center;
  padding: 16px 0;
}
.gs-card {
  width: 100%;
  max-width: 440px;
  background: #fff;
  border-radius: 16px;
  padding: 24px 20px;
  box-shadow: 0 8px 30px rgba(11, 61, 11, 0.12);
}
.gs-main__foot {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 16px;
  justify-content: center;
  font-size: 0.8125rem;
  color: #4a5a4a;
  padding: 8px 0;
}
.gs-main__foot a {
  color: #0f5f10;
  font-weight: 600;
}
@media (min-width: 600px) {
  .gs-card { padding: 32px; }
}
@media (min-width: 960px) {
  .gs-brand { display: block; }
  .gs-mobilehead { display: none; }
  .gs-main__panel { padding: 24px 32px 16px; }
  .gs-main__top { margin-top: 0; }
  .gs-main__center { align-items: center; }
  .gs-card {
    box-shadow: none;
    padding: 8px 0;
    background: transparent;
    max-width: 420px;
  }
}
@media (min-width: 960px) and (max-height: 640px) {
  .gs-brand__inner { padding: 24px 40px; }
  .gs-brand__tag { font-size: 1.6rem; margin-bottom: 16px; }
}
@media (max-width: 959px) and (orientation: landscape) and (max-height: 500px) {
  .gs-mobilehead { padding-bottom: 44px; }
  .gs-mobilehead__logo img { width: 110px; }
}
@media (prefers-reduced-motion: reduce) {
  .gs-brand__blob,
  .gs-brand__dots li { animation: none; }
  .gs-brand__dots { display: none; }
}
</style>
