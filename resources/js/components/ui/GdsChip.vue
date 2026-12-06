<template>
    <v-chip
        :small="!large"
        :large="large"
        label
        :outlined="outlined"
        :color="c.color"
        :text-color="outlined ? c.color : c.text"
        class="gds-chip font-weight-medium"
        v-on="$listeners"
    >
        <v-icon v-if="icon" left x-small>{{ icon }}</v-icon>
        <slot>{{ label }}</slot>
    </v-chip>
</template>

<script>
const VARIANTS = {
    success: { color: "#43a047", text: "#fff" },
    warn: { color: "#fb8c00", text: "#fff" },
    danger: { color: "#e53935", text: "#fff" },
    info: { color: "#1e88e5", text: "#fff" },
    neutral: { color: "#9e9e9e", text: "#fff" }
};
export default {
    name: "GdsChip",
    props: {
        variant: { type: String, default: "neutral" }, // success | warn | danger | info | neutral
        label: { type: [String, Number], default: "" },
        icon: { type: String, default: "" },
        outlined: Boolean,
        large: Boolean
    },
    computed: {
        c() {
            return VARIANTS[this.variant] || VARIANTS.neutral;
        }
    }
};
</script>
