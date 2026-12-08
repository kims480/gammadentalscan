<template>
  <div class="gds-page">
    <gds-page-header title="My rewards" subtitle="Points, rewards and offers for you" icon="mdi-gift-outline" :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'My rewards' }]" />
    <div v-if="!data" class="gds-card pa-4"><gds-skeleton type="lines" :rows="4" /></div>
    <v-row v-else>
      <v-col cols="12" md="4">
        <div class="gds-card pa-5 text-center">
          <v-icon size="46" color="amber darken-2">mdi-star-circle</v-icon>
          <div class="text-h3 font-weight-bold">{{ data.points.balance }}</div>
          <div class="gds-caption">points to spend</div>
          <v-chip class="mt-2" color="amber lighten-3">{{ data.points.tier }} level</v-chip>
          <div class="gds-caption mt-2">{{ data.points.earned }} earned so far</div>
        </div>
      </v-col>
      <v-col cols="12" md="8">
        <div class="gds-card pa-4">
          <div class="gds-h2 mb-2">Rewards</div>
          <div v-if="!data.rewards.length" class="gds-caption">Rewards will appear here soon.</div>
          <div v-for="r in data.rewards" :key="r.title" class="mb-3">
            <div class="d-flex"><span class="flex-grow-1">{{ r.title }}</span><b>{{ r.cost }} points</b></div>
            <v-progress-linear :value="Math.min(100, (data.points.balance / r.cost) * 100)" color="green darken-2" height="8" rounded></v-progress-linear>
          </div>
          <div class="gds-caption">Ask the centre to redeem a reward once you have enough points.</div>
        </div>
      </v-col>
      <v-col v-for="o in data.offers" :key="o.id" cols="12" md="6">
        <div class="gds-card pa-4">
          <v-chip v-if="o.discount" small color="amber" class="mb-1">-{{ o.discount }}%</v-chip>
          <div class="gds-h2">{{ o.title }}</div>
          <p class="gds-caption mb-1">{{ o.description }}</p>
          <div class="gds-caption">Until {{ o.ends_on }}</div>
        </div>
      </v-col>
      <v-col cols="12">
        <div class="gds-card pa-4">
          <div class="gds-h2 mb-2">History</div>
          <div v-if="!data.history.length" class="gds-caption">Points appear when your requests are completed.</div>
          <div v-for="(h, i) in data.history" :key="i" class="d-flex py-1">
            <span class="flex-grow-1">{{ h.reason }} <span class="gds-caption">{{ (h.created_at || "").slice(0, 10) }}</span></span>
            <b :class="h.amount > 0 ? 'green--text text--darken-2' : 'red--text'">{{ h.amount > 0 ? "+" : "" }}{{ h.amount }}</b>
          </div>
        </div>
      </v-col>
    </v-row>
  </div>
</template>

<script>
import api from "@/services/ServicesConst";

export default {
  name: "DoctorRewards",
  data: () => ({ data: null }),
  created() {
    api.myApiClient.get("loyalty/mine").then((r) => (this.data = r.data));
  },
};
</script>
