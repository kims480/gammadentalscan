<template>
  <div class="gds-page">
    <gds-page-header title="Doctors" :subtitle="subtitle" icon="mdi-doctor">
      <template #primary>
        <add-doctor v-if="canManage" @created="load" />
      </template>
      <template #actions>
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
          search-placeholder="Search by name"
          :items-per-page="15"
          :item-class="rowClass"
          empty-title="No doctors yet"
          empty-icon="mdi-doctor"
          @retry="load"
          @row-click="pick"
        >
          <template #item.name="{ item }"><b>{{ item.name }}</b></template>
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
              <span class="d-inline-flex align-center"><edit-doctor :key="picked.id" :user="picked" @updated="load" /></span>
              <v-btn small text color="error" @click="remove(picked)">Delete</v-btn>
            </template>
          </template>
        </quick-profile>
      </template>
    </gds-split>
  </div>
</template>

<script>
import GdsSplit from "@/components/ui/GdsSplit.vue";
import QuickProfile from "@/components/people/QuickProfile.vue";
import DoctorServices from "@/services/DoctorServices";
import EditDoctor from "./edit";
import AddDoctor from "./add";

export default {
  name: "DoctorsList",
  components: { GdsSplit, QuickProfile, EditDoctor, AddDoctor },
  data: () => ({ doctors: [], loading: true, error: null, search: "", picked: null, version: 0 }),
  head() {
    return { title: "Doctors" };
  },
  computed: {
    canManage() {
      return this.$store.getters["checkPermission"](["SUPER_ADMIN", "DEVELOPER"]);
    },
    subtitle() {
      const active = this.doctors.filter((d) => d.active == 1).length;
      return this.loading ? "" : this.doctors.length + " doctors, " + active + " active";
    },
    headers() {
      return [
        { text: "Doctor", value: "name", mobile: "title" },
        { text: "Arabic name", value: "name_ar", mobile: "title" },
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
        .dispatch("doctor/getDoctors")
        .then((res) => {
          this.doctors = res.data.doctors || [];
          const same = this.picked && this.doctors.find((d) => d.id === this.picked.id);
          this.picked = same || (this.$vuetify.breakpoint.mdAndUp ? this.doctors[0] || null : null);
          this.version++;
        })
        .catch((e) => (this.error = e))
        .then(() => (this.loading = false));
    },
    rowClass(item) {
      return this.picked && item.id === this.picked.id ? "is-picked" : "";
    },
    // wide screens show the profile below; phones open the full page
    pick(item) {
      if (this.$vuetify.breakpoint.mdAndUp) {
        this.picked = item;
      } else {
        this.$router.push({ name: "admin-doctors-name", params: { id: item.id, name: item.name } });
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
