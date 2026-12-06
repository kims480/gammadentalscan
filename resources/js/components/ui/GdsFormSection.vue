<template>
    <section class="gds-fsection">
        <header v-if="title" class="gds-fsection__head">
            <span v-if="step || icon" class="gds-fsection__badge">
                <v-icon v-if="icon" small dark>{{ icon }}</v-icon>
                <template v-else>{{ step }}</template>
            </span>
            <div class="gds-minw0">
                <h3 class="gds-h3">{{ title }}</h3>
                <div v-if="description" class="gds-caption">{{ description }}</div>
            </div>
        </header>
        <v-row dense class="gds-fsection__grid">
            <slot />
        </v-row>
    </section>
</template>

<script>
// Children are normally <v-col cols="12" sm="6"> ... </v-col> (default 2-column grid from sm up).
export default {
    name: "GdsFormSection",
    props: {
        title: { type: String, default: "" },
        description: { type: String, default: "" },
        step: { type: [Number, String], default: "" }, // numbered badge
        icon: { type: String, default: "" } // icon badge (wins over step)
    }
};
</script>
