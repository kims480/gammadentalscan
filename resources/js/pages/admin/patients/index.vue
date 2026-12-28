<template>
  <div class="gds-page gds-patients">
    <gds-page-header
      title="Patients"
      :subtitle="subtitle"
      icon="mdi-account-multiple-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Patients' }]"
    >
      <template #primary>
        <v-btn color="primary" depressed class="gds-btn44" :to="{ name: addRoute }">
          <v-icon left>mdi-account-plus-outline</v-icon>Add patient
        </v-btn>
      </template>
      <template #actions>
        <v-btn outlined class="gds-btn44" :loading="loading" @click="load">
          <v-icon left>mdi-refresh</v-icon>Refresh
        </v-btn>
      </template>
    </gds-page-header>

    <gds-split>
      <template #list>
        <gds-data-list
          :headers="headers"
          :items="filtered"
          :loading="loading"
          :error="error"
          :search.sync="search"
          :custom-filter="matches"
          search-placeholder="Search by name, patient ID, phone or email"
          empty-title="No patients yet"
          empty-text="Patients you add will appear here."
          empty-icon="mdi-account-multiple-outline"
          :items-per-page="10"
          :options.sync="options"
          :item-class="rowClass"
          @retry="load"
          @row-click="pickRow"
        >
          <template #filters>
            <v-chip-group v-model="genderIdx" mandatory active-class="primary--text" aria-label="Filter by gender">
              <v-chip v-for="g in genderOptions" :key="g.label" filter outlined>{{ g.label }}</v-chip>
            </v-chip-group>
            <v-autocomplete
              v-if="isAdmin && doctors.length"
              v-model="doctorFilter"
              :items="doctors"
              item-text="name"
              item-value="id"
              label="Referring doctor"
              outlined
              dense
              clearable
              hide-details
              prepend-inner-icon="mdi-stethoscope"
              class="gds-pt-doctor"
            />
          </template>

          <template #item.name="{ item }">
            <div class="gds-pt-name">
              <v-avatar size="36" :color="item.color" class="gds-pt-avatar">
                <span class="white--text">{{ item.initials }}</span>
              </v-avatar>
              <div class="gds-pt-name__text">
                <div class="gds-pt-name__en"><bdi>{{ item.name || "-" }}</bdi></div>
                <div class="gds-pt-name__ar">
                  <span dir="ltr">{{ item.code }}</span><span v-if="item.other"> &middot; {{ item.other }}</span>
                </div>
                <v-chip v-if="item.noArabic" x-small label color="orange lighten-4">Arabic name missing</v-chip>
              </div>
            </div>
          </template>
          <template #item.phone="{ item }">
            <a v-if="item.phone" :href="'tel:' + item.phone" class="gds-pt-link" dir="ltr" @click.stop>
              {{ item.phone }}
            </a>
            <span v-else class="grey--text">-</span>
          </template>
          <template #item.email="{ item }">
            <a v-if="item.email" :href="'mailto:' + item.email" class="gds-pt-link" dir="ltr" @click.stop>
              {{ item.email }}
            </a>
            <span v-else class="grey--text">-</span>
          </template>
          <template #item.gender="{ item }">
            <v-chip v-if="item.gender" small dark class="gds-pt-gender" :color="item.gender === 'Male' ? '#1976d2' : '#e8710a'">
              {{ item.gender }}
            </v-chip>
            <span v-else class="grey--text">-</span>
          </template>

          <template #actions="{ item }">
            <gds-row-actions :item="item" :actions="rowActions" @action="onAction" />
          </template>
        </gds-data-list>
      </template>
      <template #detail>
        <quick-profile kind="patient" :id="pickedId" :portal="isAdmin ? 'admin' : 'doctor'" />
      </template>
    </gds-split>

    <!-- quick edit -->
    <v-dialog
      v-model="editOpen"
      max-width="720"
      scrollable
      :fullscreen="$vuetify.breakpoint.xsOnly"
    >
      <v-card v-if="editOpen && editItem" class="gds-pt-dialog">
        <v-toolbar flat dense class="gds-pt-dialog__bar">
          <v-toolbar-title class="gds-h2">Edit patient</v-toolbar-title>
          <v-spacer />
          <v-btn icon aria-label="Close" title="Close" @click="editOpen = false">
            <v-icon>mdi-close</v-icon>
          </v-btn>
        </v-toolbar>
        <v-card-text class="pa-3 pa-sm-4">
          <patient-form
            :id="editItem.id"
            :name="editItem.name"
            embedded
            @updated="onEdited"
            @cancel="editOpen = false"
          />
        </v-card-text>
      </v-card>
    </v-dialog>
  </div>
</template>

<script>
import { isArabic, nameInitials, patientName, patientOtherName } from "@/utils/people";
import GdsSplit from "@/components/ui/GdsSplit.vue";
import QuickProfile from "@/components/people/QuickProfile.vue";
import PatientForm from "./add.vue";

const ADMIN_ROLES = ["SUPER_ADMIN", "DEVELOPER", "ADMIN"];
const AVATAR = "#1b6e31";

export default {
  name: "PatientsList",
  components: { PatientForm, GdsSplit, QuickProfile },
  head() {
    return { title: "Patients" };
  },
  data() {
    return {
      pickedId: null,
      loading: true,
      error: null,
      items: [],
      doctors: [],
      search: "",
      options: { sortBy: ["name"], sortDesc: [false], page: 1, itemsPerPage: 10 },
      genderIdx: 0,
      genderOptions: [
        { label: "All", value: null },
        { label: "Male", value: "Male" },
        { label: "Female", value: "Female" },
      ],
      doctorFilter: null,
      editOpen: false,
      editItem: null,
    };
  },
  computed: {
    portal() {
      return this.$route.path.indexOf("/dentist") === 0 ? "doctor" : "admin";
    },
    addRoute() {
      return this.portal === "doctor" ? "doctor-add-patient" : "add-patient";
    },
    profileRoute() {
      return this.portal === "doctor" ? "doctor-edit-patient" : "admin-patients";
    },
    roles() {
      try {
        return this.$store.getters["userPermissions"] || [];
      } catch (e) {
        return [];
      }
    },
    isAdmin() {
      return this.roles.some((r) => ADMIN_ROLES.indexOf(r) > -1);
    },
    headers() {
      const h = [
        { text: "Patient", value: "name", mobile: "title" },
        { text: "Phone", value: "phone" },
        { text: "Email", value: "email" },
      ];
      if (this.isAdmin) h.push({ text: "Referring doctor", value: "doctor" });
      h.push({ text: "Gender", value: "gender", mobile: "chip" });
      return h;
    },
    rowActions() {
      return [
        { key: "view", icon: "mdi-account-multiple-outline", label: "Open profile", color: "#2e9e4a" },
        { key: "edit", icon: "mdi-pencil-outline", label: "Edit", color: "#2e9e4a" },
        {
          key: "delete",
          icon: "mdi-trash-can-outline",
          label: "Delete",
          divider: true,
          show: this.isAdmin,
          confirmTitle: "Delete patient?",
          confirmText: "The patient record will be removed. This cannot be undone.",
        },
      ];
    },
    filtered() {
      const g = this.genderOptions[this.genderIdx] ? this.genderOptions[this.genderIdx].value : null;
      return this.items.filter(
        (p) =>
          (!g || p.gender === g) &&
          (!this.doctorFilter || p.doctorId === this.doctorFilter)
      );
    },
    subtitle() {
      if (this.loading && !this.items.length) return "Loading patients...";
      const n = this.items.length;
      return n + (n === 1 ? " patient" : " patients");
    },
  },
  watch: {
    genderIdx() {
      this.resetPage();
    },
    doctorFilter() {
      this.resetPage();
    },
  },
  created() {
    this.load();
    if (this.isAdmin) this.loadDoctors();
  },
  methods: {
    matches(value, q, item) {
      const s = String(q || "").toLowerCase().trim();
      return [item.name, item.other, item.code, item.phone, item.email, item.doctor].some((v) => String(v || "").toLowerCase().indexOf(s) > -1);
    },
    resetPage() {
      this.options = Object.assign({}, this.options, { page: 1 });
    },
    load() {
      this.loading = true;
      this.error = null;
      return this.$store
        .dispatch("patient/getPatients")
        .then((res) => {
          const rows = (res && res.data) || [];
          this.items = rows.map((p) => ({
            id: p.id,
            code: p.code || "",
            name: patientName(p),
            other: patientOtherName(p),
            noArabic: !isArabic(p.name_ar),
            phone: p.telephone || "",
            whatsapp: p.whatsapp || "",
            email: p.email || "",
            gender: p.gender === "Male" || p.gender === "Female" ? p.gender : "",
            doctor: p.user ? p.user.name : "",
            doctorId: p.user ? p.user.id : null,
            initials: nameInitials(patientName(p)),
            color: AVATAR,
          }));
          if (!this.pickedId && this.$vuetify.breakpoint.mdAndUp && this.items.length) this.pickedId = this.items[0].id;
        })
        .catch((err) => {
          this.error = err;
        })
        .then(() => {
          this.loading = false;
        });
    },
    loadDoctors() {
      this.$store
        .dispatch("scanRequest/getPatientDoctorList", true)
        .then((res) => {
          this.doctors = (res && res.doctors) || [];
        })
        .catch(() => {
          this.doctors = [];
        });
    },
    rowClass(item) {
      return item.id === this.pickedId ? "is-picked" : "";
    },
    // wide screens show the profile below; phones (and the "view" action) open the full page
    pickRow(item) {
      if (this.$vuetify.breakpoint.mdAndUp) this.pickedId = item.id;
      else this.openProfile(item);
    },
    openProfile(item) {
      this.$router.push({
        name: this.profileRoute,
        params: { id: item.code || item.id },
      });
    },
    onAction(key, item) {
      if (key === "view") this.openProfile(item);
      else if (key === "edit") {
        this.editItem = item;
        this.editOpen = true;
      } else if (key === "delete") this.remove(item);
    },
    onEdited() {
      this.editOpen = false;
      this.load();
    },
    remove(item) {
      return this.$store
        .dispatch("patient/patientDelete", item.id)
        .then(() => {
          this.items = this.items.filter((p) => p.id !== item.id);
          if (this.pickedId === item.id) this.pickedId = null;
          this.$gds.toast("Patient deleted", "success");
        })
        .catch((err) => this.$gds.error(err));
    },
  },
};
</script>

<style lang="scss" scoped>
.gds-btn44 {
  min-height: 44px;
}
.gds-pt-name {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
  &__text {
    min-width: 0;
    line-height: 1.3;
  }
  &__en {
    font-weight: 600;
    overflow-wrap: anywhere;
  }
  &__ar {
    font-size: 0.8125rem;
    color: var(--gds-muted);
    overflow-wrap: anywhere;
  }
}
.gds-pt-gender {
  min-width: 70px;
  justify-content: center;
}
.gds-pt-avatar {
  flex: 0 0 auto;
  font-size: 0.8125rem;
  font-weight: 600;
}
.gds-pt-link {
  color: inherit;
  text-decoration: none;
  overflow-wrap: anywhere;
  &:hover {
    color: var(--gds-accent);
    text-decoration: underline;
  }
}
.gds-pt-doctor {
  max-width: 280px;
  min-width: 200px;
  flex: 1 1 200px;
}
.gds-pt-dialog__bar {
  border-bottom: 1px solid var(--gds-line);
}
</style>
