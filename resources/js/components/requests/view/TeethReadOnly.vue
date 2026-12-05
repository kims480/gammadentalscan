<template>
  <div class="gdv-teeth" dir="ltr" role="img" :aria-label="'Selected teeth: ' + summary">
    <div class="gdv-teeth__arch">
      <div class="gdv-teeth__quad" v-for="q in upper" :key="q.code">
        <div class="gdv-teeth__row">
          <span
            v-for="n in q.order"
            :key="q.code + n"
            class="gdv-tooth"
            :class="{ 'is-on': value[key(q, n)] }"
            :title="q.code + n + ' (FDI ' + fdi(q, n) + ')'"
            >{{ fdi(q, n) }}</span
          >
        </div>
        <div class="gdv-teeth__label">{{ q.label }}</div>
      </div>
    </div>
    <div class="gdv-teeth__mid"></div>
    <div class="gdv-teeth__arch">
      <div class="gdv-teeth__quad" v-for="q in lower" :key="q.code">
        <div class="gdv-teeth__row">
          <span
            v-for="n in q.order"
            :key="q.code + n"
            class="gdv-tooth"
            :class="{ 'is-on': value[key(q, n)] }"
            :title="q.code + n + ' (FDI ' + fdi(q, n) + ')'"
            >{{ fdi(q, n) }}</span
          >
        </div>
        <div class="gdv-teeth__label">{{ q.label }}</div>
      </div>
    </div>
  </div>
</template>

<script>
import { QUADRANTS, toothKey } from "./viewModel";

// Read-only dental chart (FDI numbers). Patient's right is on the viewer's left.
export default {
  name: "TeethReadOnly",
  props: {
    // GammaTeeth{UR|UL|LR|LL}{1-8}: Boolean
    value: { type: Object, required: true },
  },
  computed: {
    upper() {
      return QUADRANTS.filter((q) => q.code === "UR" || q.code === "UL");
    },
    lower() {
      return QUADRANTS.filter((q) => q.code === "LR" || q.code === "LL");
    },
    summary() {
      const on = [];
      QUADRANTS.forEach((q) => {
        for (let n = 1; n <= 8; n++) {
          if (this.value[toothKey(q.code, n)]) on.push(q.fdi * 10 + n);
        }
      });
      return on.join(", ") || "none";
    },
  },
  methods: {
    key(q, n) {
      return toothKey(q.code, n);
    },
    fdi(q, n) {
      return q.fdi * 10 + n;
    },
  },
};
</script>

<style>
.gdv-teeth {
  max-width: 560px;
  margin: 0 auto;
}
.gdv-teeth__arch {
  display: flex;
  gap: 6px;
}
.gdv-teeth__quad {
  flex: 1 1 0;
  min-width: 0;
}
.gdv-teeth__row {
  display: flex;
  gap: 2px;
}
.gdv-teeth__label {
  text-align: center;
  font-size: 10px;
  color: #78909c;
  margin-top: 3px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.gdv-teeth__mid {
  height: 1px;
  background: repeating-linear-gradient(90deg, #b0bec5 0 4px, transparent 4px 8px);
  margin: 6px 0 8px;
}
.gdv-tooth {
  flex: 1 1 0;
  min-width: 0;
  height: 30px;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 7px 7px 10px 10px;
  border: 1px solid #cfd8dc;
  background: #fafafa;
  color: #90a4ae;
  font-size: 10px;
  line-height: 1;
}
.gdv-tooth.is-on {
  background: #138012;
  border-color: #0b5a0a;
  color: #fff;
  font-weight: 700;
  box-shadow: 0 1px 3px rgba(19, 128, 18, 0.45);
}
@media (min-width: 600px) {
  .gdv-tooth {
    height: 38px;
    font-size: 12px;
  }
}
</style>
