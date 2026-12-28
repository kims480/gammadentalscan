<template>
  <div class="gds-page">
    <gds-page-header title="Doctors" :subtitle="subtitle" icon="mdi-doctor">
      <template #primary>
        <v-btn v-if="isManager" color="success" small class="mr-2" title="New doctor (no login needed)" @click="openForm(null)">
          <v-icon left small>mdi-account-plus</v-icon>New doctor
        </v-btn>
        <add-doctor v-if="canManage" @created="load" />
      </template>
      <template #actions>
        <v-btn v-if="isManager" outlined class="mr-2" @click="importOpen = true"><v-icon left>mdi-file-excel-outline</v-icon>Import</v-btn>
        <v-btn outlined class="mr-2" :disabled="!doctors.length" @click="exportList"><v-icon left>mdi-download</v-icon>Export</v-btn>
        <v-btn outlined :loading="loading" @click="load"><v-icon left>mdi-refresh</v-icon>Refresh</v-btn>
      </template>
    </gds-page-header>

    <gds-split>
      <template #list>
        <gds-data-list
          :headers="headers"
          :items="doctors"
          :loading="loading"
          :error="error"
          :search.sync="search"
          search-placeholder="Search ID, name, phone, email, address, notes, keywords, clinics"
          :custom-filter="() => true"
          :items-per-page="15"
          :item-class="rowClass"
          empty-title="No doctors yet"
          empty-icon="mdi-doctor"
          @retry="load"
          @row-click="pick"
        >
          <template #item.name="{ item }">
            <b>{{ item.name }}</b>
            <v-icon v-if="!item.has_login" x-small class="ml-1" title="Record only (no login)">mdi-account-off-outline</v-icon>
          </template>
          <template #item.code="{ item }"><span class="text-no-wrap" dir="ltr">{{ item.code }}</span></template>
          <template #item.phone="{ item }">{{ item.phone || "—" }}</template>
          <template #item.active="{ item }">
            <v-chip x-small label :color="item.active == 1 ? 'green lighten-4' : 'grey lighten-2'">{{ item.active == 1 ? "Active" : "Inactive" }}</v-chip>
          </template>
          <template #item.created_at="{ item }">{{ String(item.created_at || "").slice(0, 10) }}</template>
          <template #item.points="{ item }">{{ item.points || 0 }}</template>
        </gds-data-list>
      </template>
      <template #detail>
        <quick-profile :key="version" kind="doctor" :id="picked ? picked.id : null">
          <template #actions>
            <template v-if="canManage && picked">
              <v-btn small text color="primary" @click="openForm(picked)"><v-icon left small>mdi-pencil</v-icon>Edit</v-btn>
              <v-btn small text color="error" @click="remove(picked)">Delete</v-btn>
            </template>
          </template>
        </quick-profile>
      </template>
    </gds-split>

    <doctor-form v-model="formOpen" :doctor="formDoctor" :can-manage="canManage" @saved="load" />
    <doctors-import-dialog v-model="importOpen" @imported="load" />
  </div>
</template>

<script>
import GdsSplit from "@/components/ui/GdsSplit.vue";
import QuickProfile from "@/components/people/QuickProfile.vue";
import DoctorServices from "@/services/DoctorServices";
import AddDoctor from "./add";
import DoctorForm from "@/components/doctors/DoctorForm.vue";
import DoctorsImportDialog from "@/components/doctors/DoctorsImportDialog.vue";
import { exportDoctors } from "@/utils/doctorsExcel";

export default {
  name: "DoctorsList",
  components: { GdsSplit, QuickProfile, AddDoctor, DoctorForm, DoctorsImportDialog },
  data: () => ({
    doctors: [],
    loading: true,
    error: null,
    search: "",
    picked: null,
    version: 0,
    formOpen: false,
    formDoctor: null,
    importOpen: false,
  }),
  watch: {
    // the server does the searching (name, phone, keywords, clinics...), best match first
    search() {
      this.load();
    },
  },
  head() {
    return { title: "Doctors" };
  },
  computed: {
    canManage() {
      return this.$store.getters["checkPermission"](["SUPER_ADMIN", "DEVELOPER"]);
    },
    isManager() {
      return this.$store.getters["checkPermission"](["SUPER_ADMIN", "DEVELOPER", "ADMIN"]);
    },
    subtitle() {
      const active = this.doctors.filter((d) => d.active == 1).length;
      return this.loading ? "" : this.doctors.length + " doctors, " + active + " active";
    },
    headers() {
      return [
        { text: "ID", value: "code", mobile: "meta" },
        { text: "Doctor", value: "name", mobile: "title" },
        { text: "Arabic name", value: "name_ar", mobile: "title" },
        { text: "Phone", value: "phone", mobile: "meta" },
        { text: "Requests", value: "requests_count", mobile: "meta" },
        { text: "Status", value: "active", mobile: "chip" },
        { text: "Joined", value: "created_at", mobile: "meta" },
        { text: "Points", value: "points", mobile: "meta" },
      ];
    },
  },
  created() {
    this.load();
  },
  methods: {
    load() {
      this.loading = true;
      this.error = null;
      return this.$store
        .dispatch("doctor/getDoctors", { q: this.search || "" })
        .then((res) => {
          this.doctors = res.data.doctors || [];
          const same = this.picked && this.doctors.find((d) => d.id === this.picked.id);
          this.picked = same || (this.$vuetify.breakpoint.mdAndUp ? this.doctors[0] || null : null);
          this.version++;
        })
        .catch((e) => (this.error = e))
        .then(() => (this.loading = false));
    },
    openForm(doctor) {
      this.formDoctor = doctor;
      this.formOpen = true;
    },
    exportList() {
      exportDoctors(this.doctors, "doctors-" + new Date().toISOString().slice(0, 10) + ".xlsx");
    },
    rowClass(item) {
      return this.picked && item.id === this.picked.id ? "is-picked" : "";
    },
    // wide screens show the profile below; phones open the full page
    pick(item) {
      if (this.$vuetify.breakpoint.mdAndUp) {
        this.picked = item;
      } else {
        this.$router.push({ name: "admin-doctors-name", params: { id: item.code || item.id } });
      }
    },
    async remove(doctor) {
      const ok = await this.$gds.confirm({
        title: "Delete doctor?",
        text: doctor.name + " will be deactivated and removed from the list.",
        confirmText: "Delete",
        danger: true,
      });
      if (!ok) return;
      DoctorServices.deleteDoctor(doctor.id)
        .then(() => {
          this.$gds.toast("Doctor deleted", "success");
          this.picked = null;
          this.load();
        })
        .catch((e) => this.$gds.error(e));
    },
  },
};
</script>
