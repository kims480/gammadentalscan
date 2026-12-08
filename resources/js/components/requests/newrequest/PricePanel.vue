<template>
  <div v-if="!readonly || value" class="gds-price">
    <v-switch
      v-if="!readonly"
      :input-value="value"
      label="Calculate price"
      color="primary"
      dense
      hide-details
      class="mt-0 mb-2"
      @change="$emit('input', !!$event)"
    ></v-switch>
    <div v-else class="font-weight-bold mb-1">Price</div>
    <price-breakdown v-if="value && price" :price="price" />
    <div v-if="value && !price" class="caption grey--text">Calculating...</div>
  </div>
</template>

<script>
import PriceBreakdown from "../PriceBreakdown.vue";

export default {
  name: "PricePanel",
  components: { PriceBreakdown },
  props: {
    value: { type: Boolean, default: false },
    price: { type: Object, default: null },
    readonly: { type: Boolean, default: false },
  },
};
</script>

<style>
.gds-price {
  border: 1px solid var(--gds-line);
  border-radius: 12px;
  padding: 10px 12px;
  margin-bottom: 12px;
  background: var(--gds-tint);
}
/* in the side summary a long list scrolls inside the box and the total stays in view */
.gds-sticky .gds-price {
  max-height: 38vh;
  overflow: auto;
  padding-bottom: 0;
}
.gds-sticky .gds-price .pbd {
  padding-bottom: 8px;
}
.gds-sticky .gds-price .pbd__total {
  position: sticky;
  bottom: 0;
  background: var(--gds-tint);
  padding-bottom: 6px;
}
</style>
