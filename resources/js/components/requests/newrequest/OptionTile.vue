<template>
  <button
    type="button"
    class="gds-opt"
    :class="[
      'gds-opt--' + variant,
      { 'is-on': selected, 'is-disabled': disabled },
    ]"
    role="checkbox"
    :aria-checked="selected ? 'true' : 'false'"
    :disabled="disabled"
    @click="$emit('toggle')"
  >
    <span v-if="$slots.icon" class="gds-opt__icon gds-ico" aria-hidden="true">
      <slot name="icon" />
    </span>
    <span v-else-if="variant === 'chip'" class="gds-opt__check" aria-hidden="true">
      <v-icon v-if="selected" small color="white">mdi-check</v-icon>
    </span>
    <span class="gds-opt__label">{{ label }}</span>
    <span
      v-if="variant === 'tile'"
      class="gds-opt__badge"
      aria-hidden="true"
    >
      <v-icon v-if="selected" x-small color="white">mdi-check</v-icon>
    </span>
  </button>
</template>

<script>
export default {
  name: "OptionTile",
  props: {
    label: { type: String, required: true },
    selected: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    variant: { type: String, default: "chip" }, // chip | tile
  },
};
</script>
