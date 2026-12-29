<template>
  <div>
    <v-alert text dense color="green darken-2" icon="mdi-package-variant-closed">
      A package gives several services one price together. When a request contains all of them, the system uses the package price by itself; anything extra keeps its own price.
      If more than one package fits, the patient gets the cheapest result.
    </v-alert>

    <v-progress-linear v-if="loading" indeterminate color="green darken-2"></v-progress-linear>
    <div v-else-if="!packages.length" class="gds-card pa-8 text-center">
      <v-icon size="48" color="green darken-2">mdi-package-variant-closed</v-icon>
      <div class="subtitle-1 font-weight-bold mt-2">No packages yet</div>
      <p class="gds-caption">For example: impaction with two or more teeth, for one price.</p>
      <v-btn color="primary" depressed @click="edit()"><v-icon left>mdi-plus</v-icon>Add package</v-btn>
    </div>

    <v-row v-else dense>
      <v-col v-for="p in packages" :key="p.id" cols="12" sm="6" lg="4">
        <div class="gds-card pkg" :class="{ 'pkg--off': !p.active }">
          <div class="d-flex align-start">
            <div class="flex-grow-1" style="min-width: 0">
              <b>{{ p.name }}</b>
              <div v-if="p.name_ar" class="gds-caption"><bdi>{{ p.name_ar }}</bdi></div>
            </div>
            <div class="text-end ml-2">
              <div class="pkg__price">{{ money(p.price) }} {{ currency }}</div>
              <div class="gds-caption" :class="{ 'pkg__dear': note(p).dear }">{{ note(p).text }}</div>
            </div>
          </div>
          <div class="my-2">
            <v-chip v-for="i in p.items" :key="i.code" x-small outlined color="green darken-2" class="mr-1 mb-1">{{ itemName(i) }}</v-chip>
          </div>
          <div class="d-flex align-center">
            <v-switch :input-value="p.active" dense hide-details class="mt-0 pt-0" :label="p.active ? 'In use' : 'Switched off'" @change="toggle(p)"></v-switch>
            <v-spacer></v-spacer>
            <v-btn icon small :aria-label="'Edit ' + p.name" @click="edit(p)"><v-icon small>mdi-pencil-outline</v-icon></v-btn>
            <v-btn icon small :aria-label="'Delete ' + p.name" @click="remove(p)"><v-icon small color="red">mdi-delete-outline</v-icon></v-btn>
          </div>
        </div>
      </v-col>
    </v-row>

    <v-dialog v-model="dialog" max-width="720" scrollable>
      <v-card>
        <v-card-title class="subtitle-1 font-weight-bold">{{ form.id ? "Edit package" : "Add package" }}</v-card-title>
        <v-card-text>
          <v-row dense>
            <v-col cols="12" sm="6"><v-text-field v-model="form.name" label="Package name (English) *" outlined dense></v-text-field></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.name_ar" label="Package name (Arabic)" outlined dense></v-text-field></v-col>
            <v-col cols="12">
              <v-autocomplete v-model="form.codes" :items="choices" item-text="name" item-value="code" label="Services in this package" multiple chips small-chips deletable-chips outlined dense
                :filter="match" :menu-props="{ closeOnContentClick: false }" hide-details>
                <template #item="{ item, on, attrs }">
                  <v-list-item v-bind="attrs" v-on="on">
                    <v-list-item-action class="mr-3"><v-checkbox :input-value="attrs.inputValue" color="green darken-2"></v-checkbox></v-list-item-action>
                    <v-list-item-content><v-list-item-title>{{ item.name }}</v-list-item-title><v-list-item-subtitle>{{ item.category }}</v-list-item-subtitle></v-list-item-content>
                    <v-list-item-action-text>{{ item.price === null ? "no price" : money(item.price) }}</v-list-item-action-text>
                  </v-list-item>
                </template>
              </v-autocomplete>
            </v-col>
            <v-col cols="12" class="pkg__teeth">
              <v-checkbox v-model="form.anyTeeth" label="CBCT teeth: any teeth the doctor chooses" color="green darken-2" hide-details class="mt-0"></v-checkbox>
              <template v-if="form.anyTeeth">
                <v-text-field v-model.number="form.min" type="number" min="1" max="32" label="From" suffix="teeth" outlined dense hide-details class="pkg__num"></v-text-field>
                <v-text-field v-model.number="form.max" type="number" min="1" max="32" label="Up to" placeholder="no limit" persistent-placeholder suffix="teeth" clearable outlined dense hide-details class="pkg__num"></v-text-field>
              </template>
            </v-col>
            <v-col cols="12" sm="5"><v-text-field v-model="form.price" label="Package price *" type="number" min="0" :suffix="currency" outlined dense hide-details></v-text-field></v-col>
            <v-col cols="12" sm="7" class="d-flex align-center">
              <span class="body-2" :class="{ 'pkg__dear': formNote.dear }">{{ formNote.text }}</span>
            </v-col>
            <v-col cols="12" class="d-flex flex-wrap" style="gap: 24px">
              <v-switch v-model="form.active" label="In use" hide-details></v-switch>
              <v-switch v-model="form.allow_offers" label="Offers can lower this price further" hide-details></v-switch>
            </v-col>
          </v-row>
          <v-alert v-if="error" type="error" text dense class="mt-3">{{ error }}</v-alert>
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

const ANY = "cbct.tooth.*"; // ServicePackage::ANY_TEETH
const blank = () => ({ id: null, name: "", name_ar: "", price: "", codes: [], anyTeeth: false, min: 2, max: null, active: true, allow_offers: false });

export default {
  name: "ServicePackages",
  data: () => ({ loading: true, packages: [], services: [], currency: "EGP", dialog: false, busy: false, error: "", form: blank() }),
  computed: {
    byCode() {
      return this.services.reduce((all, s) => Object.assign(all, { [s.code]: s }), {});
    },
    // the 32 single teeth come last: most packages use "any teeth" instead
    choices() {
      const tooth = (s) => (s.code.indexOf("cbct.tooth.") === 0 ? 1 : 0);
      return this.services.slice().sort((a, b) => tooth(a) - tooth(b));
    },
    formItems() {
      const f = this.form;
      const items = f.codes.map((code) => ({ code }));
      if (f.anyTeeth) items.push({ code: ANY, min: Number(f.min) || 1, max: Number(f.max) || null });
      return items;
    },
    formNote() {
      if (!this.formItems.length) return { text: "Choose the services first." };
      return this.note({ items: this.formItems, price: this.form.price });
    },
  },
  created() {
    this.load();
  },
  methods: {
    load() {
      return api.myApiClient.get("content/packages")
        .then((r) => { this.packages = r.data.packages; this.services = r.data.services; this.currency = r.data.currency; })
        .catch((e) => toast(this, errorText(e), true))
        .finally(() => (this.loading = false));
    },
    money(v) {
      return Number(v || 0).toLocaleString("en", { maximumFractionDigits: 3 });
    },
    itemName(i) {
      if (i.code !== ANY) return (this.byCode[i.code] || {}).name || i.code + " (no longer available)";
      if (i.max === i.min) return i.min + (i.min === 1 ? " tooth" : " teeth") + ", any";
      return i.max ? "Any " + i.min + " to " + i.max + " teeth" : "Any " + i.min + " or more teeth";
    },
    /** What the same services cost one by one (with the smallest number of teeth). */
    note(p) {
      let sum = 0;
      let open = false;
      (p.items || []).forEach((i) => {
        if (i.code === ANY) {
          const prices = this.services.filter((s) => s.code.indexOf("cbct.tooth.") === 0 && s.price !== null).map((s) => s.price);
          sum += (i.min || 1) * (prices.length ? Math.min(...prices) : 0);
          open = i.max !== i.min;
        } else sum += (this.byCode[i.code] || {}).price || 0;
      });
      const base = (open ? "separately from " : "separately ") + this.money(sum) + " " + this.currency;
      if (p.price === "" || p.price === null) return { text: base };
      if (Number(p.price) > sum && !open) return { text: base + ": cheaper, so the package would not be used", dear: true };
      return { text: base };
    },
    match(item, q) {
      return [item.name, item.name_ar, item.category].some((v) => String(v || "").toLowerCase().indexOf(q.toLowerCase()) > -1);
    },
    edit(p) {
      this.form = blank();
      if (p) {
        const teeth = p.items.find((i) => i.code === ANY);
        Object.assign(this.form, p, { codes: p.items.filter((i) => i.code !== ANY).map((i) => i.code), anyTeeth: !!teeth });
        if (teeth) Object.assign(this.form, { min: teeth.min, max: teeth.max });
      }
      this.error = "";
      this.dialog = true;
    },
    send(p, items) {
      const data = { name: p.name, name_ar: p.name_ar, price: p.price, active: p.active, allow_offers: p.allow_offers, items };
      return p.id ? api.myApiClient.put("content/packages/" + p.id, data) : api.myApiClient.post("content/packages", data);
    },
    save() {
      this.busy = true;
      this.error = "";
      this.send(this.form, this.formItems)
        .then(() => { this.dialog = false; toast(this, "Package saved."); return this.load(); })
        .catch((e) => (this.error = errorText(e)))
        .finally(() => (this.busy = false));
    },
    toggle(p) {
      this.send({ ...p, active: !p.active }, p.items).catch((e) => toast(this, errorText(e), true)).finally(() => this.load());
    },
    remove(p) {
      confirmThen(this, "Delete this package?", p.name + ". Prices already saved on requests stay as they are.", () =>
        api.myApiClient.delete("content/packages/" + p.id).then(() => this.load()));
    },
  },
};
</script>

<style>
.pkg {
  height: 100%;
  padding: 12px 14px;
}
.pkg--off {
  opacity: 0.6;
}
.pkg__price {
  font-size: 18px;
  font-weight: 800;
  color: #1e6b3c;
  white-space: nowrap;
}
.pkg__dear {
  color: #c05600 !important;
}
.pkg__teeth {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px 16px;
}
.pkg__num {
  flex: 0 0 165px;
}
</style>
