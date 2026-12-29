<template>
  <div class="gds-page">
    <gds-page-header title="Services" subtitle="Scan services, prices and what the website shows" icon="mdi-tooth-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Administration' }, { text: 'Services' }]">
      <template #primary>
        <v-btn v-if="tab === 0" color="primary" depressed @click="edit()"><v-icon left>mdi-plus</v-icon>Add service</v-btn>
        <v-btn v-else color="primary" depressed @click="$refs.packages.edit()"><v-icon left>mdi-plus</v-icon>Add package</v-btn>
      </template>
      <template #actions>
        <v-text-field v-model="currency" label="Currency" dense outlined hide-details style="max-width: 130px" @change="saveCurrency"></v-text-field>
        <v-btn outlined href="/#prices" target="_blank"><v-icon left>mdi-open-in-new</v-icon>View website</v-btn>
      </template>
    </gds-page-header>

    <v-tabs v-model="tab" color="green darken-2" background-color="transparent" class="mb-3">
      <v-tab><v-icon left small>mdi-tooth-outline</v-icon>Services</v-tab>
      <v-tab><v-icon left small>mdi-package-variant-closed</v-icon>Packages</v-tab>
    </v-tabs>

    <service-packages v-if="tab === 1" ref="packages"></service-packages>
    <div v-else class="gds-card">
      <div class="d-flex flex-wrap align-center pa-3" style="gap: 10px">
        <v-text-field v-model="search" prepend-inner-icon="mdi-magnify" label="Search services" dense outlined hide-details clearable style="max-width: 260px"></v-text-field>
        <v-select v-model="category" :items="categories" label="Category" dense outlined hide-details clearable style="max-width: 240px"></v-select>
        <v-spacer></v-spacer>
        <v-text-field v-model="bulkPrice" label="New price" type="number" min="0" dense outlined hide-details style="max-width: 130px"></v-text-field>
        <v-btn outlined color="green darken-2" :disabled="!(search || category) || bulkPrice === '' || !shown.length" :loading="bulkBusy" @click="applyBulk">
          Set price for {{ search || category ? shown.length : 0 }} shown
        </v-btn>
      </div>
      <v-data-table :headers="headers" :items="shown" :loading="loading" :items-per-page="25" no-data-text="No services yet. Add the first one.">
        <template v-slot:item.name="{ item }">
          <b>{{ item.name }}</b><div class="gds-caption" v-if="item.name_ar">{{ item.name_ar }}</div>
        </template>
        <template v-slot:item.price="{ item }">{{ item.price === null ? "-" : item.price + " " + currency }}</template>
        <template v-slot:item.available="{ item }">
          <v-switch :input-value="item.available" dense hide-details class="mt-0" aria-label="Available" @change="toggle(item, 'available')"></v-switch>
        </template>
        <template v-slot:item.on_website="{ item }">
          <v-switch :input-value="item.on_website" dense hide-details class="mt-0" aria-label="On website" @change="toggle(item, 'on_website')"></v-switch>
        </template>
        <template v-slot:item.actions="{ item }">
          <v-btn icon small aria-label="Edit service" @click="edit(item)"><v-icon small>mdi-pencil-outline</v-icon></v-btn>
          <v-btn icon small aria-label="Delete service" @click="remove(item)"><v-icon small color="red">mdi-delete-outline</v-icon></v-btn>
        </template>
      </v-data-table>
    </div>

    <v-dialog v-model="dialog" max-width="640" scrollable>
      <v-card>
        <v-card-title class="subtitle-1 font-weight-bold">{{ form.id ? "Edit service" : "Add service" }}</v-card-title>
        <v-card-text>
          <v-row dense>
            <v-col cols="12" sm="6"><v-text-field v-model="form.name" label="Name (English) *" outlined dense></v-text-field></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.name_ar" label="Name (Arabic)" outlined dense></v-text-field></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.category" label="Category" outlined dense></v-text-field></v-col>
            <v-col cols="6" sm="3"><v-text-field v-model="form.price" label="Price" type="number" min="0" outlined dense></v-text-field></v-col>
            <v-col cols="6" sm="3"><v-text-field v-model="form.sort" label="Order" type="number" min="0" outlined dense></v-text-field></v-col>
            <v-col cols="12"><v-textarea v-model="form.description" label="Description (English)" rows="2" outlined dense></v-textarea></v-col>
            <v-col cols="12"><v-textarea v-model="form.description_ar" label="Description (Arabic)" rows="2" outlined dense></v-textarea></v-col>
            <v-col cols="12" class="d-flex flex-wrap" style="gap: 24px">
              <v-switch v-model="form.available" label="Available" class="mt-0"></v-switch>
              <v-switch v-model="form.on_website" label="Show on website" class="mt-0"></v-switch>
              <v-switch v-model="form.show_price" label="Show the price" class="mt-0"></v-switch>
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
import ServicePackages from "./packages.vue";
import { confirmThen, errorText, toast } from "@/pages/admin/content/helpers";

const blank = () => ({ name: "", name_ar: "", category: "", description: "", description_ar: "", price: null, sort: 0, available: true, on_website: true, show_price: true });

export default {
  name: "AdminServices",
  components: { ServicePackages },
  data() {
    return {
      tab: this.$route.query.tab === "packages" ? 1 : 0,
      search: "", category: null, bulkPrice: "", bulkBusy: false,
      loading: true, services: [], currency: "EGP", dialog: false, busy: false, error: "", form: blank(),
      headers: [
        { text: "Service", value: "name" }, { text: "Category", value: "category" }, { text: "Price", value: "price" },
        { text: "Available", value: "available" }, { text: "On website", value: "on_website" }, { text: "", value: "actions", sortable: false, align: "end" },
      ],
    };
  },
  computed: {
    categories() {
      return [...new Set(this.services.map((s) => s.category).filter(Boolean))];
    },
    shown() {
      const q = (this.search || "").trim().toLowerCase();
      return this.services.filter((s) => (!this.category || s.category === this.category) && (!q || s.name.toLowerCase().indexOf(q) !== -1));
    },
  },
  created() {
    this.load();
  },
  methods: {
    load() {
      api.myApiClient.get("content/services")
        .then((r) => { this.services = r.data.services; this.currency = r.data.currency; })
        .catch((e) => toast(this, errorText(e), true))
        .finally(() => (this.loading = false));
    },
    edit(item) {
      this.form = item ? { ...item } : blank();
      this.error = "";
      this.dialog = true;
    },
    request(item) {
      const data = { ...item, price: item.price === "" ? null : item.price };
      return item.id ? api.myApiClient.put("content/services/" + item.id, data) : api.myApiClient.post("content/services", data);
    },
    save() {
      this.busy = true;
      this.request(this.form)
        .then(() => { this.dialog = false; toast(this, "Service saved."); this.load(); })
        .catch((e) => (this.error = errorText(e)))
        .finally(() => (this.busy = false));
    },
    toggle(item, field) {
      this.request({ ...item, [field]: !item[field] }).then(() => this.load()).catch((e) => toast(this, errorText(e), true));
    },
    applyBulk() {
      const items = this.shown.slice();
      const price = this.bulkPrice;
      confirmThen(this, "Change " + items.length + " prices?", "Each of them becomes " + price + " " + this.currency + ".", async () => {
        this.bulkBusy = true;
        try {
          await api.myApiClient.put("content/service-prices", { ids: items.map((i) => i.id), price });
          toast(this, items.length + " prices changed.");
          this.bulkPrice = "";
        } catch (e) {
          toast(this, errorText(e), true);
        } finally {
          this.bulkBusy = false;
          this.load();
        }
      });
    },
    remove(item) {
      confirmThen(this, "Delete this service?", item.name, () =>
        api.myApiClient.delete("content/services/" + item.id).then(() => this.load()));
    },
    saveCurrency() {
      api.myApiClient.put("content/currency", { currency: this.currency }).then(() => toast(this, "Currency saved."));
    },
  },
};
</script>
