<template>
  <auth-shell>
    <div class="gs-signin" :class="{ 'gs-shake': shake }">
      <h1 class="gs-signin__title">{{ $t("login.welcome") }}</h1>
      <p class="gs-signin__sub">{{ $t("login.subtitle") }}</p>

      <div aria-live="assertive" role="alert" class="gs-signin__alert">
        <v-alert
          v-if="errorMsg"
          type="error"
          dense
          text
          border="left"
          class="mb-4"
          >{{ errorMsg }}</v-alert
        >
      </div>

      <form novalidate @submit.prevent="login" autocomplete="on">
        <v-text-field
          ref="email"
          v-model.trim="email"
          :label="$t('login.email')"
          type="email"
          name="email"
          id="gs-email"
          outlined
          prepend-inner-icon="mdi-email-outline"
          autocomplete="username"
          inputmode="email"
          autocapitalize="none"
          autocorrect="off"
          spellcheck="false"
          :autofocus="isDesktop"
          :error-messages="emailErrors"
          :disabled="loading"
          @blur="touched.email = true"
          @input="errorMsg = ''"
        ></v-text-field>

        <v-text-field
          ref="password"
          v-model="password"
          :label="$t('login.password')"
          :type="showPassword ? 'text' : 'password'"
          name="password"
          id="gs-password"
          outlined
          prepend-inner-icon="mdi-lock-outline"
          autocomplete="current-password"
          :error-messages="passwordErrors"
          :disabled="loading"
          :hint="capsOn ? $t('login.capsLock') : ''"
          :persistent-hint="capsOn"
          @blur="touched.password = true; capsOn = false"
          @input="errorMsg = ''"
          @keydown="checkCaps"
          @keyup="checkCaps"
        >
          <template v-slot:append>
            <v-tooltip bottom>
              <template v-slot:activator="{ on, attrs }">
                <v-btn
                  icon
                  small
                  v-bind="attrs"
                  v-on="on"
                  :aria-label="
                    showPassword
                      ? $t('login.hidePassword')
                      : $t('login.showPassword')
                  "
                  :aria-pressed="showPassword ? 'true' : 'false'"
                  @click="showPassword = !showPassword"
                >
                  <v-icon>{{
                    showPassword ? "mdi-eye-off-outline" : "mdi-eye-outline"
                  }}</v-icon>
                </v-btn>
              </template>
              <span>{{
                showPassword
                  ? $t("login.hidePassword")
                  : $t("login.showPassword")
              }}</span>
            </v-tooltip>
          </template>
        </v-text-field>

        <div class="gs-signin__row">
          <v-checkbox
            v-model="remember"
            :label="$t('login.rememberMe')"
            color="success"
            hide-details
            class="mt-0 pt-0"
            :disabled="loading"
          ></v-checkbox>
          <a
            href="#"
            class="gs-signin__link"
            @click.prevent="showForgot = !showForgot"
            :aria-expanded="showForgot ? 'true' : 'false'"
            >{{ $t("login.forgot") }}</a
          >
        </div>

        <v-alert
          v-if="showForgot"
          type="info"
          dense
          text
          class="mt-3 mb-0"
          >{{ $t("login.forgotInfo") }}</v-alert
        >

        <v-btn
          type="submit"
          block
          x-large
          color="#138012"
          dark
          depressed
          class="gs-signin__submit mt-5"
          :loading="loading"
          :disabled="loading"
        >
          {{ $t("login.submit") }}
          <template v-slot:loader>
            <v-progress-circular
              indeterminate
              :size="22"
              :width="3"
            ></v-progress-circular>
          </template>
        </v-btn>
      </form>

      <p class="gs-signin__reg">
        {{ $t("login.downmessage") }}
        <router-link to="/register" class="gs-signin__link">{{
          $t("login.register")
        }}</router-link>
      </p>
    </div>
  </auth-shell>
</template>

<script>
import AuthShell from "@/components/auth/AuthShell.vue";

const REMEMBER_KEY = "gds_remember_email";
const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export default {
  name: "SignIn",
  components: { AuthShell },
  layout: "auth",
  head() {
    return { title: "Sign In" };
  },
  data() {
    return {
      email: "",
      password: "",
      remember: false,
      showPassword: false,
      showForgot: false,
      capsOn: false,
      loading: false,
      submitted: false,
      touched: { email: false, password: false },
      errorMsg: "",
      shake: false,
      isDesktop: false,
    };
  },
  computed: {
    emailErrors() {
      if (!(this.touched.email || this.submitted)) return [];
      if (!this.email) return [this.$t("login.emailRequired")];
      if (!EMAIL_RE.test(this.email)) return [this.$t("login.emailInvalid")];
      return [];
    },
    passwordErrors() {
      if (!(this.touched.password || this.submitted)) return [];
      return this.password ? [] : [this.$t("login.passwordNeeded")];
    },
  },
  created() {
    try {
      this.isDesktop =
        typeof window !== "undefined" &&
        window.matchMedia &&
        window.matchMedia("(min-width: 960px) and (hover: hover)").matches;
      const saved = localStorage.getItem(REMEMBER_KEY);
      if (saved) {
        this.email = saved;
        this.remember = true;
      }
    } catch (e) {
      /* storage unavailable */
    }
  },
  mounted() {
    if (this.email && this.isDesktop) this.focusField("password");
  },
  methods: {
    checkCaps(e) {
      try {
        this.capsOn = !!(
          e && e.getModifierState && e.getModifierState("CapsLock")
        );
      } catch (err) {
        this.capsOn = false;
      }
    },
    focusField(name) {
      this.$nextTick(() => {
        const c = this.$refs[name];
        if (c && c.focus) c.focus();
      });
    },
    // Map a failed request to a friendly message + the field to focus.
    mapError(err) {
      const res = err && err.response;
      if (!res) {
        const timeout = err && err.code === "ECONNABORTED";
        return {
          msg: this.$t(timeout ? "login.errTimeout" : "login.errNetwork"),
          field: null,
        };
      }
      const status = res.status;
      const text = String((res.data && res.data.message) || "").toLowerCase();
      if (status === 429) return { msg: this.$t("login.errTooMany"), field: null };
      if (status === 419) return { msg: this.$t("login.errSession"), field: null };
      if (status >= 500) return { msg: this.$t("login.errServer"), field: null };
      if (status === 401 || status === 403) {
        if (text.indexOf("contact") !== -1 || text.indexOf("inactive") !== -1) {
          return { msg: this.$t("login.errInactive"), field: "email" };
        }
        return { msg: this.$t("login.errBadCredentials"), field: "password" };
      }
      if (status === 422) {
        return { msg: this.$t("login.errBadCredentials"), field: "email" };
      }
      return { msg: this.$t("login.errUnknown"), field: null };
    },
    fail(err) {
      const { msg, field } = this.mapError(err);
      this.errorMsg = msg;
      this.password = "";
      this.touched.password = false;
      this.submitted = false;
      this.shake = false;
      this.$nextTick(() => {
        this.shake = true;
        setTimeout(() => (this.shake = false), 600);
      });
      this.focusField(field || "password");
    },
    redirectTarget() {
      const r = this.$route && this.$route.query && this.$route.query.redirect;
      if (typeof r === "string" && r.charAt(0) === "/" && r.charAt(1) !== "/") {
        return r;
      }
      return null;
    },
    rememberEmail() {
      try {
        if (this.remember) localStorage.setItem(REMEMBER_KEY, this.email);
        else localStorage.removeItem(REMEMBER_KEY);
      } catch (e) {
        /* ignore */
      }
    },
    async login() {
      if (this.loading) return;
      this.submitted = true;
      this.errorMsg = "";
      if (this.emailErrors.length) return this.focusField("email");
      if (this.passwordErrors.length) return this.focusField("password");

      this.loading = true;
      const data = { email: this.email, password: this.password };
      try {
        await this.$store.dispatch("auth/login", data);
        const res = await this.$store.dispatch("auth/user");
        this.rememberEmail();
        const target = this.redirectTarget();
        this.$router.push(target ? target : { name: "home" });
        this.$store.dispatch(
          "notifications/pushSuccessNotify",
          this.$t("login.welcomeBack") +
            (res && res.user && res.user.name ? " " + res.user.name : "")
        );
      } catch (err) {
        console.log(err);
        this.fail(err);
      } finally {
        this.loading = false;
      }
    },
  },
};
</script>

<style lang="scss">
.gs-signin {
  width: 100%;
}
.gs-signin__title {
  font-size: 1.6rem;
  font-weight: 700;
  line-height: 1.25;
  color: #0b3d0b;
  margin: 0 0 6px;
}
.gs-signin__sub {
  color: #4a5a4a;
  margin: 0 0 20px;
  font-size: 0.95rem;
}
.gs-signin__alert {
  min-height: 0;
}
.gs-signin .v-input input {
  font-size: 16px !important; /* prevents iOS zoom */
}
.gs-signin .v-text-field--outlined fieldset {
  border-radius: 10px;
}
.gs-signin .v-text-field--outlined .v-input__control,
.gs-signin .v-text-field--outlined .v-input__slot {
  min-height: 52px;
}
.gs-signin .v-text-field--outlined .v-input__append-inner .v-btn {
  min-width: 40px;
  min-height: 40px;
}
.gs-signin .v-messages__message {
  font-size: 0.8125rem;
}
.gs-signin .v-input--is-focused .v-input__prepend-inner .v-icon {
  color: #138012;
}
.gs-signin__row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px 16px;
  min-height: 48px;
}
.gs-signin__link {
  color: #0f5f10;
  font-weight: 600;
  text-decoration: none;
  padding: 12px 0;
  display: inline-block;
}
.gs-signin__link:hover {
  text-decoration: underline;
}
.gs-signin__link:focus-visible,
.gs-signin .v-btn:focus-visible {
  outline: 3px solid #4caf50;
  outline-offset: 2px;
  border-radius: 4px;
}
.gs-signin__submit {
  min-height: 52px !important;
  font-size: 1rem !important;
  font-weight: 700;
  letter-spacing: 0.04em;
  border-radius: 10px !important;
}
.gs-signin__reg {
  text-align: center;
  margin: 20px 0 0;
  color: #3b4a3b;
}
.gs-shake {
  animation: gs-shake 0.5s cubic-bezier(0.36, 0.07, 0.19, 0.97) both;
}
@keyframes gs-shake {
  10%, 90% { transform: translateX(-2px); }
  20%, 80% { transform: translateX(4px); }
  30%, 50%, 70% { transform: translateX(-8px); }
  40%, 60% { transform: translateX(8px); }
}
@media (prefers-reduced-motion: reduce) {
  .gs-shake { animation: none; }
}
@media (max-width: 359px) {
  .gs-signin__title { font-size: 1.35rem; }
}
</style>
