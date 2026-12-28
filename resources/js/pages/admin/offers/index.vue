<template>
  <div class="gds-page">
    <gds-page-header title="Offers" subtitle="Time-limited offers for doctors or everyone" icon="mdi-tag-multiple-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Administration' }, { text: 'Offers' }]">
      <template #primary>
        <v-btn color="primary" depressed @click="edit()"><v-icon left>mdi-plus</v-icon>New offer</v-btn>
      </template>
    </gds-page-header>

    <div v-if="!loading && !offers.length" class="gds-card pa-6 text-center gds-caption">No offers yet. Create the first one.</div>
    <v-row>
      <v-col v-for="o in offers" :key="o.id" cols="12" md="6" xl="4">
        <div class="gds-card pa-4 offer-card">
          <div class="d-flex align-center mb-1">
            <v-chip small label :color="state(o).color" dark class="mr-2">{{ state(o).text }}</v-chip>
            <v-chip v-if="o.discount" small color="amber" class="mr-2">-{{ o.discount }}%</v-chip>
            <v-chip v-if="o.on_website" small outlined color="green"><v-icon left x-small>mdi-web</v-icon>On website</v-chip>
          </div>
          <div class="gds-h2">{{ o.title }}</div>
          <p class="gds-caption mb-1">{{ o.description }}</p>
          <div class="gds-caption">{{ o.starts_on }} to {{ o.ends_on }} &middot; {{ audienceText(o) }}</div>
          <div class="gds-caption" v-if="o.notified_at">Announced {{ o.notified_at.slice(0, 10) }}</div>
          <div class="mt-3 d-flex flex-wrap" style="gap: 6px">
            <v-btn small outlined color="green darken-2" @click="announce(o)"><v-icon left small>mdi-bullhorn-outline</v-icon>Announce</v-btn>
            <v-btn small text @click="edit(o)"><v-icon left small>mdi-pencil-outline</v-icon>Edit</v-btn>
            <v-btn small text color="red" @click="remove(o)"><v-icon left small>mdi-delete-outline</v-icon>Delete</v-btn>
          </div>
        </div>
      </v-col>
    </v-row>

    <v-dialog v-model="dialog" max-width="640" scrollable>
      <v-card>
        <v-card-title class="subtitle-1 font-weight-bold">{{ form.id ? "Edit offer" : "New offer" }}</v-card-title>
        <v-card-text>
          <v-row dense>
            <v-col cols="12" sm="6"><v-text-field v-model="form.title" label="Title (English) *" outlined dense></v-text-field></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.title_ar" label="Title (Arabic)" outlined dense></v-text-field></v-col>
            <v-col cols="12"><v-textarea v-model="form.description" label="Details (English)" rows="2" outlined dense></v-textarea></v-col>
            <v-col cols="12"><v-textarea v-model="form.description_ar" label="Details (Arabic)" rows="2" outlined dense></v-textarea></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model="form.starts_on" label="Starts *" type="date" outlined dense></v-text-field></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model="form.ends_on" label="Ends *" type="date" outlined dense></v-text-field></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model="form.discount" label="Discount %" type="number" min="1" max="100" outlined dense></v-text-field></v-col>
            <v-col cols="12"><v-select v-model="form.audience" :items="audiences" label="Who is it for?" outlined dense></v-select></v-col>
            <v-col v-if="form.audience === 'selected'" cols="12">
              <v-autocomplete v-model="form.doctor_ids" :items="doctors" item-text="name" item-value="id" label="Subscribed doctors" multiple chips small-chips outlined dense></v-autocomplete>
              <v-autocomplete v-model="form.patient_ids" :items="patients" :item-text="(p) => p.display_name + (p.code ? ' · ' + p.code : '')" item-value="id" label="Subscribed patients" multiple chips small-chips outlined dense></v-autocomplete>
            </v-col>
            <v-col cols="12">
              <v-select v-model="form.categories" :items="categories" label="Discount applies to (empty: everything)" multiple chips small-chips outlined dense></v-select>
            </v-col>
            <v-col cols="12">
              <v-switch v-model="form.on_website" :disabled="form.audience !== 'all'" label="Publish on the public website" class="mt-0"
                :hint="form.audience !== 'all' ? 'Only offers for everyone can be public' : ''" persistent-hint></v-switch>
            </v-col>
          </v-row>
          <v-alert v-if="error" type="error" text dense>{{ error }}</v-alert>
        </v-card-text>
        <v-card-actions>
          <v-spacer></v-spacer>
          <v-btn text @click="dialog = false">Cancel</v-btn>
          <v-btn color="green darken-2" dark depressed :loading="busy" @click="save">Save</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script>
import api from "@/services/ServicesConst";
import { confirmThen, errorText, toast } from "@/pages/admin/content/helpers";

// the local calendar day (toISOString would give yesterday just after midnight east of Greenwich)
const today = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const blank = () => ({ title: "", title_ar: "", description: "", description_ar: "", discount: null, starts_on: today(), ends_on: today(), audience: "all", doctor_ids: [], patient_ids: [], categories: [], on_website: true });

export default {
  name: "AdminOffers",
  data() {
    return {
      loading: true, offers: [], doctors: [], dialog: false, busy: false, error: "", form: blank(),
      patients: [], categories: [],
      audiences: [{ text: "Everyone", value: "all" }, { text: "All doctors", value: "doctors" }, { text: "All patients", value: "patients" }, { text: "Subscribed doctors and patients", value: "selected" }],
    };
  },
  created() {
    this.load();
  },
  methods: {
    load() {
      api.myApiClient.get("content/offers")
        .then((r) => { this.offers = r.data.offers; this.doctors = r.data.doctors; this.patients = r.data.patients; this.categories = r.data.categories; })
        .catch((e) => toast(this, errorText(e), true))
        .finally(() => (this.loading = false));
    },
    state(o) {
      if (o.ends_on < today()) return { text: "Ended", color: "grey" };
      if (o.starts_on > today()) return { text: "Scheduled", color: "blue" };
      return { text: "Running", color: "green darken-2" };
    },
    audienceText(o) {
      if (o.audience === "selected") return (o.doctor_ids || []).length + " doctor(s), " + (o.patient_ids || []).length + " patient(s)";
      return { doctors: "All doctors", patients: "All patients" }[o.audience] || "Everyone";
    },
    edit(o) {
      this.form = o ? { ...o, doctor_ids: o.doctor_ids || [], patient_ids: o.patient_ids || [], categories: o.categories || [] } : blank();
      this.error = "";
      this.dialog = true;
    },
    save() {
      this.busy = true;
      const data = { ...this.form, discount: this.form.discount || null };
      const call = data.id ? api.myApiClient.put("content/offers/" + data.id, data) : api.myApiClient.post("content/offers", data);
      call
        .then(() => { this.dialog = false; toast(this, "Offer saved."); this.load(); })
        .catch((e) => (this.error = errorText(e)))
        .finally(() => (this.busy = false));
    },
    announce(o) {
      confirmThen(this, "Send this offer now?", "People it is for get a notification.", () =>
        api.myApiClient.post("content/offers/" + o.id + "/announce").then((r) => { toast(this, r.data.message); this.load(); }));
    },
    remove(o) {
      confirmThen(this, "Delete this offer?", o.title, () => api.myApiClient.delete("content/offers/" + o.id).then(() => this.load()));
    },
  },
};
</script>

<style>
.offer-card {
  height: 100%;
}
</style>
