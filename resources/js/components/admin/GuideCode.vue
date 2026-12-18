<template>
  <div class="guide-code">
    <div v-if="label" class="guide-code__label">{{ label }}</div>
    <div class="guide-code__box">
      <pre><code>{{ code }}</code></pre>
      <v-btn icon small class="guide-code__copy" :title="copied ? 'Copied' : 'Copy'" :aria-label="'Copy: ' + (label || 'command')" @click="copy">
        <v-icon small>{{ copied ? "mdi-check" : "mdi-content-copy" }}</v-icon>
      </v-btn>
    </div>
  </div>
</template>

<script>
export default {
  name: "GuideCode",
  props: { code: { type: String, required: true }, label: { type: String, default: "" } },
  data: () => ({ copied: false }),
  methods: {
    copy() {
      const done = () => {
        this.copied = true;
        setTimeout(() => (this.copied = false), 1600);
      };
      try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(this.code).then(done, () => this.fallback(done));
          return;
        }
      } catch (e) {
        /* fall through */
      }
      this.fallback(done);
    },
    fallback(done) {
      const t = document.createElement("textarea");
      t.value = this.code;
      t.style.position = "fixed";
      t.style.opacity = "0";
      document.body.appendChild(t);
      t.select();
      try {
        document.execCommand("copy");
        done();
      } catch (e) {
        /* nothing else to try */
      }
      document.body.removeChild(t);
    },
  },
};
</script>

<style scoped>
.guide-code { margin: 8px 0 14px; }
.guide-code__label { font-size: 12px; font-weight: 600; opacity: 0.7; margin-bottom: 3px; }
.guide-code__box { position: relative; background: #12261c; color: #d8f3e2; border-radius: 10px; padding: 10px 44px 10px 14px; }
.guide-code__box pre { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; word-break: break-word; font: 13px/1.5 Consolas, "Courier New", monospace; }
.guide-code__box pre,
.guide-code__box pre code { background: transparent !important; color: #d8f3e2 !important; padding: 0 !important; box-shadow: none !important; font: inherit; }
.guide-code__copy { position: absolute; top: 6px; right: 6px; color: #d8f3e2 !important; }
</style>
