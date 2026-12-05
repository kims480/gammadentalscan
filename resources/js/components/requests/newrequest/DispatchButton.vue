<template>
  <div class="gds-dispatch">
    <v-tooltip top :disabled="canSubmit" max-width="300">
      <template v-slot:activator="{ on, attrs }">
        <div class="gds-dispatch__wrap" v-bind="attrs" v-on="on">
          <v-btn
            block
            large
            depressed
            color="green darken-2"
            dark
            class="gds-dispatch__btn"
            :class="{ 'gds-looks-disabled': !canSubmit }"
            :aria-disabled="canSubmit ? 'false' : 'true'"
            :loading="loading"
            @click="$emit('dispatch')"
          >
            <v-icon left>mdi-send</v-icon>
            {{ label }}
          </v-btn>
        </div>
      </template>
      <span>{{ missing }}</span>
    </v-tooltip>
    <p v-if="!canSubmit && missing" class="gds-dispatch__missing">
      <v-icon x-small color="grey darken-1" class="mr-1"
        >mdi-information-outline</v-icon
      >{{ missing }}
    </p>
  </div>
</template>

<script>
export default {
  name: "DispatchButton",
  props: {
    canSubmit: { type: Boolean, default: false },
    missing: { type: String, default: "" },
    loading: { type: Boolean, default: false },
    label: { type: String, default: "Dispatch request" },
  },
};
</script>
