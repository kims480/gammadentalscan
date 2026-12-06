<template>
    <section class="gds-card gds-section" :class="{ 'gds-section--flush': flush }">
        <header v-if="title || $slots.title || $slots.actions" class="gds-section__head">
            <div class="gds-section__title">
                <v-icon v-if="icon" small color="green darken-2" class="me-2">{{ icon }}</v-icon>
                <slot name="title"><h2 class="gds-h3">{{ title }}</h2></slot>
                <span v-if="subtitle" class="gds-section__sub">{{ subtitle }}</span>
            </div>
            <div v-if="$slots.actions" class="gds-section__actions"><slot name="actions" /></div>
        </header>
        <div class="gds-section__body"><slot /></div>
    </section>
</template>

<script>
export default {
    name: "GdsSection",
    props: {
        title: { type: String, default: "" },
        subtitle: { type: String, default: "" },
        icon: { type: String, default: "" },
        flush: Boolean // no body padding (tables, lists)
    }
};
</script>
