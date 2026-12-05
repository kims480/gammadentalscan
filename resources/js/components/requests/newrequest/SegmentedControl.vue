<template>
  <div class="gds-seg" role="radiogroup" :aria-label="label">
    <button
      v-for="(opt, i) in options"
      :key="opt.value"
      type="button"
      class="gds-seg__btn"
      :class="{ 'is-on': value === opt.value }"
      role="radio"
      :aria-checked="value === opt.value ? 'true' : 'false'"
      :tabindex="value === opt.value || (value === null && i === 0) ? 0 : -1"
      @click="select(opt.value)"
      @keydown.right.prevent="move(i, $vuetify.rtl ? -1 : 1)"
      @keydown.left.prevent="move(i, $vuetify.rtl ? 1 : -1)"
    >
      {{ opt.label }}
    </button>
  </div>
</template>

<script>
export default {
  name: "SegmentedControl",
  props: {
    value: { type: [String, Number], default: null },
    options: { type: Array, required: true },
    label: { type: String, default: "" },
    allowDeselect: { type: Boolean, default: false },
  },
  methods: {
    select(v) {
      if (this.value === v && this.allowDeselect) this.$emit("input", null);
      else this.$emit("input", v);
    },
    move(i, step) {
      const n = this.options.length;
      const next = this.options[(i + step + n) % n];
      this.$emit("input", next.value);
      this.$nextTick(() => {
        const btns = this.$el.querySelectorAll(".gds-seg__btn");
        const idx = this.options.indexOf(next);
        if (btns[idx]) btns[idx].focus();
      });
    },
  },
};
</script>
