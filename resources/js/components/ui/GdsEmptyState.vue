<template>
    <div class="gds-empty" :class="{ 'gds-empty--compact': compact }">
        <div class="gds-empty__icon"><v-icon :size="compact ? 32 : 44" color="green lighten-1">{{ icon }}</v-icon></div>
        <div class="gds-empty__title">{{ title }}</div>
        <div v-if="text" class="gds-empty__text">{{ text }}</div>
        <div v-if="$slots.default" class="gds-empty__action"><slot /></div>
    </div>
</template>

<script>
export default {
    name: "GdsEmptyState",
    props: {
        icon: { type: String, default: "mdi-tray-remove" },
        title: { type: String, default: "Nothing here yet" },
        text: { type: String, default: "" },
        compact: Boolean
    }
};
</script>
