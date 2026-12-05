<template>
    <v-card class="dash-kpi rounded-lg" elevation="1" :to="to" :ripple="!!to" height="100%">
        <v-card-text class="d-flex align-center">
            <v-avatar size="46" :color="color" class="me-3 flex-shrink-0">
                <v-icon dark>{{ icon }}</v-icon>
            </v-avatar>
            <div class="min-w-0">
                <div class="caption grey--text text--darken-1 text-truncate">{{ label }}</div>
                <div class="text-h5 font-weight-bold">{{ display }}</div>
                <div v-if="changePct !== null && changePct !== undefined" class="caption" :class="changePct >= 0 ? 'green--text text--darken-2' : 'red--text'" :title="'Compared with the previous period'">
                    <v-icon x-small :color="changePct >= 0 ? 'green darken-2' : 'red'">{{ changePct >= 0 ? "mdi-arrow-up" : "mdi-arrow-down" }}</v-icon>
                    {{ Math.abs(changePct) }}%
                </div>
                <div v-else-if="hint" class="caption grey--text">{{ hint }}</div>
            </div>
        </v-card-text>
    </v-card>
</template>

<script>
export default {
    name: "DashKpiCard",
    props: {
        label: String,
        value: { type: [Number, String], default: 0 },
        icon: { type: String, default: "mdi-chart-box-outline" },
        color: { type: String, default: "green darken-2" },
        changePct: { type: Number, default: null },
        hint: { type: String, default: "" },
        to: { type: [String, Object], default: null }
    },
    computed: {
        display() {
            const n = Number(this.value);
            return isNaN(n) ? this.value : n.toLocaleString();
        }
    }
};
</script>

<style scoped>
.min-w-0 {
    min-width: 0;
}
</style>
