<template>
    <header class="gds-header" :class="{ 'gds-header--sticky': sticky }">
        <v-breadcrumbs v-if="breadcrumbs && breadcrumbs.length" :items="breadcrumbs" class="gds-header__crumbs pa-0" divider="/">
            <template v-slot:item="{ item }">
                <v-breadcrumbs-item :to="item.to" :href="item.href" :disabled="item.disabled || (!item.to && !item.href)" exact>
                    {{ item.text }}
                </v-breadcrumbs-item>
            </template>
        </v-breadcrumbs>

        <div class="gds-header__row">
            <v-btn v-if="hasBack" icon class="gds-header__back" :aria-label="backLabel" :title="backLabel" @click="goBack">
                <v-icon>{{ $vuetify.rtl ? "mdi-arrow-right" : "mdi-arrow-left" }}</v-icon>
            </v-btn>
            <v-avatar v-if="icon" size="40" color="green lighten-5" class="gds-header__icon">
                <v-icon color="green darken-2">{{ icon }}</v-icon>
            </v-avatar>
            <div class="gds-header__titles">
                <slot name="title">
                    <h1 class="gds-h1">{{ title }}</h1>
                </slot>
                <slot name="subtitle">
                    <p v-if="subtitle" class="gds-header__sub">{{ subtitle }}</p>
                </slot>
            </div>

            <div v-if="$slots.primary || $slots.actions" class="gds-header__actions">
                <slot name="primary" />
                <template v-if="$slots.actions">
                    <v-menu v-if="collapsed" offset-y left bottom :close-on-content-click="true">
                        <template v-slot:activator="{ on, attrs }">
                            <v-btn icon :aria-label="moreLabel" :title="moreLabel" v-bind="attrs" v-on="on">
                                <v-icon>mdi-dots-horizontal</v-icon>
                            </v-btn>
                        </template>
                        <div class="gds-header__menu"><slot name="actions" /></div>
                    </v-menu>
                    <slot v-else name="actions" />
                </template>
            </div>
        </div>

        <div v-if="$slots.tabs" class="gds-header__tabs"><slot name="tabs" /></div>
    </header>
</template>

<script>
export default {
    name: "GdsPageHeader",
    props: {
        title: { type: String, default: "" },
        subtitle: { type: String, default: "" },
        icon: { type: String, default: "" },
        breadcrumbs: { type: Array, default: () => [] }, // [{ text, to }]  (last item without `to` is the current page)
        back: { type: [Boolean, String, Object], default: false }, // true = router back; string/object = router-link target
        backLabel: { type: String, default: "Back" },
        sticky: Boolean, // sticks under the app bar (see --gds-app-bar-height)
        collapse: { type: Boolean, default: true } // phones: `actions` slot collapses into a "..." menu
    },
    computed: {
        hasBack() {
            return !!this.back;
        },
        collapsed() {
            return this.collapse && !this.$vuetify.breakpoint.smAndUp;
        },
        moreLabel() {
            return this.$vuetify.rtl ? "المزيد" : "More actions";
        }
    },
    methods: {
        goBack() {
            this.$emit("back");
            if (this.back === true) {
                if (window.history.length > 1) this.$router.back();
                else this.$router.push("/");
            } else if (this.back) {
                this.$router.push(this.back);
            }
        }
    }
};
</script>
