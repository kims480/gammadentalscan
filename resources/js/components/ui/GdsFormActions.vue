<template>
    <div class="gds-factions" :class="{ 'gds-factions--sticky': sticky }">
        <div class="gds-factions__inner">
            <div class="gds-factions__start"><slot name="start" /></div>
            <slot>
                <v-btn text :disabled="loading" @click="$emit('cancel')">{{ cancelText }}</v-btn>
                <v-btn depressed color="primary" :loading="loading" :disabled="disabled" @click="$emit('save')">
                    <v-icon left small>mdi-content-save-outline</v-icon>{{ saveText }}
                </v-btn>
            </slot>
        </div>
    </div>
</template>

<script>
export default {
    name: "GdsFormActions",
    props: {
        loading: Boolean,
        disabled: Boolean,
        sticky: { type: Boolean, default: true }, // sticky bottom bar on phones only
        saveText: { type: String, default: "Save" },
        cancelText: { type: String, default: "Cancel" }
    }
};
</script>
