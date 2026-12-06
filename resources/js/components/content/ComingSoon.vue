<template>
    <div class="gds-page">
        <gds-page-header :title="title" :subtitle="subtitle" :icon="icon" :breadcrumbs="[{ text: 'Home', to: '/' }, { text: title }]" />
        <div class="gds-card cs-card">
            <gds-empty-state :icon="icon" :title="headline" :text="text">
                <v-btn color="primary" depressed to="/">
                    <v-icon left>mdi-view-dashboard-outline</v-icon>Back to dashboard
                </v-btn>
            </gds-empty-state>
            <ul v-if="points.length" class="cs-points" aria-label="Planned features">
                <li v-for="p in points" :key="p">
                    <v-icon small color="green darken-2" class="me-2">mdi-check-circle-outline</v-icon>{{ p }}
                </li>
            </ul>
        </div>
    </div>
</template>

<script>
/** Honest "not available yet" page for sections that have no backend. */
export default {
    name: "ComingSoon",
    props: {
        title: { type: String, required: true },
        subtitle: { type: String, default: "" },
        icon: { type: String, default: "mdi-timer-sand" },
        headline: { type: String, default: "Coming soon" },
        text: { type: String, default: "This section is not available yet. We are working on it." },
        points: { type: Array, default: () => [] }
    }
};
</script>

<style lang="scss" scoped>
.cs-card {
    padding: 32px 16px;
}
.cs-points {
    list-style: none;
    margin: 24px auto 0;
    padding: 0;
    max-width: 420px;
    li {
        display: flex;
        align-items: flex-start;
        padding: 6px 0;
        font-size: 15px;
    }
}
</style>
