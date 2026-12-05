<template>
    <v-chip small label dark :color="meta.color" class="font-weight-medium">
        {{ status }}
    </v-chip>
</template>

<script>
import { statusMeta } from "./statusMeta";
export default {
    name: "DashStatusChip",
    props: { status: { type: String, default: "" } },
    computed: {
        meta() {
            return statusMeta(this.status);
        }
    }
};
</script>
