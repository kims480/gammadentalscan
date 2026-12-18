<template>
  <v-dialog
    :value="value"
    @input="$emit('input', $event)"
    max-width="780px"
    persistent
    scrollable
  >
    <v-card>
      <v-card-title>
        <span class="headline">{{
          isEdit ? "Edit doctor" : "New doctor"
        }}</span>
      </v-card-title>

      <v-card-text>
        <v-alert v-if="duplicates.length" type="warning" text dense>
          <div class="mb-2">
            A doctor with the same phone, email or name already exists:
          </div>
          <div
            v-for="d in duplicates"
            :key="d.id"
            class="d-flex align-center mb-1"
          >
            <span class="flex-grow-1">
              <strong>{{ d.name }}</strong>
              <span v-if="d.phone"> · {{ d.phone }}</span>
              <v-chip x-small class="ml-2">same {{ d.reason }}</v-chip>
            </span>
            <v-btn small text color="primary" @click="useExisting(d)"
              >Use this doctor</v-btn
            >
          </div>
          <div class="mt-2">
            <v-btn small outlined color="warning" @click="save(true)"
              >Create a new doctor anyway</v-btn
            >
          </div>
        </v-alert>
        <v-alert v-if="error" type="error" text dense>{{ error }}</v-alert>

        <v-form ref="form" @submit.prevent="save(false)">
          <div class="section-title">Contact information</div>
          <v-row dense>
            <v-col cols="12" sm="6">
              <v-text-field
                v-model="form.name"
                label="Name *"
                :rules="[v => !!(v && v.trim()) || 'Name is required']"
                autofocus
              ></v-text-field>
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field
                v-model="form.name_ar"
                label="Arabic name"
                dir="rtl"
              ></v-text-field>
            </v-col>
            <v-col cols="12" sm="4">
              <v-text-field
                v-model="form.phone"
                label="Phone / Mobile"
                prepend-inner-icon="mdi-phone"
              ></v-text-field>
            </v-col>
            <v-col cols="12" sm="4">
              <v-text-field
                v-model="form.whatsapp"
                label="WhatsApp"
                prepend-inner-icon="mdi-whatsapp"
              ></v-text-field>
            </v-col>
            <v-col cols="12" sm="4">
              <v-text-field
                v-model="form.phone2"
                label="Second phone"
                prepend-inner-icon="mdi-phone-plus"
              ></v-text-field>
            </v-col>
            <v-col cols="12">
              <v-text-field
                v-model="form.email"
                label="Email (optional)"
                prepend-inner-icon="mdi-email"
                :disabled="emailLocked"
                :error-messages="fieldErrors.email"
                :hint="
                  emailLocked
                    ? 'This is the doctor\'s login email. Ask an administrator to change it.'
                    : 'Not needed. Doctors added here are records only and cannot sign in.'
                "
                persistent-hint
              ></v-text-field>
            </v-col>
          </v-row>

          <div class="section-title">Address</div>
          <v-textarea
            v-model="form.address"
            label="Address"
            rows="2"
            auto-grow
            prepend-inner-icon="mdi-map-marker"
          ></v-textarea>

          <div class="section-title d-flex align-center">
            Clinics address
            <v-spacer></v-spacer>
            <v-btn small text color="primary" @click="addClinic"
              ><v-icon left small>mdi-plus</v-icon>Add clinic</v-btn
            >
          </div>
          <div v-if="!form.clinics.length" class="grey--text text--darken-1 mb-2">
            No clinics added.
          </div>
          <v-card
            v-for="(c, i) in form.clinics"
            :key="c._key"
            outlined
            class="mb-2 pa-3"
          >
            <v-row dense>
              <v-col cols="12" sm="5">
                <v-text-field
                  v-model="c.name"
                  label="Clinic name"
                  hide-details
                  dense
                ></v-text-field>
              </v-col>
              <v-col cols="12" sm="5">
                <v-text-field
                  v-model="c.phone"
                  label="Clinic phone"
                  hide-details
                  dense
                ></v-text-field>
              </v-col>
              <v-col cols="12" sm="2" class="text-right">
                <v-btn
                  icon
                  small
                  :color="c.is_primary ? 'amber darken-2' : 'grey'"
                  title="Main clinic"
                  @click="setPrimary(i)"
                  ><v-icon>{{
                    c.is_primary ? "mdi-star" : "mdi-star-outline"
                  }}</v-icon></v-btn
                >
                <v-btn icon small color="error" title="Remove" @click="removeClinic(i)"
                  ><v-icon>mdi-delete</v-icon></v-btn
                >
              </v-col>
              <v-col cols="12">
                <v-text-field
                  v-model="c.address"
                  label="Clinic address"
                  hide-details
                  dense
                ></v-text-field>
              </v-col>
            </v-row>
          </v-card>

          <div class="section-title">Notes</div>
          <v-row dense>
            <v-col cols="12">
              <v-textarea
                v-model="form.notes"
                label="Notes"
                rows="2"
                auto-grow
                prepend-inner-icon="mdi-note-text"
              ></v-textarea>
            </v-col>
            <v-col cols="12">
              <v-text-field
                v-model="form.keywords"
                label="Keywords"
                hint="Words you can search by later, separated by commas. e.g. orthodontics, braces, Maadi"
                persistent-hint
                prepend-inner-icon="mdi-tag-multiple"
              ></v-text-field>
            </v-col>
          </v-row>
          <v-checkbox
            v-if="isEdit && canManage"
            v-model="form.active"
            label="Active"
            hide-details
            class="mt-2"
          ></v-checkbox>
        </v-form>
      </v-card-text>

      <v-card-actions>
        <v-spacer></v-spacer>
        <v-btn text :disabled="saving" @click="close">Cancel</v-btn>
        <v-btn color="success" :loading="saving" @click="save(false)">{{
          isEdit ? "Save" : "Create doctor"
        }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script>
import DoctorServices from "@/services/DoctorServices";

let clinicKey = 0;
const emptyClinic = (c = {}) => ({
  _key: ++clinicKey,
  id: c.id || null,
  name: c.name || "",
  address: c.address || "",
  phone: c.phone || "",
  is_primary: !!c.is_primary
});

export default {
  name: "DoctorForm",
  props: {
    value: { type: Boolean, default: false },
    // existing doctor (from the API) to edit; null = create
    doctor: { type: Object, default: null },
    // "manual" | "request" - where the doctor is being created from
    source: { type: String, default: "manual" },
    // administrators may (de)activate; a doctor editing their own profile may not
    canManage: { type: Boolean, default: true },
    // a doctor editing their own profile cannot change their login email
    selfEdit: { type: Boolean, default: false }
  },
  data: () => ({
    form: {},
    duplicates: [],
    error: "",
    fieldErrors: {},
    saving: false
  }),
  computed: {
    isEdit() {
      return !!(this.doctor && this.doctor.id);
    },
    emailLocked() {
      return this.isEdit && this.doctor.has_login && !this.canManage;
    }
  },
  watch: {
    value(open) {
      if (open) this.reset();
    }
  },
  created() {
    this.reset();
  },
  methods: {
    reset() {
      const d = this.doctor || {};
      this.form = {
        name: d.name || "",
        name_ar: d.name_ar || "",
        phone: d.phone || "",
        whatsapp: d.whatsapp || "",
        phone2: d.phone2 || "",
        email: d.email || "",
        address: d.address || "",
        notes: d.notes || "",
        keywords: d.keywords || "",
        active: d.id ? d.active !== false : true,
        clinics: (d.clinics || []).map(emptyClinic)
      };
      this.duplicates = [];
      this.error = "";
      this.fieldErrors = {};
      this.$nextTick(() => this.$refs.form && this.$refs.form.resetValidation());
    },
    addClinic() {
      const c = emptyClinic();
      c.is_primary = !this.form.clinics.length;
      this.form.clinics.push(c);
    },
    removeClinic(i) {
      const wasPrimary = this.form.clinics[i].is_primary;
      this.form.clinics.splice(i, 1);
      if (wasPrimary && this.form.clinics.length) this.form.clinics[0].is_primary = true;
    },
    setPrimary(i) {
      this.form.clinics.forEach((c, n) => (c.is_primary = n === i));
    },
    close() {
      this.$emit("input", false);
    },
    useExisting(d) {
      this.$emit("existing", d);
      this.close();
    },
    payload() {
      const f = this.form;
      const p = {
        name: f.name,
        name_ar: f.name_ar,
        phone: f.phone,
        whatsapp: f.whatsapp,
        phone2: f.phone2,
        address: f.address,
        notes: f.notes,
        keywords: f.keywords,
        clinics: f.clinics.map(c => ({
          id: c.id,
          name: c.name,
          address: c.address,
          phone: c.phone,
          is_primary: c.is_primary
        }))
      };
      if (!this.emailLocked) p.email = f.email;
      if (this.isEdit && this.canManage) p.active = f.active;
      return p;
    },
    async save(force) {
      if (!this.$refs.form.validate()) return;
      this.saving = true;
      this.error = "";
      this.fieldErrors = {};
      if (!force) this.duplicates = [];
      try {
        const data = this.payload();
        let res;
        if (this.isEdit) {
          res = await DoctorServices.updateDoctor(this.doctor.id, data);
        } else {
          data.source = this.source;
          if (force) data.force = true;
          res = await DoctorServices.createDoctor(data);
        }
        this.duplicates = [];
        this.$emit("saved", res.data.doctor);
        this.close();
      } catch (err) {
        const r = err.response;
        if (r && r.status === 409 && r.data.duplicates) {
          this.duplicates = r.data.duplicates;
        } else if (r && r.status === 422) {
          this.fieldErrors = r.data.errors || {};
          this.error = Object.values(this.fieldErrors)
            .map(m => m[0])
            .join(" ");
        } else if (r && r.status === 403) {
          this.error = "You are not allowed to do this.";
        } else {
          this.error = "Could not save the doctor. Please try again.";
        }
      } finally {
        this.saving = false;
      }
    }
  }
};
</script>

<style scoped>
.section-title {
  font-weight: 600;
  margin: 12px 0 4px;
  color: #2e7d32;
}
</style>
