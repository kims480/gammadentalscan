<template>
  <auth-shell>
    <div class="gs-signin gs-reg">
      <!-- success -->
      <div v-if="done" class="gs-state" role="status">
        <span class="gs-state__icon"><v-icon size="40" color="#138012">mdi-check-circle-outline</v-icon></span>
        <h1 class="gs-signin__title">{{ $t("login.regDoneTitle") }}</h1>
        <p class="gs-signin__sub">{{ $t("login.regDoneText") }}</p>
        <v-btn block x-large color="#138012" dark depressed class="gs-signin__submit" to="/signin">
          {{ $t("login.regGoSignIn") }}
        </v-btn>
      </div>

      <template v-else>
        <h1 class="gs-signin__title">{{ $t("login.regTitle") }}</h1>
        <p class="gs-signin__sub">{{ $t("login.regSubtitle") }}</p>

        <div aria-live="assertive" role="alert">
          <v-alert v-if="errorMsg" type="error" dense text border="left" class="mb-4">{{ errorMsg }}</v-alert>
        </div>

        <form novalidate autocomplete="on" @submit.prevent="submit">
          <v-text-field
            ref="name"
            v-model.trim="form.name"
            :label="$t('login.regName')"
            name="name"
            outlined
            prepend-inner-icon="mdi-account-outline"
            autocomplete="name"
            :error-messages="err('name')"
            :disabled="loading"
            @blur="touched.name = true"
            @input="clearServer('name')"
          ></v-text-field>
          <v-text-field
            ref="email"
            v-model.trim="form.email"
            :label="$t('login.email')"
            type="email"
            name="email"
            outlined
            prepend-inner-icon="mdi-email-outline"
            autocomplete="email"
            inputmode="email"
            autocapitalize="none"
            spellcheck="false"
            :error-messages="err('email')"
            :disabled="loading"
            @blur="touched.email = true"
            @input="clearServer('email')"
          ></v-text-field>
          <v-text-field
            ref="phone"
            v-model.trim="form.phone"
            :label="$t('login.regPhone')"
            type="tel"
            name="phone"
            dir="ltr"
            outlined
            prepend-inner-icon="mdi-phone-outline"
            autocomplete="tel"
            inputmode="tel"
            :error-messages="err('phone')"
            :disabled="loading"
            @blur="touched.phone = true"
            @input="clearServer('phone')"
          ></v-text-field>
          <password-field
            ref="password"
            v-model="form.password"
            :label="$t('login.regPassword')"
            :error-messages="err('password')"
            :disabled="loading"
            @blur="touched.password = true"
          />
          <password-field
            ref="confirm"
            v-model="form.confirm_password"
            name="confirm_password"
            :label="$t('login.regConfirm')"
            :meter="false"
            :error-messages="err('confirm_password')"
            :disabled="loading"
            @blur="touched.confirm_password = true"
          />

          <p class="gs-reg__terms">{{ $t("login.regTerms") }}</p>

          <v-btn
            type="submit"
            block
            x-large
            color="#138012"
            dark
            depressed
            class="gs-signin__submit mt-4"
            :loading="loading"
            :disabled="loading"
          >
            {{ $t("login.regSubmit") }}
          </v-btn>
        </form>

        <p class="gs-signin__reg">
          {{ $t("login.regHaveAccount") }}
          <router-link to="/signin" class="gs-signin__link">{{ $t("login.regSignIn") }}</router-link>
        </p>
      </template>
    </div>
  </auth-shell>
</template>

<script>
import AuthShell from "@/components/auth/AuthShell.vue";
import PasswordField from "@/components/auth/PasswordField.vue";

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const ORDER = ["name", "email", "phone", "password", "confirm_password"];

export default {
  name: "Register",
  components: { AuthShell, PasswordField },
  layout: "auth",
  head() {
    return { title: "Register" };
  },
  data() {
    return {
      form: { name: "", email: "", phone: "", password: "", confirm_password: "" },
      touched: { name: false, email: false, phone: false, password: false, confirm_password: false },
      server: {},
      submitted: false,
      loading: false,
      done: false,
      errorMsg: "",
    };
  },
  computed: {
    local() {
      const f = this.form;
      const out = {};
      if (!f.name) out.name = this.$t("login.regNameReq");
      if (!f.email) out.email = this.$t("login.emailRequired");
      else if (!EMAIL_RE.test(f.email)) out.email = this.$t("login.emailInvalid");
      if (!f.phone) out.phone = this.$t("login.regPhoneReq");
      if (!f.password) out.password = this.$t("login.passwordNeeded");
      else if (f.password.length < 8) out.password = this.$t("login.regPasswordMin");
      if (!f.confirm_password) out.confirm_password = this.$t("login.regConfirmReq");
      else if (f.confirm_password !== f.password) out.confirm_password = this.$t("login.regConfirmMismatch");
      return out;
    },
  },
  methods: {
    err(field) {
      if (this.server[field]) return [this.server[field]];
      if (!(this.touched[field] || this.submitted)) return [];
      return this.local[field] ? [this.local[field]] : [];
    },
    clearServer(field) {
      if (this.server[field]) this.$set(this.server, field, null);
      this.errorMsg = "";
    },
    focusFirst(fields) {
      const first = ORDER.find((f) => fields.indexOf(f) !== -1);
      if (!first) return;
      const ref = first === "confirm_password" ? "confirm" : first;
      this.$nextTick(() => {
        const c = this.$refs[ref];
        const el = c && c.$el ? c.$el.querySelector("input") : null;
        if (el && el.focus) el.focus();
      });
    },
    mapError(err) {
      const res = err && err.response;
      if (!res) {
        return this.$t(err && err.code === "ECONNABORTED" ? "login.errTimeout" : "login.errNetwork");
      }
      if (res.status === 429) return this.$t("login.errTooMany");
      if (res.status >= 500) return this.$t("login.errServer");
      return this.$t("login.errUnknown");
    },
    async submit() {
      if (this.loading) return;
      this.submitted = true;
      this.errorMsg = "";
      this.server = {};
      const bad = Object.keys(this.local);
      if (bad.length) return this.focusFirst(bad);

      this.loading = true;
      try {
        await this.$store.dispatch("auth/register", {
          name: this.form.name,
          email: this.form.email,
          phone: this.form.phone,
          password: this.form.password,
          confirm_password: this.form.confirm_password,
        });
        this.done = true;
        this.$nextTick(() => window.scrollTo && window.scrollTo(0, 0));
      } catch (err) {
        const res = err && err.response;
        // the API answers 406 (or 422) with { error: { field: [msg] } }
        const fields = res && res.data && (res.data.error || res.data.errors);
        if ((res && (res.status === 406 || res.status === 422)) && fields && typeof fields === "object") {
          const keys = Object.keys(fields);
          keys.forEach((k) => {
            const m = Array.isArray(fields[k]) ? fields[k][0] : fields[k];
            if (k === "email" && /taken|already/i.test(String(m))) {
              this.$set(this.server, k, this.$t("login.regErrTaken"));
            } else {
              this.$set(this.server, k, this.local[k] || this.$t("login.regErrFix"));
            }
          });
          this.errorMsg = this.$t("login.regErrFix");
          this.focusFirst(keys);
        } else {
          this.errorMsg = this.mapError(err);
        }
      } finally {
        this.loading = false;
      }
    },
  },
};
</script>

<style lang="scss">
.gs-reg__terms {
  font-size: 0.8125rem;
  color: #4a5a4a;
  line-height: 1.5;
  margin: 4px 0 0;
}
.gs-state {
  text-align: center;
}
.gs-state__icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 72px;
  height: 72px;
  border-radius: 50%;
  background: #e8f5e9;
  margin-bottom: 16px;
}
.gs-state__icon--warn {
  background: #fff4e5;
}
.gs-state .gs-signin__sub {
  margin-bottom: 24px;
}
</style>
