<template>
  <section
    :id="'gds-step-' + number"
    class="gds-step"
    :class="{ 'is-done': done, 'has-error': !!error }"
    :aria-labelledby="'gds-step-title-' + number"
  >
    <header class="gds-step__head">
      <span class="gds-step__badge" aria-hidden="true">
        <v-icon v-if="done" small color="white">mdi-check</v-icon>
        <template v-else>{{ number }}</template>
      </span>
      <div class="gds-step__titles">
        <h2 :id="'gds-step-title-' + number" class="gds-step__title">
          {{ title }}
          <v-chip
            v-if="optional"
            x-small
            label
            class="gds-step__opt"
            color="grey lighten-3"
            >Optional</v-chip
          >
        </h2>
        <p v-if="subtitle" class="gds-step__sub">{{ subtitle }}</p>
      </div>
      <div class="gds-step__actions">
        <v-chip v-if="count > 0" small color="green" dark class="gds-step__count">
          {{ count }} selected
        </v-chip>
        <v-btn
          v-if="count > 0 && clearable"
          text
          small
          color="grey darken-1"
          class="gds-step__clear"
          :aria-label="'Clear ' + title"
          @click="$emit('clear')"
        >
          Clear
        </v-btn>
      </div>
    </header>
    <div class="gds-step__body"><slot /></div>
    <transition name="gds-fade">
      <p v-if="error" class="gds-step__error" role="alert">
        <v-icon small color="error" class="mr-1">mdi-alert-circle-outline</v-icon>
        {{ error }}
      </p>
    </transition>
  </section>
</template>

<script>
export default {
  name: "StepCard",
  props: {
    number: { type: Number, required: true },
    title: { type: String, required: true },
    subtitle: { type: String, default: "" },
    done: { type: Boolean, default: false },
    count: { type: Number, default: 0 },
    error: { type: String, default: "" },
    optional: { type: Boolean, default: false },
    clearable: { type: Boolean, default: true },
  },
};
</script>
