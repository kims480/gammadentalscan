<template>
  <div class="gds-page">
    <gds-page-header title="Branches" subtitle="Branches, their scan rooms, and which branch each staff member works in" icon="mdi-source-branch"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Branches' }]">
      <template #primary>
        <v-btn color="primary" depressed @click="edit()"><v-icon left>mdi-plus</v-icon>New branch</v-btn>
      </template>
    </gds-page-header>

    <v-row>
      <v-col v-for="b in branches" :key="b.id" cols="12" md="4">
        <div class="gds-card pa-4 h-100">
          <div class="d-flex align-center">
            <div class="gds-h2 flex-grow-1">{{ b.name }} <span class="gds-caption">{{ b.name_ar }}</span></div>
            <v-chip v-if="b.is_main" x-small color="green darken-2" dark>Main</v-chip>
            <v-chip v-else-if="!b.active" x-small color="grey">Off</v-chip>
          </div>
          <div class="gds-caption mt-1">Code {{ b.code }}<template v-if="b.phone"> &middot; {{ b.phone }}</template></div>
          <div v-if="b.address" class="gds-caption">{{ b.address }}</div>
          <div class="mt-2">
            <v-chip v-for="r in roomsOf(b)" :key="r" x-small outlined class="mr-1 mb-1">{{ r }}</v-chip>
            <span v-if="!roomsOf(b).length" class="gds-caption">No rooms yet</span>
          </div>
          <div class="gds-caption mt-1">{{ staffCount(b.id) }} staff</div>
          <v-btn small outlined class="mt-3" @click="edit(b)"><v-icon left small>mdi-pencil-outline</v-icon>Edit</v-btn>
        </div>
      </v-col>
    </v-row>

    <div class="gds-card pa-4 mt-3">
      <div class="gds-h2 mb-2">Staff and their branch</div>
      <div class="gds-caption mb-3">Reception, cashiers and Radiologists only see their own branch. The main branch's admins and owners see every branch.</div>
      <v-simple-table dense>
        <thead><tr><th>Name</th><th>Role</th><th style="width: 220px">Branch</th></tr></thead>
        <tbody>
          <tr v-for="u in staff" :key="u.id">
            <td>{{ u.name }}<div class="gds-caption">{{ u.email }}</div></td>
            <td>{{ (u.roles_list || []).join(", ") }}</td>
            <td>
              <v-select :value="u.branch_id" :items="branchItems" item-text="name" item-value="id" dense outlined hide-details class="my-1" @change="setBranch(u, $event)"></v-select>
            </td>
          </tr>
          <tr v-if="!staff.length"><td colspan="3" class="text-center gds-caption py-4">No staff yet.</td></tr>
        </tbody>
      </v-simple-table>
    </div>

    <v-dialog v-model="dialog" max-width="480">
      <v-card>
        <v-card-title>{{ form.id ? "Edit branch" : "New branch" }}</v-card-title>
        <v-card-text>
          <v-text-field v-model="form.name" label="Name" outlined dense></v-text-field>
          <v-text-field v-model="form.name_ar" label="Name (Arabic)" outlined dense dir="rtl"></v-text-field>
          <v-text-field v-model="form.code" label="Short code (for example NSR)" outlined dense maxlength="12"></v-text-field>
          <v-text-field v-model="form.phone" label="Phone" outlined dense></v-text-field>
          <v-text-field v-model="form.address" label="Address" outlined dense></v-text-field>
          <v-combobox v-model="form.rooms" multiple chips deletable-chips outlined dense label="Scan rooms (type a name and press Enter)"></v-combobox>
          <v-switch v-if="!form.is_main" v-model="form.active" label="Open (turn off to hide it from new work)" dense hide-details></v-switch>
          <v-alert v-if="error" type="error" dense text class="mt-3 mb-0">{{ error }}</v-alert>
        </v-card-text>
        <v-card-actions>
          <v-spacer></v-spacer>
          <v-btn text @click="dialog = false">Cancel</v-btn>
          <v-btn color="primary" depressed :loading="busy" @click="save">Save</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-snackbar v-model="snack.open" :color="snack.error ? 'red darken-2' : 'green darken-2'" timeout="3500">{{ snack.text }}</v-snackbar>
  </div>
</template>

<script>
import api from "@/services/ServicesConst";
import { loadBranches } from "@/utils/branches";

export default {
  name: "AdminBranches",
  data: () => ({ branches: [], staff: [], dialog: false, form: {}, busy: false, error: "", snack: { open: false, text: "", error: false } }),
  computed: {
    branchItems() {
      return this.branches.filter((b) => b.active);
    },
  },
  created() {
    this.load();
  },
  methods: {
    say(text, error = false) { this.snack = { open: true, text, error }; },
    load() {
      api.myApiClient.get("branches").then((r) => { this.branches = r.data.branches; });
      api.myApiClient.get("branches/staff").then((r) => { this.staff = r.data.staff; });
    },
    roomsOf(b) {
      try { const l = JSON.parse(b.rooms || "[]"); return Array.isArray(l) ? l : []; } catch (e) { return []; }
    },
    staffCount(id) {
      return this.staff.filter((u) => Number(u.branch_id) === Number(id)).length;
    },
    edit(b) {
      this.error = "";
      this.form = b ? { ...b, rooms: this.roomsOf(b) } : { name: "", name_ar: "", code: "", phone: "", address: "", rooms: ["Room 1"], active: true };
      this.dialog = true;
    },
    save() {
      this.busy = true;
      this.error = "";
      const f = this.form;
      const body = { name: f.name, name_ar: f.name_ar || null, code: f.code, phone: f.phone || null, address: f.address || null, rooms: (f.rooms || []).map(String), active: !!f.active };
      (f.id ? api.myApiClient.put("branches/" + f.id, body) : api.myApiClient.post("branches", body))
        .then((r) => { this.dialog = false; this.say(r.data.message); this.load(); loadBranches(true); })
        .catch((e) => { const d = e.response && e.response.data; this.error = (d && (d.message || "")) || "Could not save."; })
        .then(() => { this.busy = false; });
    },
    setBranch(u, id) {
      api.myApiClient.put("branches/staff/" + u.id, { branch_id: id })
        .then((r) => { u.branch_id = id; this.say(r.data.message); })
        .catch(() => { this.say("Could not change the branch.", true); this.load(); });
    },
  },
};
</script>
