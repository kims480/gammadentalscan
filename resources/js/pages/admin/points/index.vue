<template>
  <div class="gds-page">
    <gds-page-header title="Points and ratings" subtitle="Reward doctors and patients, and collect their opinion" icon="mdi-star-circle-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Administration' }, { text: 'Points and ratings' }]">
      <template #primary>
        <v-btn color="primary" depressed @click="openAdjust()"><v-icon left>mdi-plus-minus</v-icon>Give / take points</v-btn>
      </template>
    </gds-page-header>

    <div v-if="!data" class="gds-card pa-4"><gds-skeleton type="lines" :rows="5" /></div>
    <v-row v-else>
      <v-col cols="12" lg="6">
        <div class="gds-card pa-4">
          <div class="d-flex align-center mb-2">
            <div class="gds-h2 flex-grow-1">Leaderboard</div>
            <v-btn-toggle v-model="board" mandatory dense color="green darken-2">
              <v-btn small value="doctors">Doctors</v-btn>
              <v-btn small value="patients">Patients</v-btn>
            </v-btn-toggle>
          </div>
          <v-simple-table dense>
            <thead><tr><th>#</th><th>Name</th><th>Level</th><th class="text-right">Earned</th><th class="text-right">Balance</th></tr></thead>
            <tbody>
              <tr v-for="(p, i) in data[board]" :key="p.id">
                <td>{{ ["🥇", "🥈", "🥉"][i] || i + 1 }}</td>
                <td><span dir="auto">{{ p.name }}</span><div class="gds-caption" dir="ltr">{{ p.code }}</div></td>
                <td><v-chip x-small :color="tierColor(p.tier)">{{ p.tier }}</v-chip></td>
                <td class="text-right">{{ p.earned }}</td>
                <td class="text-right"><b>{{ p.balance }}</b></td>
              </tr>
              <tr v-if="!data[board].length"><td colspan="5" class="text-center gds-caption py-4">Points appear when requests are completed.</td></tr>
            </tbody>
          </v-simple-table>
        </div>
      </v-col>

      <v-col cols="12" lg="6">
        <div class="gds-card pa-4 mb-4">
          <div class="gds-h2 mb-2">How points are earned</div>
          <v-row dense>
            <v-col v-for="r in ruleList" :key="r.id" cols="6">
              <v-text-field v-model.number="data.rules[r.id]" :label="r.label" type="number" min="0" outlined dense hide-details></v-text-field>
            </v-col>
          </v-row>
          <div class="gds-caption mt-2">Levels by points earned: Bronze 0, Silver 100, Gold 300, Platinum 700.</div>
          <div class="text-right"><v-btn small depressed color="green darken-2" dark @click="saveRules">Save rules</v-btn></div>
        </div>

        <div class="gds-card pa-4">
          <div class="d-flex align-center mb-2">
            <div class="gds-h2 flex-grow-1">Rewards</div>
            <v-btn small outlined color="green darken-2" @click="editReward()"><v-icon left small>mdi-plus</v-icon>Add reward</v-btn>
          </div>
          <div v-if="!data.rewards.length" class="gds-caption">For example: "Free panoramic X-ray" for 100 points.</div>
          <div v-for="r in data.rewards" :key="r.id" class="d-flex align-center py-1">
            <v-icon small class="mr-2" color="amber darken-2">mdi-gift-outline</v-icon>
            <span class="flex-grow-1">{{ r.title }} <span class="gds-caption">&middot; {{ r.audience }}s &middot; {{ r.cost }} points{{ r.active ? "" : " (off)" }}</span></span>
            <v-btn small text color="green darken-2" @click="openRedeem(r)">Redeem</v-btn>
            <v-btn icon small aria-label="Edit reward" @click="editReward(r)"><v-icon small>mdi-pencil-outline</v-icon></v-btn>
            <v-btn icon small aria-label="Delete reward" @click="removeReward(r)"><v-icon small color="red">mdi-delete-outline</v-icon></v-btn>
          </div>
        </div>
      </v-col>

      <v-col cols="12">
        <div class="gds-card pa-4">
          <div class="gds-h2 mb-2">Ratings <span class="gds-caption" v-if="data.count">average {{ data.average }} of 5, from {{ data.count }}</span></div>
          <div v-if="!data.ratings.length" class="gds-caption">Doctors rate from the request page; patients from the link you share with them.</div>
          <div v-for="r in data.ratings" :key="r.id" class="d-flex align-center py-2 rating-row">
            <span class="rating-stars">{{ "★".repeat(r.stars) }}<span class="grey--text text--lighten-1">{{ "★".repeat(5 - r.stars) }}</span></span>
            <span class="flex-grow-1">
              <b>{{ r.name }}</b> <span class="gds-caption">{{ r.source }} &middot; {{ r.rq_num }}<span v-if="r.patient" dir="auto"> &middot; {{ r.patient }}</span> &middot; {{ r.created_at }}</span>
              <div v-if="r.comment">{{ r.comment }}</div>
            </span>
            <v-switch :input-value="r.published" label="On website" dense hide-details class="mt-0" @change="publish(r, $event)"></v-switch>
          </div>
        </div>
      </v-col>
    </v-row>

    <v-dialog v-model="adjust.open" max-width="460">
      <v-card>
        <v-card-title class="subtitle-1 font-weight-bold">{{ adjust.reward ? "Redeem: " + adjust.reward.title : "Give or take points" }}</v-card-title>
        <v-card-text v-if="data">
          <v-select v-if="!adjust.reward" v-model="adjust.type" :items="[{ text: 'Doctor', value: 'doctor' }, { text: 'Patient', value: 'patient' }]" label="For" outlined dense></v-select>
          <v-autocomplete v-model="adjust.id" :items="data.people[adjust.reward ? adjust.reward.audience : adjust.type]" item-text="name" item-value="id" label="Person" outlined dense></v-autocomplete>
          <template v-if="!adjust.reward">
            <v-text-field v-model.number="adjust.amount" label="Points (negative to take away)" type="number" outlined dense></v-text-field>
            <v-text-field v-model="adjust.reason" label="Reason" outlined dense></v-text-field>
          </template>
          <v-alert v-if="adjust.error" type="error" text dense>{{ adjust.error }}</v-alert>
        </v-card-text>
        <v-card-actions>
          <v-spacer></v-spacer>
          <v-btn text @click="adjust.open = false">Cancel</v-btn>
          <v-btn color="green darken-2" dark depressed @click="submitAdjust">Confirm</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="reward.open" max-width="440">
      <v-card>
        <v-card-title class="subtitle-1 font-weight-bold">{{ reward.id ? "Edit reward" : "Add reward" }}</v-card-title>
        <v-card-text>
          <v-text-field v-model="reward.title" label="Reward" outlined dense></v-text-field>
          <v-text-field v-model.number="reward.cost" label="Cost in points" type="number" min="1" outlined dense></v-text-field>
          <v-select v-model="reward.audience" :items="[{ text: 'Doctors', value: 'doctor' }, { text: 'Patients', value: 'patient' }]" label="For" outlined dense></v-select>
          <v-switch v-model="reward.active" label="Active" class="mt-0"></v-switch>
          <v-alert v-if="reward.error" type="error" text dense>{{ reward.error }}</v-alert>
        </v-card-text>
        <v-card-actions>
          <v-spacer></v-spacer>
          <v-btn text @click="reward.open = false">Cancel</v-btn>
          <v-btn color="green darken-2" dark depressed @click="saveReward">Save</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script>
import api from "@/services/ServicesConst";
import { confirmThen, errorText, toast } from "@/pages/admin/content/helpers";

export default {
  name: "AdminPoints",
  data() {
    return {
      data: null,
      board: "doctors",
      ruleList: [
        { id: "doctor_request", label: "Doctor: completed request" }, { id: "patient_request", label: "Patient: completed scan" },
        { id: "doctor_rating", label: "Doctor: gives a rating" }, { id: "patient_rating", label: "Patient: gives a rating" },
      ],
      adjust: { open: false, reward: null, type: "doctor", id: null, amount: 10, reason: "", error: "" },
      reward: { open: false, title: "", cost: 100, audience: "doctor", active: true, error: "" },
    };
  },
  created() {
    this.load();
  },
  methods: {
    load() {
      api.myApiClient.get("loyalty").then((r) => (this.data = r.data)).catch((e) => toast(this, errorText(e), true));
    },
    tierColor(t) {
      return { Platinum: "deep-purple lighten-4", Gold: "amber lighten-3", Silver: "blue-grey lighten-4" }[t] || "brown lighten-4";
    },
    saveRules() {
      api.myApiClient.put("loyalty/rules", this.data.rules).then((r) => toast(this, r.data.message)).catch((e) => toast(this, errorText(e), true));
    },
    openAdjust() {
      this.adjust = { open: true, reward: null, type: "doctor", id: null, amount: 10, reason: "", error: "" };
    },
    openRedeem(r) {
      this.adjust = { open: true, reward: r, type: r.audience, id: null, amount: 0, reason: "", error: "" };
    },
    submitAdjust() {
      const a = this.adjust;
      const call = a.reward
        ? api.myApiClient.post("loyalty/rewards/" + a.reward.id + "/redeem", { id: a.id })
        : api.myApiClient.post("loyalty/points", { type: a.type, id: a.id, amount: a.amount, reason: a.reason });
      call.then((r) => { a.open = false; toast(this, r.data.message); this.load(); }).catch((e) => (a.error = errorText(e)));
    },
    editReward(r) {
      this.reward = Object.assign({ open: true, title: "", cost: 100, audience: "doctor", active: true, error: "" }, r || {});
    },
    saveReward() {
      const r = this.reward;
      const call = r.id ? api.myApiClient.put("loyalty/rewards/" + r.id, r) : api.myApiClient.post("loyalty/rewards", r);
      call.then(() => { r.open = false; this.load(); }).catch((e) => (r.error = errorText(e)));
    },
    removeReward(r) {
      confirmThen(this, "Delete this reward?", r.title, () => api.myApiClient.delete("loyalty/rewards/" + r.id).then(() => this.load()));
    },
    publish(r, value) {
      api.myApiClient.put("loyalty/ratings/" + r.id, { published: !!value }).then(() => this.load()).catch((e) => toast(this, errorText(e), true));
    },
  },
};
</script>

<style>
.rating-row {
  gap: 14px;
  border-bottom: 1px solid #eef3f0;
}
.rating-stars {
  color: #f5a623;
  white-space: nowrap;
}
</style>
