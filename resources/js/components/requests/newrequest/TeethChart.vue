<template>
  <div ref="chart" class="gds-chart" :class="sizeClass">
    <div class="gds-chart__bar">
      <p class="gds-chart__hint">
        Tap a quadrant button to select all of its teeth, or tap single teeth.
        Numbers are FDI tooth numbers.
      </p>
      <div class="gds-chart__bar-actions">
        <v-btn
          text
          small
          color="green darken-2"
          class="gds-btn44"
          @click="setAll(true)"
        >
          <v-icon left small>mdi-check-all</v-icon> Select all
        </v-btn>
        <v-btn
          text
          small
          color="grey darken-1"
          class="gds-btn44"
          :disabled="total === 0"
          @click="setAll(false)"
        >
          <v-icon left small>mdi-close-circle-outline</v-icon> Clear
        </v-btn>
      </div>
    </div>

    <div class="gds-chart__arches">
      <section
        v-for="q in quadrants"
        :key="q.code"
        class="gds-quad"
        :class="'gds-quad--' + q.code"
        :aria-label="q.label"
      >
        <button
          type="button"
          class="gds-quad__btn"
          :class="{
            'is-all': quadCount(q) === 8,
            'is-some': quadCount(q) > 0 && quadCount(q) < 8,
          }"
          :aria-pressed="quadCount(q) === 8 ? 'true' : 'false'"
          :aria-label="
            (quadCount(q) === 8 ? 'Clear ' : 'Select all of ') + q.label
          "
          :title="
            (quadCount(q) === 8 ? 'Clear ' : 'Select all of ') + q.label
          "
          @click="toggleQuad(q)"
        >
          <v-icon small :color="quadCount(q) === 8 ? 'white' : 'green darken-2'">
            {{
              quadCount(q) === 8
                ? "mdi-checkbox-marked-circle"
                : "mdi-checkbox-blank-circle-outline"
            }}
          </v-icon>
          <span class="gds-quad__name">{{ q.label }}</span>
          <span class="gds-quad__count">{{ quadCount(q) }}/8</span>
        </button>
        <div class="gds-quad__teeth">
          <button
            v-for="n in q.order"
            :key="q.code + n"
            type="button"
            class="gds-tooth"
            :class="{ 'is-on': value[key(q, n)] }"
            :aria-pressed="value[key(q, n)] ? 'true' : 'false'"
            :aria-label="q.code + n + ' (FDI ' + fdi(q, n) + ')'"
            :title="q.code + n + ' - FDI ' + fdi(q, n)"
            @click="toggleTooth(q, n)"
          >
            <span class="gds-tooth__icon gds-ico" aria-hidden="true">
              <component :is="key(q, n)" />
            </span>
            <span class="gds-tooth__num">{{ fdi(q, n) }}</span>
          </button>
        </div>
      </section>
    </div>
  </div>
</template>

<script>
import teethIcons from "./teethIcons";
import { QUADRANTS, toothKey } from "./config";

export default {
  name: "TeethChart",
  components: Object.assign({}, teethIcons),
  props: {
    // object of GammaTeeth{UR|UL|LR|LL}{1-8}: Boolean
    value: { type: Object, required: true },
  },
  data() {
    return { quadrants: QUADRANTS, width: 320, observer: null };
  },
  computed: {
    total() {
      return Object.keys(this.value).filter((k) => this.value[k]).length;
    },
    sizeClass() {
      if (this.width >= 640) return "gds-chart--wide";
      if (this.width >= 420) return "gds-chart--mid";
      return "gds-chart--narrow";
    },
  },
  mounted() {
    this.measure();
    if (typeof window !== "undefined" && window.ResizeObserver) {
      this.observer = new window.ResizeObserver(() => this.measure());
      this.observer.observe(this.$refs.chart);
    } else {
      window.addEventListener("resize", this.measure);
    }
  },
  beforeDestroy() {
    if (this.observer) this.observer.disconnect();
    window.removeEventListener("resize", this.measure);
  },
  methods: {
    measure() {
      if (this.$refs.chart) this.width = this.$refs.chart.clientWidth || 320;
    },
    key(q, n) {
      return toothKey(q.code, n);
    },
    fdi(q, n) {
      return q.fdi * 10 + n;
    },
    quadCount(q) {
      let c = 0;
      for (let n = 1; n <= 8; n++) if (this.value[toothKey(q.code, n)]) c++;
      return c;
    },
    emit(changes) {
      this.$emit("input", Object.assign({}, this.value, changes));
    },
    toggleTooth(q, n) {
      const k = toothKey(q.code, n);
      this.emit({ [k]: !this.value[k] });
    },
    toggleQuad(q) {
      const on = this.quadCount(q) !== 8;
      const ch = {};
      for (let n = 1; n <= 8; n++) ch[toothKey(q.code, n)] = on;
      this.emit(ch);
    },
    setAll(on) {
      const ch = {};
      Object.keys(this.value).forEach((k) => (ch[k] = on));
      this.emit(ch);
    },
  },
};
</script>
