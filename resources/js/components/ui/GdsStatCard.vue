<template>
    <v-card class="gds-card gds-stat" elevation="0" :to="to" :ripple="!!to" height="100%">
        <div class="gds-stat__inner">
            <v-avatar size="46" :color="color" class="me-3 flex-shrink-0">
                <v-icon dark>{{ icon }}</v-icon>
            </v-avatar>
            <div class="gds-stat__text">
                <div class="gds-caption text-truncate">{{ label }}</div>
                <span v-if="loading" class="gds-skel gds-skel--line" style="width:60%" />
                <div v-else class="gds-stat__value">{{ display }}</div>
                <div v-if="trend !== null && trend !== undefined" class="gds-stat__trend" :class="trend >= 0 ? 'is-up' : 'is-down'">
                    <v-icon x-small :color="trend >= 0 ? 'green darken-2' : 'red'">{{ trend >= 0 ? "mdi-arrow-up" : "mdi-arrow-down" }}</v-icon>
                    {{ Math.abs(trend) }}%
                    <span v-if="trendLabel" class="gds-stat__hint">{{ trendLabel }}</span>
                </div>
                <div v-else-if="hint" class="gds-stat__hint">{{ hint }}</div>
            </div>
        </div>
    </v-card>
</template>

<script>
export default {
    name: "GdsStatCard",
    props: {
        label: { type: String, default: "" },
        value: { type: [Number, String], default: 0 },
        icon: { type: String, default: "mdi-chart-box-outline" },
        color: { type: String, default: "green darken-2" },
        trend: { type: Number, default: null }, // percent change, +/- (null hides)
        trendLabel: { type: String, default: "" },
        hint: { type: String, default: "" },
        to: { type: [String, Object], default: null },
        loading: Boolean
    },
    computed: {
        display() {
            const n = Number(this.value);
            return isNaN(n) || this.value === "" ? this.value : n.toLocaleString();
        }
    }
};
</script>
