<template>
  <div :class="embedded ? 'gds-patient-form gds-patient-form--embedded' : 'gds-page gds-patient-form'">
    <gds-page-header
      v-if="!embedded"
      :title="isEdit ? 'Edit patient' : 'Add patient'"
      :subtitle="isEdit ? displayName : 'Register a new patient'"
      icon="mdi-account-plus-outline"
      :breadcrumbs="breadcrumbs"
      :back="listRoute"
    />

    <gds-error-state v-if="loadError" :error="loadError" @retry="loadPatient" />

    <div v-else-if="loadingPatient" class="gds-card pa-4">
      <gds-skeleton type="lines" :rows="6" />
    </div>

    <gds-form-card
      v-else
      ref="card"
      :loading="saving"
      :error="formError"
      :watch-dirty="form"
      :save-text="isEdit ? 'Save changes' : 'Add patient'"
      guard-leave
      @submit="submit"
      @cancel="goList"
      @dirty="(d) => (dirty = d)"
    >
      <gds-form-section title="Patient name" icon="mdi-account-outline">
        <v-col cols="12" sm="6">
          <v-text-field
            v-model="form.name_ar"
            label="Name (Arabic) *"
            placeholder="الاسم بالعربية"
            outlined
            dense
            dir="rtl"
            lang="ar"
            autocomplete="off"
            maxlength="255"
            :rules="rules.nameAr"
            :error-messages="serverErrors.name_ar"
            prepend-inner-icon="mdi-account-outline"
            @input="clearServer('name_ar')"
          />
        </v-col>
        <v-col cols="12" sm="6">
          <v-text-field
            v-model="form.name_en"
            label="Name (English, optional)"
            outlined
            dense
            autocomplete="off"
            maxlength="255"
            :rules="rules.nameEn"
            :error-messages="serverErrors.name_en"
            @input="clearServer('name_en')"
          />
        </v-col>
      </gds-form-section>

      <gds-form-section title="Contact" icon="mdi-phone-outline">
        <v-col cols="12" sm="6">
          <v-text-field
            v-model.trim="form.telephone"
            label="Phone *"
            outlined
            dense
            type="tel"
            inputmode="tel"
            dir="ltr"
            autocomplete="tel"
            maxlength="20"
            :rules="rules.phone"
            :loading="phoneCheck.checking"
            :error-messages="phoneMessages"
            :success-messages="phoneCheck.ok ? ['Phone number is available'] : []"
            prepend-inner-icon="mdi-phone-outline"
            @input="onPhoneInput"
            @blur="checkPhone()"
          />
        </v-col>
        <v-col cols="12" sm="6">
          <v-text-field
            v-model.trim="form.whatsapp"
            label="WhatsApp"
            outlined
            dense
            type="tel"
            inputmode="tel"
            dir="ltr"
            autocomplete="off"
            maxlength="20"
            :rules="rules.whatsapp"
            :error-messages="serverErrors.whatsapp"
            prepend-inner-icon="mdi-whatsapp"
            @input="clearServer('whatsapp')"
          />
        </v-col>
        <v-col cols="12">
          <v-text-field
            v-model.trim="form.email"
            label="Email"
            outlined
            dense
            type="email"
            inputmode="email"
            dir="ltr"
            autocomplete="off"
            maxlength="255"
            :rules="rules.email"
            :loading="emailCheck.checking"
            :error-messages="emailMessages"
            :success-messages="emailCheck.ok ? ['Email is available'] : []"
            prepend-inner-icon="mdi-email-outline"
            @input="onEmailInput"
            @blur="checkEmail()"
          />
        </v-col>
      </gds-form-section>

      <gds-form-section title="Details" icon="mdi-card-account-details-outline">
        <v-col cols="12" sm="6">
          <div id="gds-pf-gender" class="gds-pf-label">Gender</div>
          <v-btn-toggle
            v-model="form.gender"
            class="gds-pf-seg"
            color="primary"
            aria-labelledby="gds-pf-gender"
          >
            <v-btn value="Male" class="gds-pf-seg__btn">
              <v-icon left small>mdi-gender-male</v-icon>Male
            </v-btn>
            <v-btn value="Female" class="gds-pf-seg__btn">
              <v-icon left small>mdi-gender-female</v-icon>Female
            </v-btn>
          </v-btn-toggle>
        </v-col>
        <v-col cols="12" sm="6">
          <v-dialog v-model="dobOpen" width="330">
            <template v-slot:activator="{ on, attrs }">
              <v-text-field
                :value="form.dob"
                label="Date of birth"
                outlined
                dense
                readonly
                clearable
                :hint="ageText"
                :persistent-hint="!!ageText"
                :error-messages="serverErrors.dob"
                prepend-inner-icon="mdi-calendar-month-outline"
                v-bind="attrs"
                v-on="on"
                @click:clear="form.dob = null"
              />
            </template>
            <v-date-picker
              v-model="dobPicker"
              :max="today"
              min="1900-01-01"
              color="primary"
              full-width
              :active-picker.sync="activePicker"
              @change="setDob"
            />
          </v-dialog>
        </v-col>
        <v-col cols="12" sm="6">
          <v-text-field
            :value="form.dob ? ageYears : form.age"
            label="Age (years)"
            outlined
            dense
            type="number"
            min="0"
            max="120"
            :readonly="!!form.dob"
            :hint="form.dob ? 'Calculated from the date of birth' : 'Type the age if the date of birth is not known'"
            persistent-hint
            :error-messages="serverErrors.age"
            prepend-inner-icon="mdi-account-clock-outline"
            @input="setAge"
          />
        </v-col>
        <v-col v-if="isEdit && canPickDoctor" cols="12">
          <v-autocomplete
            v-model="form.refered_by"
            :items="doctors"
            item-text="name"
            item-value="id"
            label="Referring doctor"
            outlined
            dense
            clearable
            no-data-text="No doctors found"
            prepend-inner-icon="mdi-stethoscope"
          />
        </v-col>
      </gds-form-section>

      <template v-if="embedded" #actions>
        <gds-form-actions :loading="saving">
          <v-btn depressed color="primary" type="submit" :loading="saving">
            <v-icon left small>mdi-content-save-outline</v-icon
            >{{ isEdit ? "Save changes" : "Add patient" }}
          </v-btn>
        </gds-form-actions>
      </template>
    </gds-form-card>
  </div>
</template>

<script>
import { tabsState } from "@/layouts/nav/tabs";
import { isArabic, patientName } from "@/utils/people";
import { friendlyError } from "@/utils/friendlyError";

const ADMIN_ROLES = ["SUPER_ADMIN", "DEVELOPER", "ADMIN"];
const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
const PHONE_RE = /^[0-9+\-\s()]+$/;

const blank = () => ({
  name_en: "",
  name_ar: "",
  telephone: "",
  whatsapp: "",
  email: "",
  dob: null,
  age: null,
  gender: null,
  refered_by: null,
});

const idle = () => ({ checking: false, ok: false, message: "" });

export default {
  name: "PatientForm",
  props: {
    id: { type: [Number, String], default: null },
    name: { type: String, default: "" },
    // true when hosted inside another page/dialog (patient profile, new request):
    // no page header and success is reported through the `updated` event.
    embedded: { type: Boolean, default: false },
  },
  data() {
    return {
      form: blank(),
      original: { telephone: "", email: "" },
      loadingPatient: false,
      loadError: null,
      saving: false,
      formError: null,
      serverErrors: {},
      dirty: false,
      doctors: [],
      dobOpen: false,
      dobPicker: null,
      activePicker: "YEAR",
      phoneCheck: idle(),
      emailCheck: idle(),
      phoneTimer: null,
      emailTimer: null,
      today: new Date().toISOString().substr(0, 10),
      rules: {
        nameAr: [
          (v) => !!(v || "").trim() || "The Arabic name is required",
          (v) => isArabic(v) || "Write this name in Arabic letters",
          (v) => (v || "").trim().length >= 2 || "Name is too short",
        ],
        nameEn: [(v) => !v || v.length <= 255 || "Name is too long"],
        phone: [
          (v) => !!(v || "").trim() || "Phone is required",
          (v) => (v || "").length >= 3 || "Phone is too short",
          (v) => PHONE_RE.test(v || "") || "Use digits, +, - and spaces only",
        ],
        whatsapp: [
          (v) => !v || PHONE_RE.test(v) || "Use digits, +, - and spaces only",
        ],
        email: [(v) => !v || EMAIL_RE.test(v) || "Enter a valid email address"],
      },
    };
  },
  computed: {
    isEdit() {
      return !!this.id;
    },
    portal() {
      return this.$route && this.$route.path.indexOf("/dentist") === 0
        ? "doctor"
        : "admin";
    },
    listRoute() {
      return { name: this.portal === "doctor" ? "doctor-patients" : "patients" };
    },
    roles() {
      try {
        return this.$store.getters["userPermissions"] || [];
      } catch (e) {
        return [];
      }
    },
    canPickDoctor() {
      return this.roles.some((r) => ADMIN_ROLES.indexOf(r) > -1);
    },
    displayName() {
      return patientName(this.form) || this.name || "";
    },
    breadcrumbs() {
      return [
        { text: "Patients", to: this.listRoute },
        { text: this.isEdit ? "Edit" : "Add" },
      ];
    },
    // whole years from the date of birth (null without a valid date)
    ageYears() {
      if (!this.form.dob) return null;
      const d = new Date(this.form.dob);
      if (isNaN(d.getTime())) return null;
      const now = new Date();
      let age = now.getFullYear() - d.getFullYear();
      const m = now.getMonth() - d.getMonth();
      if (m < 0 || (m === 0 && now.getDate() < d.getDate())) age--;
      return age >= 0 ? age : null;
    },
    ageText() {
      if (!this.form.dob) return "";
      const d = new Date(this.form.dob);
      if (isNaN(d.getTime())) return "";
      const now = new Date();
      let age = now.getFullYear() - d.getFullYear();
      const m = now.getMonth() - d.getMonth();
      if (m < 0 || (m === 0 && now.getDate() < d.getDate())) age--;
      return age >= 0 ? age + " years old" : "";
    },
    phoneMessages() {
      const out = [].concat(this.serverErrors.telephone || []);
      if (this.phoneCheck.message) out.push(this.phoneCheck.message);
      return out;
    },
    emailMessages() {
      const out = [].concat(this.serverErrors.email || []);
      if (this.emailCheck.message) out.push(this.emailCheck.message);
      return out;
    },
  },
  watch: {
    dobOpen(v) {
      if (v) {
        this.dobPicker = this.form.dob;
        this.activePicker = this.form.dob ? "DATE" : "YEAR";
      }
    },
    id() {
      this.reload();
    },
  },
  created() {
    this.reload();
  },
  beforeDestroy() {
    clearTimeout(this.phoneTimer);
    clearTimeout(this.emailTimer);
  },
  beforeRouteLeave(to, from, next) {
    if (this.embedded || !this.dirty || this.saving || tabsState.enabled) return next(); // a tab keeps the form
    this.$gds
      .confirm({
        title: "Discard changes?",
        text: "You have unsaved changes that will be lost.",
        confirmText: "Discard",
        danger: true,
      })
      .then((ok) => next(ok));
  },
  methods: {
    reload() {
      this.form = blank();
      this.formError = null;
      this.serverErrors = {};
      this.loadError = null;
      if (this.isEdit) {
        this.loadPatient();
        if (this.canPickDoctor) this.loadDoctors();
      } else {
        this.$nextTick(() => this.$refs.card && this.$refs.card.reset());
      }
    },
    setAge(value) {
      const n = parseInt(value, 10);
      this.form.age = isNaN(n) ? null : n;
    },
    loadPatient() {
      this.loadingPatient = true;
      this.loadError = null;
      this.$store
        .dispatch("patient/getPatientById", this.id)
        .then((res) => {
          const p = (res && res.patient) || {};
          this.form = {
            name_en: p.name_en || "",
            name_ar: p.name_ar || "",
            telephone: p.telephone || "",
            whatsapp: p.whatsapp || "",
            email: p.email || "",
            dob: p.dob ? String(p.dob).substr(0, 10) : null,
            age: p.dob ? null : p.age === undefined || p.age === "" ? null : p.age,
            gender: p.gender === "Male" || p.gender === "Female" ? p.gender : null,
            refered_by: p.user ? p.user.id : null,
          };
          this.original = {
            telephone: this.form.telephone,
            email: this.form.email,
          };
          this.loadingPatient = false;
          this.$nextTick(() => this.$refs.card && this.$refs.card.reset());
        })
        .catch((err) => {
          this.loadingPatient = false;
          this.loadError = err;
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
    clearServer(field) {
      if (this.serverErrors[field]) this.$set(this.serverErrors, field, null);
    },
    setDob(date) {
      this.form.dob = date;
      this.dobOpen = false;
    },

    /* ---- live duplicate checks ---- */
    onPhoneInput() {
      this.clearServer("telephone");
      this.phoneCheck = idle();
      clearTimeout(this.phoneTimer);
      this.phoneTimer = setTimeout(() => this.checkPhone(), 600);
    },
    onEmailInput() {
      this.clearServer("email");
      this.emailCheck = idle();
      clearTimeout(this.emailTimer);
      this.emailTimer = setTimeout(() => this.checkEmail(), 600);
    },
    checkPhone() {
      clearTimeout(this.phoneTimer);
      const v = (this.form.telephone || "").trim();
      if (
        v.length < 3 ||
        !PHONE_RE.test(v) ||
        (this.isEdit && v === this.original.telephone)
      ) {
        this.phoneCheck = idle();
        return Promise.resolve(true);
      }
      this.phoneCheck = { checking: true, ok: false, message: "" };
      return this.$store
        .dispatch("patient/checkPatientPhone", encodeURIComponent(v))
        .then((res) => {
          if (v !== (this.form.telephone || "").trim()) return true; // stale
          const ok = !!(res && res.success);
          this.phoneCheck = {
            checking: false,
            ok,
            message: ok ? "" : "A patient with this phone number already exists",
          };
          return ok;
        })
        .catch(() => {
          this.phoneCheck = idle(); // a failed check must not block saving
          return true;
        });
    },
    checkEmail() {
      clearTimeout(this.emailTimer);
      const v = (this.form.email || "").trim();
      if (!v || !EMAIL_RE.test(v) || (this.isEdit && v === this.original.email)) {
        this.emailCheck = idle();
        return Promise.resolve(true);
      }
      this.emailCheck = { checking: true, ok: false, message: "" };
      return this.$store
        .dispatch("patient/checkPatientMail", encodeURIComponent(v))
        .then((res) => {
          if (v !== (this.form.email || "").trim()) return true; // stale
          const ok = !!(res && res.success);
          this.emailCheck = {
            checking: false,
            ok,
            message: ok ? "" : "A patient with this email already exists",
          };
          return ok;
        })
        .catch(() => {
          this.emailCheck = idle();
          return true;
        });
    },

    /* ---- save ---- */
    async submit() {
      if (this.saving) return;
      this.formError = null;
      this.saving = true;
      try {
        const [phoneOk, emailOk] = await Promise.all([
          this.checkPhone(),
          this.checkEmail(),
        ]);
        if (!phoneOk || !emailOk) {
          this.formError = "Please fix the highlighted fields.";
          return;
        }
        const res = this.isEdit ? await this.update() : await this.create();
        this.$refs.card && this.$refs.card.reset();
        this.dirty = false;
        this.done(res);
      } catch (err) {
        this.onSaveError(err);
      } finally {
        this.saving = false;
      }
    },
    create() {
      const f = this.form;
      const data = new FormData();
      const add = (k, v) => {
        if (v !== null && v !== undefined && String(v).trim() !== "")
          data.append(k, String(v).trim());
      };
      add("name_en", f.name_en);
      add("name_ar", f.name_ar);
      add("phone", f.telephone);
      add("whatsapp", f.whatsapp);
      add("email", f.email);
      add("dob", f.dob);
      if (!f.dob) add("age", f.age);
      add("gender", f.gender);
      return this.$store.dispatch("patient/addPatient", data);
    },
    update() {
      const f = this.form;
      const entries = [
        ["name_en", (f.name_en || "").trim()],
        ["name_ar", (f.name_ar || "").trim()],
        ["telephone", (f.telephone || "").trim()],
        ["whatsapp", f.whatsapp || ""],
        ["email", f.email || ""],
        ["dob", f.dob],
        // typed age only counts when there is no date of birth
        ["age", f.dob || f.age === null || f.age === undefined ? "" : f.age],
        ["gender", f.gender],
      ];
      if (this.canPickDoctor && f.refered_by)
        entries.push(["refered_by", f.refered_by]);
      return this.$store.dispatch("patient/patientUpdate", {
        id: this.id,
        formData: entries,
      });
    },
    done(res) {
      this.$gds.toast(this.isEdit ? "Patient updated" : "Patient added", "success");
      if (this.embedded) {
        // hosted in a dialog / the profile page: hand the patient back to the host
        this.$emit(
          "updated",
          (res && res.patient) || Object.assign({}, this.form)
        );
        if (!this.isEdit) {
          this.form = blank();
          this.$nextTick(() => this.$refs.card && this.$refs.card.reset());
        }
        return;
      }
      this.$router.push(this.listRoute);
    },
    onSaveError(err) {
      const data = err && err.response && err.response.data;
      const errs = data && (data.error || data.errors);
      if (errs && typeof errs === "object") {
        const map = { phone: "telephone" };
        const next = {};
        Object.keys(errs).forEach((k) => {
          next[map[k] || k] = [].concat(errs[k]);
        });
        this.serverErrors = next;
        this.formError = "Please fix the highlighted fields.";
        return;
      }
      this.formError = friendlyError(err);
    },
    goList() {
      if (this.embedded) {
        this.$emit("cancel");
        return;
      }
      this.$router.push(this.listRoute);
    },
  },
};
</script>

<style lang="scss" scoped>
.gds-pf-label {
  font-size: 0.8125rem;
  color: var(--gds-muted);
  margin-block-end: 6px;
}
.gds-pf-seg {
  width: 100%;
  display: flex;
  border-radius: 10px;
  overflow: hidden;
  border: 1px solid rgba(0, 0, 0, 0.38);
  .gds-pf-seg__btn {
    flex: 1 1 0;
    min-height: 44px;
    height: 44px !important;
    font-size: 16px;
    text-transform: none;
    letter-spacing: 0;
  }
}
.gds-patient-form--embedded {
  ::v-deep .gds-card {
    box-shadow: none;
  }
}
::v-deep .v-input input,
::v-deep .v-input textarea {
  font-size: 16px;
}
</style>
