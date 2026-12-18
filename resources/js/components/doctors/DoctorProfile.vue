<template>
  <div class="doctor-profile-page">
    <v-progress-linear v-if="loading" indeterminate color="green"></v-progress-linear>
    <v-alert v-if="error" type="error" text>{{ error }}</v-alert>

    <div v-if="doc" id="doctor-profile">
      <v-card class="mb-4">
        <v-card-text class="d-flex align-center flex-wrap">
          <v-avatar color="green" size="64" class="mr-4">
            <span class="white--text headline">{{ initials }}</span>
          </v-avatar>
          <div class="flex-grow-1">
            <div class="headline">{{ doc.name }}</div>
            <div v-if="doc.name_ar" class="subtitle-1 grey--text text--darken-1" dir="rtl">
              {{ doc.name_ar }}
            </div>
            <div class="mt-1">
              <v-chip x-small :color="doc.active ? 'green' : 'red'" dark>{{
                doc.active ? "Active" : "Inactive"
              }}</v-chip>
              <v-chip v-if="!doc.has_login" x-small class="ml-1" title="Record only: cannot sign in"
                >No login</v-chip
              >
            </div>
          </div>
          <div class="no-print">
            <v-btn outlined color="green" class="mr-2" @click="print">
              <v-icon left>mdi-printer</v-icon>Print
            </v-btn>
            <v-btn v-if="canEdit" color="success" @click="editing = true">
              <v-icon left>mdi-pencil</v-icon>Edit
            </v-btn>
          </div>
        </v-card-text>
      </v-card>

      <v-row>
        <v-col cols="12" md="6">
          <v-card height="100%">
            <v-card-title class="subtitle-1 green--text text--darken-2">
              <v-icon left color="green">mdi-card-account-phone</v-icon>Contact information
            </v-card-title>
            <v-list dense>
              <v-list-item v-for="row in contactRows" :key="row.label">
                <v-list-item-icon class="mr-3"
                  ><v-icon small>{{ row.icon }}</v-icon></v-list-item-icon
                >
                <v-list-item-content>
                  <v-list-item-subtitle>{{ row.label }}</v-list-item-subtitle>
                  <v-list-item-title>
                    <a v-if="row.href && row.value" :href="row.href" target="_blank" rel="noopener">{{
                      row.value
                    }}</a>
                    <span v-else-if="row.value">{{ row.value }}</span>
                    <span v-else class="grey--text">—</span>
                  </v-list-item-title>
                </v-list-item-content>
              </v-list-item>
            </v-list>
          </v-card>
        </v-col>

        <v-col cols="12" md="6">
          <v-card height="100%">
            <v-card-title class="subtitle-1 green--text text--darken-2">
              <v-icon left color="green">mdi-map-marker</v-icon>Address
            </v-card-title>
            <v-card-text class="pre-wrap">
              <span v-if="doc.address">{{ doc.address }}</span>
              <span v-else class="grey--text">No address recorded.</span>
            </v-card-text>
            <v-divider></v-divider>
            <v-card-text>
              <div class="d-flex flex-wrap stats">
                <div>
                  <div class="stat-value">{{ doc.requests_count }}</div>
                  <div class="stat-label">Requests</div>
                </div>
                <div>
                  <div class="stat-value">{{ lastRequest }}</div>
                  <div class="stat-label">Last request</div>
                </div>
                <div>
                  <div class="stat-value">{{ since }}</div>
                  <div class="stat-label">Registered</div>
                </div>
              </div>
            </v-card-text>
          </v-card>
        </v-col>

        <v-col cols="12">
          <v-card>
            <v-card-title class="subtitle-1 green--text text--darken-2">
              <v-icon left color="green">mdi-hospital-building</v-icon>Clinics address
            </v-card-title>
            <v-card-text v-if="!doc.clinics.length" class="grey--text">
              No clinics recorded.
            </v-card-text>
            <v-simple-table v-else dense>
              <thead>
                <tr>
                  <th>Clinic</th>
                  <th>Address</th>
                  <th>Phone</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="c in doc.clinics" :key="c.id">
                  <td>
                    {{ c.name || "—" }}
                    <v-icon v-if="c.is_primary" small color="amber darken-2" title="Main clinic"
                      >mdi-star</v-icon
                    >
                  </td>
                  <td>{{ c.address || "—" }}</td>
                  <td>
                    <a v-if="c.phone" :href="'tel:' + c.phone">{{ c.phone }}</a
                    ><span v-else>—</span>
                  </td>
                </tr>
              </tbody>
            </v-simple-table>
          </v-card>
        </v-col>

        <v-col cols="12">
          <v-card>
            <v-card-title class="subtitle-1 green--text text--darken-2">
              <v-icon left color="green">mdi-note-text</v-icon>Notes
            </v-card-title>
            <v-card-text class="pre-wrap">
              <span v-if="doc.notes">{{ doc.notes }}</span>
              <span v-else class="grey--text">No notes.</span>
              <div v-if="keywordList.length" class="mt-3">
                <v-chip v-for="k in keywordList" :key="k" small class="mr-1 mb-1" outlined>{{ k }}</v-chip>
              </div>
            </v-card-text>
          </v-card>
        </v-col>
      </v-row>

      <doctor-form
        v-if="canEdit"
        v-model="editing"
        :doctor="doc"
        :can-manage="isManager"
        :self-edit="isSelf"
        @saved="onSaved"
      ></doctor-form>
    </div>
  </div>
</template>

<script>
import DoctorServices from "@/services/DoctorServices";
import DoctorForm from "@/components/doctors/DoctorForm";

export default {
  name: "DoctorProfile",
  components: { DoctorForm },
  props: {
    // user id of the doctor; leave empty to show the signed-in doctor ("me")
    doctorId: { type: [Number, String], default: null }
  },
  data: () => ({ doc: null, loading: false, error: "", editing: false }),
  computed: {
    isManager() {
      return !!this.$store.getters.checkPermission(["SUPER_ADMIN", "DEVELOPER", "ADMIN"]);
    },
    // opened without an id = the signed-in doctor's own profile (GET /doctors/me)
    isSelf() {
      return !this.doctorId;
    },
    canEdit() {
      return this.isManager || this.isSelf;
    },
    initials() {
      const n = (this.doc && this.doc.name) || "";
      return (
        n
          .replace(/^(dr\.?|doctor|د\.?)\s*/i, "")
          .split(/\s+/)
          .filter(Boolean)
          .slice(0, 2)
          .map(w => w[0])
          .join("")
          .toUpperCase() || "?"
      );
    },
    contactRows() {
      const d = this.doc;
      return [
        { label: "Phone", icon: "mdi-phone", value: d.phone, href: d.phone && "tel:" + d.phone },
        { label: "WhatsApp", icon: "mdi-whatsapp", value: d.whatsapp, href: this.waLink(d.whatsapp) },
        { label: "Second phone", icon: "mdi-phone-plus", value: d.phone2, href: d.phone2 && "tel:" + d.phone2 },
        { label: "Email", icon: "mdi-email", value: d.email, href: d.email && "mailto:" + d.email }
      ];
    },
    keywordList() {
      return ((this.doc && this.doc.keywords) || "")
        .split(/[,،;]+/)
        .map(s => s.trim())
        .filter(Boolean);
    },
    lastRequest() {
      return this.doc.last_request_at ? this.fmt(this.doc.last_request_at) : "—";
    },
    since() {
      return this.doc.created_at ? this.fmt(this.doc.created_at) : "—";
    }
  },
  watch: {
    doctorId() {
      this.load();
    }
  },
  created() {
    this.load();
  },
  methods: {
    fmt(s) {
      const d = new Date(String(s).replace(" ", "T"));
      return isNaN(d) ? "—" : d.toLocaleDateString(undefined, { year: "numeric", month: "short", day: "numeric" });
    },
    // Egyptian mobile 01xxxxxxxxx -> 201xxxxxxxxx for wa.me; numbers already in international form are kept
    waLink(n) {
      if (!n) return null;
      let d = String(n).replace(/\D+/g, "");
      if (d.startsWith("00")) d = d.slice(2);
      else if (d.startsWith("0")) d = "20" + d.slice(1);
      return d ? "https://wa.me/" + d : null;
    },
    async load() {
      this.loading = true;
      this.error = "";
      try {
        const res = this.doctorId
          ? await DoctorServices.getDoctor(this.doctorId)
          : await DoctorServices.getMyProfile();
        this.doc = res.data.doctor;
      } catch (err) {
        const s = err.response && err.response.status;
        this.error =
          s === 404 ? "Doctor not found." : s === 403 ? "You are not allowed to view this profile." : "Could not load the profile.";
      } finally {
        this.loading = false;
      }
    },
    onSaved(doc) {
      this.doc = doc;
      this.$toasted && this.$toasted.success("Profile saved").goAway(2500);
    },
    print() {
      this.$htmlToPaper("doctor-profile");
    }
  }
};
</script>

<style scoped>
/* the theme paints table headers with a dark green gradient */
.doctor-profile-page th {
  color: #fff !important;
}
.pre-wrap {
  white-space: pre-wrap;
}
.stats > div {
  margin-right: 32px;
}
.stat-value {
  font-size: 1.15rem;
  font-weight: 600;
}
.stat-label {
  font-size: 0.8rem;
  color: #777;
}
@media print {
  .no-print {
    display: none !important;
  }
}
</style>
