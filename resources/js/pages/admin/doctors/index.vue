<template>
  <div class="main-content">
    <v-card>
      <v-card-title class="flex-wrap">
        Doctors
        <v-chip small class="ml-3">{{ total }}</v-chip>
        <v-spacer></v-spacer>
        <v-btn color="success" class="mr-2 mb-1" @click="createOpen = true">
          <v-icon left>mdi-account-plus</v-icon>New doctor
        </v-btn>
        <v-btn outlined color="green" class="mr-2 mb-1" @click="importOpen = true">
          <v-icon left>mdi-file-excel</v-icon>Import
        </v-btn>
        <v-btn outlined color="green" class="mb-1" :disabled="!doctors.length" @click="exportXlsx">
          <v-icon left>mdi-download</v-icon>Export
        </v-btn>
      </v-card-title>

      <v-card-text class="pb-0">
        <v-row dense>
          <v-col cols="12" md="8">
            <v-text-field
              v-model="q"
              append-icon="mdi-magnify"
              label="Search doctors"
              hint="Name, Arabic name, phone, email, address, notes, clinic or keywords. Use several words to narrow down, e.g.  ahmed maadi"
              persistent-hint
              clearable
              outlined
              dense
              @click:clear="q = ''"
            ></v-text-field>
          </v-col>
          <v-col cols="8" md="3">
            <v-select
              v-model="sortKey"
              :items="sortItems"
              label="Sort by"
              outlined
              dense
              hide-details
            ></v-select>
          </v-col>
          <v-col cols="4" md="1">
            <v-btn
              icon
              :title="sortDesc ? 'Descending' : 'Ascending'"
              @click="sortDesc = !sortDesc"
            >
              <v-icon>{{ sortDesc ? "mdi-sort-descending" : "mdi-sort-ascending" }}</v-icon>
            </v-btn>
          </v-col>
        </v-row>
      </v-card-text>

      <v-alert v-if="error" type="error" text class="mx-4">{{ error }}</v-alert>

      <v-data-table
        dense
        :headers="headers"
        :items="doctors"
        item-key="id"
        class="elevation-0"
        :loading="loading"
        loading-text="Loading doctors... Please wait"
        :custom-sort="keepServerOrder"
        :sort-by="tableSortBy"
        :sort-desc="[sortDesc]"
        must-sort
        :footer-props="{ 'items-per-page-options': [25, 50, 100, -1] }"
        :items-per-page="50"
        @update:sort-by="onTableSortBy"
        @update:sort-desc="onTableSortDesc"
      >
        <template v-slot:item.name="{ item }">
          <router-link
            :to="{ name: 'admin-doctors-name', params: { id: item.id, name: item.name } }"
            >{{ item.name }}</router-link
          >
        </template>
        <template v-slot:item.name_ar="{ item }">
          <span dir="rtl">{{ item.name_ar }}</span>
        </template>
        <template v-slot:item.phone="{ item }">
          <div>{{ item.phone }}</div>
          <div v-if="item.whatsapp && item.whatsapp !== item.phone" class="caption grey--text text--darken-1">
            <v-icon x-small>mdi-whatsapp</v-icon> {{ item.whatsapp }}
          </div>
        </template>
        <template v-slot:item.clinics="{ item }">
          <span v-if="item.clinics.length">
            {{ item.clinics[0].name || item.clinics[0].address }}
            <v-chip v-if="item.clinics.length > 1" x-small class="ml-1">+{{ item.clinics.length - 1 }}</v-chip>
          </span>
        </template>
        <template v-slot:item.last_request_at="{ item }">
          {{ item.last_request_at ? shortDate(item.last_request_at) : "" }}
        </template>
        <template v-slot:item.active="{ item }">
          <v-chip small :color="item.active ? 'green' : 'red'" dark>{{
            item.active ? "Active" : "Inactive"
          }}</v-chip>
          <v-chip v-if="!item.has_login" x-small class="ml-1" title="Record only: cannot sign in"
            >no login</v-chip
          >
        </template>
        <template v-slot:item.action="{ item }">
          <v-btn icon small color="success" title="Edit" @click="edit(item)"
            ><v-icon small>mdi-pencil</v-icon></v-btn
          >
          <v-btn
            v-if="item.active"
            icon
            small
            color="error"
            title="Deactivate"
            @click="deactivate(item)"
            ><v-icon small>mdi-account-off</v-icon></v-btn
          >
        </template>
        <template v-slot:no-data>
          {{ q ? "No doctor matches your search." : "No doctors yet." }}
        </template>
      </v-data-table>
    </v-card>

    <doctor-form v-model="createOpen" source="manual" @saved="load" @existing="showExisting"></doctor-form>
    <doctor-form v-model="editOpen" :doctor="editing" @saved="load"></doctor-form>
    <doctors-import-dialog v-model="importOpen" @imported="load"></doctors-import-dialog>
  </div>
</template>

<script>
import DoctorServices from "@/services/DoctorServices";
import DoctorForm from "@/components/doctors/DoctorForm";
import DoctorsImportDialog from "@/components/doctors/DoctorsImportDialog";
import { exportDoctors } from "@/utils/doctorsExcel";

export default {
  components: { DoctorForm, DoctorsImportDialog },
  data: () => ({
    q: "",
    // "relevance" = best match first (only meaningful while searching)
    sortKey: "name",
    sortDesc: false,
    doctors: [],
    total: 0,
    loading: true,
    error: "",
    createOpen: false,
    editOpen: false,
    editing: null,
    importOpen: false,
    timer: null,
    seq: 0,
    sortItems: [
      { text: "Best match", value: "relevance" },
      { text: "Name", value: "name" },
      { text: "Arabic name", value: "name_ar" },
      { text: "Number of requests", value: "requests_count" },
      { text: "Last request", value: "last_request_at" },
      { text: "Date added", value: "created_at" },
      { text: "Status", value: "active" }
    ],
    headers: [
      { text: "Name", value: "name", align: "start" },
      { text: "Arabic name", value: "name_ar" },
      { text: "Phone", value: "phone", sortable: false },
      { text: "Clinic", value: "clinics", sortable: false },
      { text: "Requests", value: "requests_count", align: "end" },
      { text: "Last request", value: "last_request_at" },
      { text: "Status", value: "active" },
      { text: "", value: "action", sortable: false, align: "end" }
    ]
  }),
  head() {
    return { title: "Doctors" };
  },
  computed: {
    // header highlight follows the server sort; "relevance" has no column
    tableSortBy() {
      return this.sortKey === "relevance" ? [] : [this.sortKey];
    }
  },
  watch: {
    // typing: wait for a pause, then ask the server. Searching switches to best-match ordering.
    q(val, old) {
      if (val && !old && this.sortKey === "name") {
        this.sortKey = "relevance";
        this.sortDesc = false;
        return; // sortKey watcher reloads
      }
      if (!val && this.sortKey === "relevance") {
        this.sortKey = "name";
        return;
      }
      clearTimeout(this.timer);
      this.timer = setTimeout(this.load, 300);
    },
    sortKey() {
      this.load();
    },
    sortDesc() {
      this.load();
    }
  },
  created() {
    this.load();
  },
  beforeDestroy() {
    clearTimeout(this.timer);
  },
  methods: {
    // the server already ordered the rows; stop the table re-sorting them
    keepServerOrder(items) {
      return items;
    },
    onTableSortBy(v) {
      const k = Array.isArray(v) ? v[0] : v;
      if (k && k !== this.sortKey) this.sortKey = k;
    },
    onTableSortDesc(v) {
      const d = Array.isArray(v) ? !!v[0] : !!v;
      if (d !== this.sortDesc) this.sortDesc = d;
    },
    shortDate(s) {
      const d = new Date(String(s).replace(" ", "T"));
      return isNaN(d) ? "" : d.toLocaleDateString(undefined, { year: "numeric", month: "short", day: "numeric" });
    },
    async load() {
      const seq = ++this.seq; // ignore answers that arrive after a newer search
      this.loading = true;
      this.error = "";
      try {
        const res = await DoctorServices.getDoctors({
          q: this.q || "",
          sort: this.sortKey,
          dir: this.sortDesc ? "desc" : "asc"
        });
        if (seq !== this.seq) return;
        this.doctors = res.data.doctors;
        this.total = res.data.total;
      } catch (err) {
        if (seq !== this.seq) return;
        this.error =
          err.response && err.response.status === 403
            ? "You are not allowed to view the doctors list."
            : "Could not load doctors.";
      } finally {
        if (seq === this.seq) this.loading = false;
      }
    },
    edit(item) {
      this.editing = item;
      this.editOpen = true;
    },
    // the "same doctor" shortcut in the New doctor dialog: show that doctor in the list
    showExisting(d) {
      this.q = d.name;
    },
    async deactivate(item) {
      const ok = await this.$swal({
        title: "Deactivate " + item.name + "?",
        text: "Their requests and history stay. You can activate them again from Edit.",
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: "Deactivate"
      });
      if (!ok || !(ok.value || ok.isConfirmed)) return;
      try {
        await DoctorServices.deactivateDoctor(item.id);
        this.load();
      } catch (e) {
        this.error = "Could not deactivate the doctor.";
      }
    },
    exportXlsx() {
      exportDoctors(this.doctors, "doctors-" + new Date().toISOString().slice(0, 10) + ".xlsx");
    }
  }
};
</script>
