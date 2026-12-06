<template>
  <div class="gs-pw">
    <v-text-field
      :value="value"
      :label="label"
      :type="show ? 'text' : 'password'"
      :name="name"
      outlined
      prepend-inner-icon="mdi-lock-outline"
      :autocomplete="autocomplete"
      :error-messages="errorMessages"
      :disabled="disabled"
      @input="$emit('input', $event)"
      @blur="$emit('blur')"
    >
      <template v-slot:append>
        <v-tooltip bottom>
          <template v-slot:activator="{ on, attrs }">
            <v-btn
              icon
              small
              v-bind="attrs"
              v-on="on"
              :aria-label="show ? $t('login.hidePassword') : $t('login.showPassword')"
              :aria-pressed="show ? 'true' : 'false'"
              @click="show = !show"
            >
              <v-icon>{{ show ? "mdi-eye-off-outline" : "mdi-eye-outline" }}</v-icon>
            </v-btn>
          </template>
          <span>{{ show ? $t("login.hidePassword") : $t("login.showPassword") }}</span>
        </v-tooltip>
      </template>
    </v-text-field>
    <div v-if="meter && value" class="gs-pw__meter" aria-live="polite">
      <div class="gs-pw__bars" aria-hidden="true">
        <span
          v-for="n in 4"
          :key="n"
          :class="n <= level ? 'gs-pw__bar--' + level : ''"
        ></span>
      </div>
      <span class="gs-pw__text">{{ $t("login.strLabel") }}: {{ levelText }}</span>
    </div>
  </div>
</template>

<script>
export default {
  name: "AuthPasswordField",
  props: {
    value: { type: String, default: "" },
    label: { type: String, default: "" },
    name: { type: String, default: "password" },
    autocomplete: { type: String, default: "new-password" },
    errorMessages: { type: [Array, String], default: () => [] },
    disabled: Boolean,
    meter: { type: Boolean, default: true },
  },
  data() {
    return { show: false };
  },
  computed: {
    level() {
      const v = this.value || "";
      if (!v) return 0;
      let s = 0;
      if (v.length >= 8) s++;
      if (v.length >= 12) s++;
      if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
      if (/\d/.test(v) && /[^A-Za-z0-9]/.test(v)) s++;
      else if (/\d/.test(v) || /[^A-Za-z0-9]/.test(v)) s += 0.5;
      return Math.max(1, Math.min(4, Math.floor(s)));
    },
    levelText() {
      return this.$t(
        "login." + ["", "strWeak", "strFair", "strGood", "strStrong"][this.level]
      );
    },
  },
};
</script>

<style lang="scss">
.gs-pw__meter {
  margin: -14px 0 18px;
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.gs-pw__bars {
  display: flex;
  gap: 4px;
}
.gs-pw__bars span {
  flex: 1;
  height: 5px;
  border-radius: 3px;
  background: #dfe7df;
  transition: background 0.2s;
}
.gs-pw__bars .gs-pw__bar--1 { background: #d32f2f; }
.gs-pw__bars .gs-pw__bar--2 { background: #f57c00; }
.gs-pw__bars .gs-pw__bar--3 { background: #7cb342; }
.gs-pw__bars .gs-pw__bar--4 { background: #138012; }
.gs-pw__text {
  font-size: 0.8125rem;
  color: #4a5a4a;
}
.gs-pw .v-input input {
  font-size: 16px !important;
}
</style>
