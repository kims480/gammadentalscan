<template>
    <component :is="to ? 'router-link' : 'div'" :to="to" class="kpi3d">
        <span class="kpi3d__icon" :class="color">
            <v-icon small dark>{{ icon }}</v-icon>
        </span>
        <span class="kpi3d__text">
            <span class="kpi3d__label">{{ label }}</span>
            <span class="kpi3d__line">
                <b>{{ display }}</b>
                <small v-if="changePct !== null && changePct !== undefined" :class="changePct >= 0 ? 'is-up' : 'is-down'" title="Compared with the previous period">
                    {{ changePct >= 0 ? "▲" : "▼" }} {{ Math.abs(changePct) }}%
                </small>
                <small v-else-if="hint">{{ hint }}</small>
            </span>
        </span>
    </component>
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
.kpi3d {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
    padding: 9px 12px;
    border: 1px solid var(--gds-line);
    border-radius: 14px;
    background: linear-gradient(180deg, var(--gds-surface), var(--gds-tint));
    box-shadow: 0 6px 16px rgba(20, 50, 35, 0.08);
    color: var(--gds-text) !important;
    text-decoration: none !important;
    transition: transform 0.15s, box-shadow 0.15s;
}
a.kpi3d:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 22px rgba(20, 50, 35, 0.14);
}
.kpi3d__icon {
    flex: 0 0 36px;
    height: 36px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    box-shadow: inset 0 2px 0 rgba(255, 255, 255, 0.35), inset 0 -3px 0 rgba(0, 0, 0, 0.18), 0 5px 10px rgba(0, 0, 0, 0.18);
}
.kpi3d__text {
    min-width: 0;
}
.kpi3d__label {
    display: block;
    font-size: 11.5px;
    color: var(--gds-muted);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.kpi3d__line {
    display: flex;
    align-items: baseline;
    gap: 6px;
}
.kpi3d b {
    font-size: 21px;
    line-height: 1.15;
}
.kpi3d small {
    font-size: 10.5px;
    color: var(--gds-muted);
    white-space: nowrap;
}
.kpi3d small.is-up {
    color: #2e7d32;
}
.kpi3d small.is-down {
    color: #c62828;
}
</style>
