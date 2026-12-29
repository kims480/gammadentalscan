<template>
  <div class="pbd">
    <div v-if="!price.lines.length" class="pbd__empty">Nothing priced is selected yet.</div>
    <template v-else>
      <div v-for="(l, i) in price.lines" :key="i" class="pbd__line">
        <span>
          <v-icon v-if="l.package" x-small color="green darken-2">mdi-package-variant-closed</v-icon>
          {{ l.label }}<small v-if="l.qty > 1"> &times; {{ l.qty }}</small>
          <small v-if="l.package" class="pbd__in">Package: {{ l.includes.join(" + ") }}</small>
        </span>
        <span><small v-if="l.package && l.separately > l.amount"><s>{{ money(l.separately) }}</s></small> {{ money(l.amount) }}</span>
      </div>
      <div class="pbd__line pbd__sub"><span>Subtotal</span><span>{{ money(price.subtotal) }}</span></div>
      <div v-if="price.offer" class="pbd__line pbd__offer">
        <span>
          <v-icon x-small color="green darken-2">mdi-tag-outline</v-icon>
          {{ price.offer.title }} (-{{ price.offer.discount }}%)
          <small v-if="price.offer.for !== 'everyone'">&middot; {{ price.offer.for }} offer</small>
        </span>
        <span>-{{ money(price.offer.amount) }}</span>
      </div>
      <div class="pbd__line pbd__total"><span>Total</span><span>{{ money(price.total) }} {{ price.currency }}</span></div>
    </template>
    <div v-if="price.missing && price.missing.length" class="pbd__missing">
      Not included (no price set): {{ price.missing.join(", ") }}
    </div>
  </div>
</template>

<script>
export default {
  name: "PriceBreakdown",
  props: { price: { type: Object, required: true } },
  methods: {
    money(v) {
      return Number(v || 0).toLocaleString("en", { maximumFractionDigits: 3 });
    },
  },
};
</script>

<style>
.pbd {
  font-size: 13px;
  color: #1d2f24;
}
.pbd__line {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  padding: 2px 0;
}
.pbd__line > span:last-child {
  white-space: nowrap;
}
.pbd__line small {
  color: var(--gds-muted);
}
.pbd__in {
  display: block;
}
.pbd__sub {
  border-top: 1px dashed #d5e2da;
  margin-top: 4px;
  padding-top: 6px;
}
.pbd__offer {
  color: #1e6b3c;
}
.pbd__total {
  border-top: 2px solid #1e6b3c;
  margin-top: 4px;
  padding-top: 6px;
  font-size: 16px;
  font-weight: 800;
}
.pbd__empty,
.pbd__missing {
  color: var(--gds-muted);
  font-size: 12px;
  padding-top: 4px;
}
</style>
