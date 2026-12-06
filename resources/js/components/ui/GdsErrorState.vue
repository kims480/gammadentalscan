<template>
    <div class="gds-empty gds-empty--error" role="alert" :class="{ 'gds-empty--compact': compact }">
        <div class="gds-empty__icon gds-empty__icon--error"><v-icon :size="compact ? 32 : 44" color="red lighten-1">mdi-alert-circle-outline</v-icon></div>
        <div class="gds-empty__title">{{ title }}</div>
        <div class="gds-empty__text">{{ text }}</div>
        <div class="gds-empty__action">
            <slot>
                <v-btn v-if="retry" depressed color="primary" :loading="loading" @click="$emit('retry')">
                    <v-icon left small>mdi-refresh</v-icon>{{ retryText }}
                </v-btn>
            </slot>
        </div>
    </div>
</template>

<script>
import { friendlyError } from "@/utils/friendlyError";
export default {
    name: "GdsErrorState",
    props: {
        error: { default: null }, // anything: string, axios error, true
        message: { type: String, default: "" }, // explicit text wins over `error`
        title: { type: String, default: "We couldn't load this" },
        retry: { type: Boolean, default: true }, // show the retry button (emits `retry`)
        retryText: { type: String, default: "Try again" },
        loading: Boolean,
        compact: Boolean
    },
    computed: {
        text() {
            if (this.message) return this.message;
            return friendlyError(this.error === true ? null : this.error);
        }
    }
};
</script>
