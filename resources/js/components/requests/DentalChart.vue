<template>
  <!-- the markup comes from dentalChartSvg(): fixed shapes and numbers, no user text -->
  <div class="dental-chart" dir="ltr" v-html="svg"></div>
</template>

<script>
import { dentalChartSvg } from "./dentalChart";

export default {
  name: "DentalChart",
  // GammaTeeth{UR|UL|LR|LL}{1-8}: Boolean
  props: { value: { type: Object, default: () => ({}) } },
  computed: {
    svg() {
      return dentalChartSvg(this.value);
    },
  },
};
</script>

<style>
.dental-chart {
  width: 100%;
  overflow-x: auto;
}
.dental-chart svg {
  min-width: 360px;
}
</style>
