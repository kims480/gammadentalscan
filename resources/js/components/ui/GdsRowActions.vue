<template>
    <div class="gds-row-actions" :class="{ 'gds-row-actions--mobile': isMobile }" @click.stop>
        <slot>
            <!-- phones: every action as a labelled icon button -->
            <template v-if="isMobile">
                <button
                    v-for="a in mobileInline"
                    :key="a.key"
                    type="button"
                    class="gds-ra-m"
                    :class="{ 'is-disabled': a.disabled }"
                    :disabled="a.disabled"
                    :aria-label="a.label"
                    @click="run(a)"
                >
                    <v-icon size="20" :color="colorOf(a)">{{ a.icon }}</v-icon>
                    <span class="gds-ra-m__label">{{ a.label }}</span>
                </button>
                <v-menu v-if="mobileOverflow.length" offset-y left top min-width="200">
                    <template v-slot:activator="{ on, attrs }">
                        <button type="button" class="gds-ra-m" :aria-label="moreLabel" v-bind="attrs" v-on="on">
                            <v-icon size="20" color="grey darken-1">mdi-dots-horizontal</v-icon>
                            <span class="gds-ra-m__label">{{ moreLabel }}</span>
                        </button>
                    </template>
                    <v-list dense class="py-1">
                        <v-list-item v-for="a in mobileOverflow" :key="a.key" :disabled="a.disabled" @click="run(a)">
                            <v-list-item-icon class="me-3 my-2"><v-icon size="20" :color="colorOf(a)">{{ a.icon }}</v-icon></v-list-item-icon>
                            <v-list-item-title :class="{ 'red--text': isDanger(a) }">{{ a.label }}</v-list-item-title>
                        </v-list-item>
                    </v-list>
                </v-menu>
            </template>

            <!-- desktop: inline icon buttons + overflow menu -->
            <template v-else>
                <v-tooltip v-for="a in inline" :key="a.key" bottom open-delay="300">
                    <template v-slot:activator="{ on, attrs }">
                        <v-btn
                            icon
                            width="36"
                            height="36"
                            :disabled="a.disabled"
                            :aria-label="a.label"
                            v-bind="attrs"
                            v-on="on"
                            @click.stop="run(a)"
                        >
                            <v-icon size="20" :color="colorOf(a)">{{ a.icon }}</v-icon>
                        </v-btn>
                    </template>
                    <span>{{ a.label }}</span>
                </v-tooltip>

                <v-menu v-if="overflow.length" offset-y left bottom min-width="180">
                    <template v-slot:activator="{ on, attrs }">
                        <v-btn icon width="36" height="36" :aria-label="moreLabel" :title="moreLabel" v-bind="attrs" v-on="on" @click.stop>
                            <v-icon size="20">mdi-dots-horizontal</v-icon>
                        </v-btn>
                    </template>
                    <v-list dense class="py-1">
                        <template v-for="a in overflow">
                            <v-divider v-if="a.divider" :key="a.key + '-d'" />
                            <v-list-item :key="a.key" :disabled="a.disabled" @click="run(a)">
                                <v-list-item-icon class="me-3 my-2">
                                    <v-icon size="20" :color="colorOf(a)">{{ a.icon }}</v-icon>
                                </v-list-item-icon>
                                <v-list-item-title :class="{ 'red--text': isDanger(a) }">{{ a.label }}</v-list-item-title>
                            </v-list-item>
                        </template>
                    </v-list>
                </v-menu>
            </template>
        </slot>
    </div>
</template>

<script>
// Default colour per action key (override with action.color)
const COLORS = {
    view: "blue darken-1",
    show: "blue darken-1",
    open: "blue darken-1",
    edit: "green darken-2",
    update: "green darken-2",
    approve: "teal",
    accept: "teal",
    activate: "teal",
    reject: "orange darken-2",
    cancel: "orange darken-2",
    deactivate: "orange darken-2",
    delete: "red",
    remove: "red"
};

export default {
    name: "GdsRowActions",
    props: {
        // [{ key, icon, label, color, show, disabled, divider, danger, confirm, confirmTitle, confirmText }]
        actions: { type: Array, default: () => [] },
        item: { default: null }, // optional row; passed back as 2nd arg of `action`
        max: { type: Number, default: 3 }, // desktop: max controls incl. the "more" button
        mobile: { type: [Boolean, String], default: "auto" } // "auto" follows breakpoint (< 960px), or force true/false
    },
    computed: {
        isMobile() {
            if (this.mobile === true || this.mobile === "true") return true;
            if (this.mobile === false || this.mobile === "false") return false;
            return !this.$vuetify.breakpoint.mdAndUp;
        },
        visible() {
            return this.actions.filter(a => a && a.show !== false && (typeof a.show !== "function" || a.show(this.item)));
        },
        inline() {
            return this.visible.length <= this.max ? this.visible : this.visible.slice(0, Math.max(this.max - 1, 1));
        },
        mobileInline() {
            return this.visible.length <= 4 ? this.visible : this.visible.slice(0, 3);
        },
        mobileOverflow() {
            return this.visible.length <= 4 ? [] : this.visible.slice(3);
        },
        overflow() {
            return this.visible.slice(this.inline.length);
        },
        moreLabel() {
            return this.$vuetify.rtl ? "المزيد" : "More actions";
        }
    },
    methods: {
        isDanger(a) {
            return !!(a.danger || a.key === "delete" || a.key === "remove") && a.danger !== false;
        },
        colorOf(a) {
            return a.color || (this.isDanger(a) ? "red" : COLORS[a.key] || "grey darken-1");
        },
        async run(a) {
            if (a.disabled) return;
            if (this.isDanger(a) || a.confirm) {
                const ok = await this.$gds.confirm({
                    title: a.confirmTitle || a.label + "?",
                    text: a.confirmText || "",
                    confirmText: a.label,
                    danger: this.isDanger(a)
                });
                if (!ok) return;
            }
            this.$emit("action", a.key, this.item);
        }
    }
};
</script>
