<template>
  <auth-shell>
    <div class="gs-signin">
      <!-- invalid / missing token -->
      <div v-if="!token || invalid" class="gs-state" role="alert">
        <span class="gs-state__icon gs-state__icon--warn"><v-icon size="40" color="#e65100">mdi-link-variant-off</v-icon></span>
        <h1 class="gs-signin__title">{{ $t("login.rpTitle") }}</h1>
        <p class="gs-signin__sub">{{ $t("login.rpInvalid") }}</p>
        <v-btn block x-large color="#138012" dark depressed class="gs-signin__submit" to="/forgot-password">
          {{ $t("login.rpRequestNew") }}
        </v-btn>
      </div>

      <div v-else-if="done" class="gs-state" role="status">
        <span class="gs-state__icon"><v-icon size="40" color="#138012">mdi-check-circle-outline</v-icon></span>
        <h1 class="gs-signin__title">{{ $t("login.rpDoneTitle") }}</h1>
        <p class="gs-signin__sub">{{ $t("login.rpDoneText") }}</p>
        <v-btn block x-large color="#138012" dark depressed class="gs-signin__submit" to="/signin">
          {{ $t("login.regGoSignIn") }}
        </v-btn>
      </div>

      <template v-else>
        <h1 class="gs-signin__title">{{ $t("login.rpTitle") }}</h1>
        <p class="gs-signin__sub">{{ $t("login.rpSubtitle") }}</p>

        <div aria-live="assertive" role="alert">
          <v-alert v-if="errorMsg" type="error" dense text border="left" class="mb-4">{{ errorMsg }}</v-alert>
        </div>

        <form novalidate @submit.prevent="submit">
          <password-field
            ref="password"
            v-model="password"
            :label="$t('login.rpNew')"
            :error-messages="passwordError"
            :disabled="loading"
            @blur="touched.password = true"
          />
          <password-field
            ref="confirm"
            v-model="confirm"
            name="password_confirmation"
            :label="$t('login.regConfirm')"
            :meter="false"
            :error-messages="confirmError"
            :disabled="loading"
            @blur="touched.confirm = true"
          />
          <v-btn
            type="submit"
            block
            x-large
            color="#138012"
            dark
            depressed
            class="gs-signin__submit mt-2"
            :loading="loading"
            :disabled="loading"
          >
            {{ $t("login.rpSubmit") }}
          </v-btn>
        </form>

        <p class="gs-signin__reg">
          <router-link to="/signin" class="gs-signin__link">{{ $t("login.fpBack") }}</router-link>
        </p>
      </template>
    </div>
  </auth-shell>
</template>

<script>
import AuthShell from "@/components/auth/AuthShell.vue";
import PasswordField from "@/components/auth/PasswordField.vue";
import { myApiClient } from "@/services/ServicesConst";

export default {
  name: "ResetPassword",
  components: { AuthShell, PasswordField },
  layout: "auth",
  head() {
    return { title: "Reset password" };
  },
  data() {
    return {
      password: "",
      confirm: "",
      touched: { password: false, confirm: false },
      submitted: false,
      loading: false,
      done: false,
      invalid: false,
      errorMsg: "",
    };
  },
  computed: {
    // supports /password/reset/:token (link in the e-mail) and ?token=...
    token() {
      const r = this.$route || {};
      const t = (r.params && r.params.token) || (r.query && r.query.token) || "";
      return typeof t === "string" ? t : "";
    },
    passwordError() {
      if (!(this.touched.password || this.submitted)) return [];
      if (!this.password) return [this.$t("login.passwordNeeded")];
      if (this.password.length < 8) return [this.$t("login.regPasswordMin")];
      return [];
    },
    confirmError() {
      if (!(this.touched.confirm || this.submitted)) return [];
      if (!this.confirm) return [this.$t("login.regConfirmReq")];
      if (this.confirm !== this.password) return [this.$t("login.regConfirmMismatch")];
      return [];
    },
  },
  methods: {
    async submit() {
      if (this.loading) return;
      this.submitted = true;
      this.errorMsg = "";
      if (this.passwordError.length || this.confirmError.length) return;
      this.loading = true;
      try {
        await myApiClient.post(
          "/reset",
          {
            token: this.token,
            password: this.password,
            password_confirmation: this.confirm,
          },
          { silent: true }
        );
        this.done = true;
      } catch (err) {
        const res = err && err.response;
        if (!res) {
          this.errorMsg = this.$t(err && err.code === "ECONNABORTED" ? "login.errTimeout" : "login.errNetwork");
        } else if (res.status === 429) {
          this.errorMsg = this.$t("login.errTooMany");
        } else if (res.status === 422) {
          this.errorMsg = this.$t("login.regErrFix");
        } else if (res.status === 404 || res.status === 500) {
          // unknown/used token: the API cannot find the reset record
          this.invalid = true;
        } else {
          this.errorMsg = this.$t("login.errUnknown");
        }
      } finally {
        this.loading = false;
      }
    },
  },
};
</script>

<style lang="scss">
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
