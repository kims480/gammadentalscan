<template>
  <section v-if="price" class="gdv-card gdv-price" aria-labelledby="gdv-price-title">
    <header class="gdv-card__head">
      <v-icon color="green darken-2" class="mr-2">mdi-cash-multiple</v-icon>
      <h2 id="gdv-price-title" class="gdv-card__title">Price</h2>
      <v-chip x-small class="ml-2" :color="saved ? 'green lighten-5' : 'amber lighten-4'">{{ saved ? "Saved" : "Estimate" }}</v-chip>
      <v-spacer></v-spacer>
      <template v-if="canSave">
        <v-btn small outlined color="green darken-2" class="no-print" :loading="busy" @click="save">
          <v-icon left small>mdi-content-save-outline</v-icon>{{ saved ? "Recalculate" : "Save price" }}
        </v-btn>
        <v-btn v-if="saved" small depressed color="primary" class="no-print ml-2" :to="{ name: 'billing', query: { request: requestId } }">
          <v-icon left small>mdi-cash-plus</v-icon>Payments
        </v-btn>
        <v-btn v-if="saved" small text class="no-print" @click="forget">Unsave</v-btn>
      </template>
    </header>
    <div class="gdv-card__body">
      <price-breakdown :price="price" />
      <div class="caption grey--text mt-2">
        {{ saved ? "Saved " + String(price.saved_at).slice(0, 10) + (price.saved_by ? " by " + price.saved_by : "") + "." : "From the current price list. Save it to keep this amount." }}
      </div>
    </div>
  </section>
</template>

<script>
// Only people with the "view prices" permission get an answer from the server; for others nothing is shown.
import api from "@/services/ServicesConst";
import PriceBreakdown from "../PriceBreakdown.vue";

export default {
  name: "PriceCard",
  components: { PriceBreakdown },
  props: { requestId: { type: [Number, String], required: true } },
  data: () => ({ price: null, saved: false, canSave: false, busy: false }),
  created() {
    api.myApiClient
      .get("pricing/access")
      .then((a) => (a.data.view ? api.myApiClient.get("pricing/requests/" + this.requestId) : null))
      .then((r) => r && this.apply(r.data))
      .catch(() => {});
  },
  methods: {
    apply(d) {
      this.price = d.price;
      this.saved = d.saved;
      if (d.can_save !== undefined) this.canSave = d.can_save;
    },
    run(call) {
      this.busy = true;
      call
        .then((r) => this.apply(r.data))
        .catch((e) => this.$toasted.error((e.response && e.response.data && e.response.data.message) || "Please try again.", { position: "top-center" }).goAway(4000))
        .finally(() => (this.busy = false));
    },
    save() {
      this.run(api.myApiClient.post("pricing/requests/" + this.requestId));
    },
    forget() {
      this.run(api.myApiClient.delete("pricing/requests/" + this.requestId));
    },
  },
};
</script>
