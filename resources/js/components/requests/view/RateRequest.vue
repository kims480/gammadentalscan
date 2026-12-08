<template>
  <section v-if="canRate" class="gdv-card no-print">
    <div class="gdv-card__body d-flex flex-wrap align-center" style="gap: 10px">
      <span class="font-weight-medium">{{ saved ? "Your rating" : "Rate this service" }}</span>
      <v-rating v-model="stars" color="amber darken-2" background-color="grey lighten-1" hover dense></v-rating>
      <v-text-field v-model="comment" label="Comment (optional)" maxlength="500" dense outlined hide-details style="min-width: 180px"></v-text-field>
      <v-btn small depressed color="green darken-2" dark :disabled="!stars" :loading="busy" @click="send">{{ saved ? "Update" : "Send" }}</v-btn>
    </div>
  </section>
</template>

<script>
// Shown to the referring doctor once a request is done or delivered.
import api from "@/services/ServicesConst";

export default {
  name: "RateRequest",
  props: { requestId: { type: [Number, String], required: true } },
  data: () => ({ canRate: false, saved: false, stars: 0, comment: "", busy: false }),
  created() {
    api.myApiClient
      .get("loyalty/requests/" + this.requestId + "/rating")
      .then((r) => {
        this.canRate = r.data.can_rate;
        if (r.data.rating) {
          this.saved = true;
          this.stars = r.data.rating.stars;
          this.comment = r.data.rating.comment || "";
        }
      })
      .catch(() => {});
  },
  methods: {
    send() {
      this.busy = true;
      api.myApiClient
        .post("loyalty/requests/" + this.requestId + "/rating", { stars: this.stars, comment: this.comment })
        .then((r) => {
          this.saved = true;
          this.$toasted.success(r.data.message, { position: "top-center" }).goAway(3000);
        })
        .finally(() => (this.busy = false));
    },
  },
};
</script>
