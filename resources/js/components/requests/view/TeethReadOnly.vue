<template>
  <dental-chart :value="value" class="gdv-teeth" />
</template>

<script>
// Read-only dental chart of a request.
import DentalChart from "../DentalChart.vue";

export default {
  name: "TeethReadOnly",
  components: { DentalChart },
  props: {
    // GammaTeeth{UR|UL|LR|LL}{1-8}: Boolean
    value: { type: Object, required: true },
  },
};
</script>
