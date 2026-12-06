<template>
  <auth-shell>
    <div class="gs-signin">
      <div v-if="sent" class="gs-state" role="status">
        <span class="gs-state__icon"><v-icon size="40" color="#138012">mdi-email-check-outline</v-icon></span>
        <h1 class="gs-signin__title">{{ $t("login.fpSentTitle") }}</h1>
        <p class="gs-signin__sub">{{ $t("login.fpSentText") }}</p>
        <v-btn block x-large outlined color="#138012" class="gs-signin__submit mb-3" :disabled="cooldown > 0" @click="resend">
          {{ $t("login.fpResend") }}<span v-if="cooldown > 0">&nbsp;({{ cooldown }})</span>
        </v-btn>
        <router-link to="/signin" class="gs-signin__link">{{ $t("login.fpBack") }}</router-link>
      </div>

      <template v-else>
        <h1 class="gs-signin__title">{{ $t("login.fpTitle") }}</h1>
        <p class="gs-signin__sub">{{ $t("login.fpSubtitle") }}</p>

        <div aria-live="assertive" role="alert">
          <v-alert v-if="errorMsg" type="error" dense text border="left" class="mb-4">{{ errorMsg }}</v-alert>
        </div>

        <form novalidate @submit.prevent="submit">
          <v-text-field
            ref="email"
            v-model.trim="email"
            :label="$t('login.email')"
            type="email"
            name="email"
            outlined
            prepend-inner-icon="mdi-email-outline"
            autocomplete="username"
            inputmode="email"
            autocapitalize="none"
            spellcheck="false"
            :error-messages="emailErrors"
            :disabled="loading"
            @blur="touched = true"
            @input="errorMsg = ''"
          ></v-text-field>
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
            {{ $t("login.fpSubmit") }}
          </v-btn>
        </form>

        <p class="gs-signin__reg">
          <router-link to="/signin" class="gs-signin__link">
            <v-icon small color="#0f5f10">{{ $vuetify.rtl ? "mdi-arrow-right" : "mdi-arrow-left" }}</v-icon>
            {{ $t("login.fpBack") }}
          </router-link>
        </p>
      </template>
    </div>
  </auth-shell>
</template>

<script>
import AuthShell from "@/components/auth/AuthShell.vue";
import { myApiClient } from "@/services/ServicesConst";

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export default {
  name: "ForgotPassword",
  components: { AuthShell },
  layout: "auth",
  head() {
    return { title: "Forgot password" };
  },
  data() {
    return {
      email: "",
      touched: false,
      submitted: false,
      loading: false,
      sent: false,
      errorMsg: "",
      cooldown: 0,
      timer: null,
    };
  },
  computed: {
    emailErrors() {
      if (!(this.touched || this.submitted)) return [];
      if (!this.email) return [this.$t("login.emailRequired")];
      if (!EMAIL_RE.test(this.email)) return [this.$t("login.emailInvalid")];
      return [];
    },
  },
  created() {
    const q = this.$route && this.$route.query && this.$route.query.email;
    if (typeof q === "string") this.email = q;
  },
  beforeDestroy() {
    clearInterval(this.timer);
  },
  methods: {
    startCooldown() {
      this.cooldown = 30;
      clearInterval(this.timer);
      this.timer = setInterval(() => {
        this.cooldown--;
        if (this.cooldown <= 0) clearInterval(this.timer);
      }, 1000);
    },
    resend() {
      this.sent = false;
    },
    async submit() {
      if (this.loading) return;
      this.submitted = true;
      this.errorMsg = "";
      if (this.emailErrors.length) {
        const el = this.$refs.email && this.$refs.email.$el.querySelector("input");
        if (el) el.focus();
        return;
      }
      this.loading = true;
      try {
        await myApiClient.post("/forgot", { email: this.email }, { silent: true });
        this.sent = true;
        this.startCooldown();
      } catch (err) {
        const res = err && err.response;
        if (!res) {
          this.errorMsg = this.$t(err && err.code === "ECONNABORTED" ? "login.errTimeout" : "login.errNetwork");
        } else if (res.status === 404) {
          // do not reveal whether an address is registered
          this.sent = true;
          this.startCooldown();
        } else if (res.status === 429) {
          this.errorMsg = this.$t("login.errTooMany");
        } else if (res.status === 422) {
          this.errorMsg = this.$t("login.emailInvalid");
        } else {
          this.errorMsg = this.$t("login.fpErrMail");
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
