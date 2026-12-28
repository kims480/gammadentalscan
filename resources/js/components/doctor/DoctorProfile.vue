<template>
  <div class="doctor-profile">
    <v-alert v-if="error" type="error" outlined prominent border="left">
      <div class="d-flex align-center flex-wrap">
        <span class="mr-4">{{ error }}</span>
        <v-spacer></v-spacer>
        <v-btn small color="error" outlined @click="load">
          <v-icon left small>mdi-refresh</v-icon>Retry
        </v-btn>
      </div>
    </v-alert>

    <div v-if="loading && !profile">
      <v-skeleton-loader type="card, list-item-three-line"></v-skeleton-loader>
      <v-row class="mt-2">
        <v-col v-for="n in 5" :key="n" cols="6" sm="4" md>
          <v-skeleton-loader type="list-item-two-line"></v-skeleton-loader>
        </v-col>
      </v-row>
    </div>

    <template v-if="profile">
      <!-- Header -->
      <v-card class="mb-4 profile-header">
        <v-card-text>
          <v-row align="center">
            <v-col cols="12" sm="auto" class="text-center">
              <v-avatar size="120" color="green lighten-4">
                <img v-if="photoSrc" :src="photoSrc" alt="" @error="photoFailed = true" />
                <span v-else class="initials">{{ initials }}</span>
              </v-avatar>
            </v-col>
            <v-col cols="12" sm>
              <div class="d-flex align-center flex-wrap">
                <h2 class="profile-name mr-3">{{ doctor.name }}</h2>
                <v-chip
                  small
                  :color="isActive ? 'success' : 'grey'"
                  :text-color="'white'"
                >
                  {{ isActive ? "Active" : "Inactive" }}
                </v-chip>
              </div>
              <div v-if="doctor.code" class="body-2 font-weight-bold green--text text--darken-2" dir="ltr">{{ doctor.code }}</div>
              <div
                v-if="doctor.name_ar"
                class="subtitle-1 grey--text text--darken-1"
                dir="auto"
              >
                {{ doctor.name_ar }}
              </div>
              <div class="mt-2 chips">
                <v-chip
                  v-if="user.email"
                  small
                  outlined
                  class="ma-1"
                  :href="'mailto:' + user.email"
                >
                  <v-icon left small>mdi-email-outline</v-icon>{{ user.email }}
                </v-chip>
                <v-chip
                  v-if="user.phone"
                  small
                  outlined
                  class="ma-1"
                  :href="'tel:' + user.phone"
                >
                  <v-icon left small>mdi-phone</v-icon>{{ user.phone }}
                </v-chip>
                <v-chip
                  v-if="user.whatsapp"
                  small
                  outlined
                  class="ma-1"
                  :href="waLink"
                  target="_blank"
                  rel="noopener"
                >
                  <v-icon left small color="green">mdi-whatsapp</v-icon
                  >{{ user.whatsapp }}
                </v-chip>
                <v-chip v-if="doctor.created_at" small outlined class="ma-1">
                  <v-icon left small>mdi-calendar-check</v-icon>Doctor since
                  {{ fmtDate(doctor.created_at) }}
                </v-chip>
                <v-chip small outlined class="ma-1">
                  <v-icon left small color="amber darken-2">mdi-star</v-icon
                  >{{ doctor.points || 0 }} points
                </v-chip>
              </div>
            </v-col>
            <v-col cols="12" md="auto" class="actions">
              <v-tooltip bottom>
                <template v-slot:activator="{ on, attrs }">
                  <v-btn
                    icon
                    color="success"
                    v-bind="attrs"
                    v-on="on"
                    aria-label="Edit doctor"
                    @click="openEdit"
                  >
                    <v-icon>mdi-account-edit</v-icon>
                  </v-btn>
                </template>
                <span>Edit doctor</span>
              </v-tooltip>
              <v-tooltip bottom>
                <template v-slot:activator="{ on, attrs }">
                  <v-btn
                    icon
                    :color="isActive ? 'error' : 'success'"
                    :loading="toggling"
                    v-bind="attrs"
                    v-on="on"
                    :aria-label="isActive ? 'Deactivate' : 'Activate'"
                    @click="toggleActive"
                  >
                    <v-icon>{{
                      isActive ? "mdi-account-off" : "mdi-account-check"
                    }}</v-icon>
                  </v-btn>
                </template>
                <span>{{ isActive ? "Deactivate" : "Activate" }}</span>
              </v-tooltip>
              <v-tooltip bottom>
                <template v-slot:activator="{ on, attrs }">
                  <v-btn
                    icon
                    color="primary"
                    v-bind="attrs"
                    v-on="on"
                    aria-label="New request for this doctor"
                    @click="newRequest"
                  >
                    <v-icon>mdi-clipboard-plus-outline</v-icon>
                  </v-btn>
                </template>
                <span>New request for this doctor</span>
              </v-tooltip>
              <v-tooltip bottom>
                <template v-slot:activator="{ on, attrs }">
                  <v-btn
                    icon
                    v-bind="attrs"
                    v-on="on"
                    aria-label="Back to list"
                    @click="$router.push('/admin/doctors')"
                  >
                    <v-icon>mdi-arrow-left</v-icon>
                  </v-btn>
                </template>
                <span>Back to list</span>
              </v-tooltip>
              <!-- Existing edit dialog, opened programmatically -->
              <div class="d-none">
                <edit-dialog
                  ref="edit"
                  :user="editModel"
                  @updated="load"
                />
              </div>
            </v-col>
          </v-row>
        </v-card-text>
      </v-card>

      <!-- KPIs -->
      <v-row class="mb-2">
        <v-col v-for="k in kpis" :key="k.label" cols="6" sm="4" md>
          <v-card class="kpi-card" outlined>
            <v-card-text class="d-flex align-center">
              <v-avatar size="44" :color="k.bg" class="mr-3">
                <v-icon :color="k.color">{{ k.icon }}</v-icon>
              </v-avatar>
              <div>
                <div class="kpi-value">{{ k.value }}</div>
                <div class="caption grey--text">{{ k.label }}</div>
              </div>
            </v-card-text>
          </v-card>
        </v-col>
      </v-row>

      <!-- Tabs -->
      <v-card>
        <v-tabs v-model="tab" show-arrows grow>
          <v-tab><v-icon left>mdi-account-details</v-icon>Overview</v-tab>
          <v-tab
            ><v-icon left>mdi-account-multiple</v-icon>Patients ({{
              patients.length
            }})</v-tab
          >
          <v-tab
            ><v-icon left>mdi-clipboard-list</v-icon>Requests ({{
              requests.length
            }})</v-tab
          >
          <v-tab><v-icon left>mdi-card-account-phone</v-icon>Contact &amp; clinics</v-tab>
        </v-tabs>

        <v-tabs-items v-model="tab">
          <!-- Overview -->
          <v-tab-item>
            <v-card-text>
              <v-row>
                <v-col
                  v-for="f in overviewFields"
                  :key="f.label"
                  cols="12"
                  sm="6"
                  md="4"
                >
                  <div class="caption grey--text">{{ f.label }}</div>
                  <div class="body-1" dir="auto">{{ f.value || "-" }}</div>
                </v-col>
              </v-row>

              <div class="subtitle-2 mt-2 mb-1">Notification preferences</div>
              <v-chip
                small
                class="ma-1"
                :color="doctor.interstedToRecvMails == 1 ? 'success' : 'grey lighten-2'"
                :text-color="doctor.interstedToRecvMails == 1 ? 'white' : 'grey darken-2'"
              >
                <v-icon left small>mdi-email-newsletter</v-icon>
                Email notifications:
                {{ doctor.interstedToRecvMails == 1 ? "On" : "Off" }}
              </v-chip>
              <v-chip
                small
                class="ma-1"
                :color="doctor.interstedToRecvNot == 1 ? 'success' : 'grey lighten-2'"
                :text-color="doctor.interstedToRecvNot == 1 ? 'white' : 'grey darken-2'"
              >
                <v-icon left small>mdi-bell-outline</v-icon>
                In-app notifications:
                {{ doctor.interstedToRecvNot == 1 ? "On" : "Off" }}
              </v-chip>

              <v-row class="mt-4">
                <v-col cols="12" md="7">
                  <v-card outlined>
                    <v-card-title class="subtitle-1"
                      >Requests per month (last 12 months)</v-card-title
                    >
                    <v-card-text>
                      <apexchart
                        type="bar"
                        height="280"
                        :options="monthlyOptions"
                        :series="monthlySeries"
                      />
                    </v-card-text>
                  </v-card>
                </v-col>
                <v-col cols="12" md="5">
                  <v-card outlined>
                    <v-card-title class="subtitle-1"
                      >Requests by status</v-card-title
                    >
                    <v-card-text>
                      <div v-if="!stats.requests_total" class="empty-state">
                        <v-icon large color="grey lighten-1"
                          >mdi-chart-donut</v-icon
                        >
                        <div class="grey--text">No requests yet</div>
                      </div>
                      <apexchart
                        v-else
                        type="donut"
                        height="280"
                        :options="donutOptions"
                        :series="donutSeries"
                      />
                    </v-card-text>
                  </v-card>
                </v-col>
              </v-row>
            </v-card-text>
          </v-tab-item>

          <!-- Patients -->
          <v-tab-item>
            <v-card-text>
              <v-text-field
                v-model="patientSearch"
                prepend-inner-icon="mdi-magnify"
                label="Search patients"
                clearable
                dense
                outlined
                hide-details
                class="mb-3"
              ></v-text-field>
              <div class="table-scroll">
                <v-data-table
                  :headers="patientHeaders"
                  :items="patients"
                  :search="patientSearch"
                  :items-per-page="10"
                  class="elevation-0"
                >
                  <template v-slot:item.name_en="{ item }">
                    <router-link :to="patientLink(item)">
                      <span dir="auto">{{ patientName(item) }}</span>
                    </router-link>
                    <div class="caption grey--text">
                      <span dir="ltr">{{ item.code }}</span>
                      <span v-if="patientOtherName(item)"> &middot; {{ patientOtherName(item) }}</span>
                    </div>
                  </template>
                  <template v-slot:item.created_at="{ item }">
                    {{ fmtDate(item.created_at) }}
                  </template>
                  <template v-slot:no-data>
                    <div class="empty-state">
                      <v-icon large color="grey lighten-1"
                        >mdi-account-multiple-outline</v-icon
                      >
                      <div class="grey--text">No patients for this doctor</div>
                    </div>
                  </template>
                </v-data-table>
              </div>
              <div v-if="stats.patients_count > patients.length" class="caption grey--text mt-2">
                Showing the latest {{ patients.length }} of
                {{ stats.patients_count }} patients.
              </div>
            </v-card-text>
          </v-tab-item>

          <!-- Requests -->
          <v-tab-item>
            <v-card-text>
              <div class="table-scroll">
                <v-data-table
                  :headers="requestHeaders"
                  :items="requests"
                  :items-per-page="10"
                  class="elevation-0"
                >
                  <template v-slot:item.rq_num="{ item }">
                    <router-link :to="'/admin/request/' + item.id">
                      {{ item.rq_num || "#" + item.id }}
                    </router-link>
                  </template>
                  <template v-slot:item.patient_name="{ item }">
                    <router-link
                      v-if="item.patient_id"
                      :to="patientLink({ id: item.patient_id, code: item.patient_code })"
                    >
                      {{ item.patient_name || item.patient_code }}
                    </router-link>
                    <span v-else>-</span>
                  </template>
                  <template v-slot:item.status="{ item }">
                    <v-chip
                      small
                      dark
                      :color="statusColor(item.status)"
                      >{{ item.status || "-" }}</v-chip
                    >
                  </template>
                  <template v-slot:item.created_at="{ item }">
                    {{ fmtDate(item.created_at) }}
                  </template>
                  <template v-slot:no-data>
                    <div class="empty-state">
                      <v-icon large color="grey lighten-1"
                        >mdi-clipboard-text-outline</v-icon
                      >
                      <div class="grey--text">No requests for this doctor</div>
                    </div>
                  </template>
                </v-data-table>
              </div>
            </v-card-text>
          </v-tab-item>
          <!-- Contact, address, notes, clinics -->
          <v-tab-item>
            <v-card-text>
              <v-row>
                <v-col cols="12" md="6">
                  <v-list dense>
                    <v-list-item><v-list-item-content>
                      <v-list-item-subtitle>Phone</v-list-item-subtitle>
                      <v-list-item-title>{{ user.phone || "-" }}</v-list-item-title>
                    </v-list-item-content></v-list-item>
                    <v-list-item><v-list-item-content>
                      <v-list-item-subtitle>Second phone</v-list-item-subtitle>
                      <v-list-item-title>{{ details.phone2 || "-" }}</v-list-item-title>
                    </v-list-item-content></v-list-item>
                    <v-list-item><v-list-item-content>
                      <v-list-item-subtitle>WhatsApp</v-list-item-subtitle>
                      <v-list-item-title>{{ user.whatsapp || "-" }}</v-list-item-title>
                    </v-list-item-content></v-list-item>
                    <v-list-item><v-list-item-content>
                      <v-list-item-subtitle>Email</v-list-item-subtitle>
                      <v-list-item-title>{{ placeholderEmail ? "-" : user.email || "-" }}</v-list-item-title>
                    </v-list-item-content></v-list-item>
                    <v-list-item><v-list-item-content>
                      <v-list-item-subtitle>Address</v-list-item-subtitle>
                      <v-list-item-title class="text-wrap">{{ details.address || "-" }}</v-list-item-title>
                    </v-list-item-content></v-list-item>
                  </v-list>
                </v-col>
                <v-col cols="12" md="6">
                  <div class="subtitle-2 mb-1">Keywords</div>
                  <div class="mb-3">{{ details.keywords || "-" }}</div>
                  <div class="subtitle-2 mb-1">Notes</div>
                  <div class="mb-3" style="white-space: pre-wrap">{{ details.notes || "-" }}</div>
                  <v-chip small :color="details.has_login ? 'green lighten-4' : 'grey lighten-2'">{{ details.has_login ? "Has a login" : "Record only (no login)" }}</v-chip>
                </v-col>
              </v-row>
              <div class="subtitle-1 mt-3 mb-2"><v-icon left small>mdi-hospital-building</v-icon>Clinics</div>
              <div v-if="!(details.clinics || []).length" class="grey--text">No clinics added.</div>
              <v-card v-for="c in details.clinics" :key="c.id" outlined class="pa-3 mb-2">
                <strong>{{ c.name || "Clinic" }}</strong>
                <v-chip v-if="c.is_primary" x-small class="ml-2" color="green" dark>Main</v-chip>
                <div v-if="c.address">{{ c.address }}</div>
                <div v-if="c.phone"><v-icon x-small>mdi-phone</v-icon> {{ c.phone }}</div>
              </v-card>
            </v-card-text>
          </v-tab-item>
        </v-tabs-items>
      </v-card>
    </template>
  </div>
</template>

<script>
import DoctorServices from "@/services/DoctorServices";
import ServicesConst from "@/services/ServicesConst";
import { patientName, patientOtherName, personKey, settleProfileUrl } from "@/utils/people";
import Edit from "@/pages/admin/doctors/edit";

const STATUS_COLORS = {
  Dispatched: "#1e88e5",
  Accepted: "#00897b",
  "On-Process": "#fb8c00",
  Done: "#43a047",
  Delivered: "#1b5e20",
  Canceled: "#9e9e9e",
  Rejected: "#e53935"
};

export default {
  name: "DoctorProfile",
  components: { "edit-dialog": Edit },
  props: {
    id: { type: [Number, String], required: true }
  },
  data() {
    return {
      loading: false,
      error: null,
      profile: null,
      tab: 0,
      toggling: false,
      photoFailed: false,
      patientSearch: "",
      patientHeaders: [
        { text: "Patient", value: "name_en" },
        { text: "Phone", value: "telephone" },
        { text: "Email", value: "email" },
        { text: "Gender", value: "gender" },
        { text: "Requests", value: "requests_count", align: "end" },
        { text: "Added", value: "created_at" }
      ],
      requestHeaders: [
        { text: "Request #", value: "rq_num" },
        { text: "Patient", value: "patient_name" },
        { text: "Status", value: "status", sortable: false },
        { text: "Created", value: "created_at" }
      ]
    };
  },
  computed: {
    doctor() {
      return (this.profile && this.profile.doctor) || {};
    },
    user() {
      return (this.profile && this.profile.user) || {};
    },
    stats() {
      return (this.profile && this.profile.stats) || {};
    },
    details() {
      return (this.profile && this.profile.details) || {};
    },
    placeholderEmail() {
      return /@no-login\.invalid$/i.test(this.user.email || "");
    },
    patients() {
      return (this.profile && this.profile.patients) || [];
    },
    requests() {
      return (this.profile && this.profile.requests) || [];
    },
    isActive() {
      return this.doctor.active == 1;
    },
    editModel() {
      return {
        id: this.doctor.id,
        name: this.doctor.name,
        name_ar: this.doctor.name_ar,
        whatsapp: this.user.whatsapp,
        active: this.doctor.active
      };
    },
    initials() {
      const n = (this.doctor.name || "?").trim().split(/\s+/);
      return ((n[0] || "")[0] + (n.length > 1 ? n[n.length - 1][0] : ""))
        .toUpperCase();
    },
    photoSrc() {
      const p = this.doctor.photo;
      if (!p || this.photoFailed) return null;
      if (/^(https?:)?\/\//.test(p) || p.charAt(0) === "/") return p;
      return ServicesConst.myFullBaseURL + "storage/" + p;
    },
    waLink() {
      const digits = String(this.user.whatsapp || "").replace(/\D/g, "");
      return "https://wa.me/" + digits;
    },
    byStatus() {
      return this.stats.requests_by_status || {};
    },
    kpis() {
      const s = this.stats;
      const b = this.byStatus;
      return [
        { label: "Patients", value: s.patients_count || 0, icon: "mdi-account-multiple", color: "green darken-2", bg: "green lighten-5" },
        { label: "Requests", value: s.requests_total || 0, icon: "mdi-clipboard-list", color: "blue darken-1", bg: "blue lighten-5" },
        { label: "This month", value: s.requests_this_month || 0, icon: "mdi-calendar-month", color: "teal darken-1", bg: "teal lighten-5" },
        { label: "In progress", value: (b.Dispatched || 0) + (b.Accepted || 0) + (b["On-Process"] || 0), icon: "mdi-progress-clock", color: "orange darken-2", bg: "orange lighten-5" },
        { label: "Delivered", value: b.Delivered || 0, icon: "mdi-truck-check", color: "green darken-4", bg: "green lighten-5" }
      ];
    },
    overviewFields() {
      return [
        { label: "Doctor ID", value: this.doctor.code },
        { label: "Name (English)", value: this.doctor.name },
        { label: "Name (Arabic)", value: this.doctor.name_ar },
        { label: "Email", value: this.user.email },
        { label: "Phone", value: this.user.phone },
        { label: "WhatsApp", value: this.user.whatsapp },
        { label: "Points", value: String(this.doctor.points == null ? 0 : this.doctor.points) },
        { label: "Email verified", value: this.user.email_verified_at ? this.fmtDate(this.user.email_verified_at) : "Not verified" },
        { label: "Account created", value: this.fmtDate(this.user.created_at || this.doctor.created_at) },
        { label: "Last login", value: this.user.last_login_at ? this.fmtDateTime(this.user.last_login_at) : "" },
        { label: "First request", value: this.fmtDate(this.stats.first_request_at) },
        { label: "Last request", value: this.fmtDate(this.stats.last_request_at) }
      ];
    },
    monthly() {
      return (this.profile && this.profile.series && this.profile.series.monthly) || [];
    },
    monthlySeries() {
      return [{ name: "Requests", data: this.monthly.map(m => m.count) }];
    },
    monthlyOptions() {
      return {
        chart: { toolbar: { show: false }, fontFamily: "inherit" },
        colors: ["#138012"],
        plotOptions: { bar: { borderRadius: 3, columnWidth: "55%" } },
        dataLabels: { enabled: false },
        xaxis: { categories: this.monthly.map(m => m.label), labels: { rotate: -45 } },
        yaxis: { min: 0, forceNiceScale: true, labels: { formatter: v => Math.round(v) } },
        grid: { borderColor: "#e8f5e9" }
      };
    },
    statusNames() {
      return Object.keys(STATUS_COLORS).filter(n => (this.byStatus[n] || 0) > 0);
    },
    donutSeries() {
      return this.statusNames.map(n => this.byStatus[n]);
    },
    donutOptions() {
      return {
        chart: { fontFamily: "inherit" },
        labels: this.statusNames,
        colors: this.statusNames.map(n => STATUS_COLORS[n]),
        legend: { position: "bottom" },
        dataLabels: { enabled: true }
      };
    }
  },
  watch: {
    id() {
      this.profile = null;
      this.photoFailed = false;
      this.load();
    }
  },
  created() {
    this.load();
  },
  methods: {
    load() {
      this.loading = true;
      this.error = null;
      return DoctorServices.getDoctorProfile(this.id)
        .then(res => {
          this.profile = res.data;
          this.photoFailed = false;
          const doc = this.profile.doctor;
          settleProfileUrl(this, doc, doc.name);
        })
        .catch(err => {
          const r = err && err.response;
          if (r && r.status === 404) this.error = "Doctor not found.";
          else if (r && r.status === 403)
            this.error = "You are not authorized to view this doctor.";
          else this.error = "Could not load the doctor profile.";
        })
        .then(() => {
          this.loading = false;
        });
    },
    openEdit() {
      const e = this.$refs.edit;
      if (!e) return;
      e.reset();
      e.dialog = true;
    },
    toggleActive() {
      const activate = !this.isActive;
      this.$swal
        .fire({
          title: activate ? "Activate this doctor?" : "Deactivate this doctor?",
          text: activate
            ? "The doctor will be able to sign in again."
            : "The doctor will no longer be able to sign in. Existing data is kept.",
          icon: "warning",
          showCancelButton: true,
          confirmButtonText: activate ? "Activate" : "Deactivate",
          confirmButtonColor: activate ? "#138012" : "#d33"
        })
        .then(r => {
          if (!r.isConfirmed) return null;
          this.toggling = true;
          const req = activate
            ? DoctorServices.updateDoctor(this.doctor.id, { active: true })
            : DoctorServices.deleteDoctor(this.doctor.id);
          return req
            .then(() => {
              this.$toasted
                .success(activate ? "Doctor activated" : "Doctor deactivated", {
                  position: "top-center"
                })
                .goAway(3000);
              return this.load();
            })
            .catch(() => {
              this.$toasted
                .error("Could not update the doctor", { position: "top-center" })
                .goAway(3000);
            })
            .then(() => {
              this.toggling = false;
            });
        });
    },
    newRequest() {
      this.$router.push({
        path: "/admin/request/new",
        query: { doctor: this.doctor.code || this.doctor.user_id }
      });
    },
    patientName,
    patientOtherName,
    patientLink(p) {
      return { name: "admin-patients", params: { id: personKey(p) } };
    },
    statusColor(name) {
      return STATUS_COLORS[name] || "#9e9e9e";
    },
    fmtDate(v) {
      if (!v) return "";
      const d = new Date(String(v).replace(" ", "T"));
      return isNaN(d) ? String(v) : d.toLocaleDateString();
    },
    fmtDateTime(v) {
      if (!v) return "";
      const d = new Date(String(v).replace(" ", "T"));
      return isNaN(d) ? String(v) : d.toLocaleString();
    }
  }
};
</script>

<style lang="scss" scoped>
.profile-name {
  font-weight: 600;
}
.profile-header {
  border-top: 4px solid #138012;
  border-radius: 12px;
}
.initials {
  font-size: 40px;
  font-weight: 600;
  color: #138012;
}
.kpi-card {
  border-radius: 12px;
  background: var(--gds-surface);
}
.kpi-value {
  font-size: 22px;
  font-weight: 700;
  line-height: 1.1;
  color: #138012;
}
.actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
}
.table-scroll {
  overflow-x: auto;
  max-width: 100%;
}
.empty-state {
  text-align: center;
  padding: 24px 8px;
}
[dir="rtl"] .actions {
  justify-content: flex-start;
}
@media (max-width: 599px) {
  .actions {
    justify-content: center;
  }
}
</style>
