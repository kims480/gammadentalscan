<template>
    <v-chip
        :small="!large"
        :large="large"
        label
        :color="meta.hex"
        text-color="white"
        class="gds-chip gds-status-chip font-weight-medium"
    >
        <v-icon v-if="showIcon" left x-small>{{ meta.icon }}</v-icon>
        {{ text }}
    </v-chip>
</template>

<script>
import { statusMeta } from "@/components/dashboard/statusMeta";

// scan_status ids used by the API (3 is called "On-Process" by the backend)
const IDS = { 1: "Dispatched", 2: "Accepted", 3: "Processing", 4: "Done", 5: "Delivered", 9: "Rejected", 10: "Canceled" };
const ALIASES = { "on-process": "Processing", onprocess: "Processing", "on process": "Processing", cancelled: "Canceled" };

export default {
    name: "GdsStatusChip",
    props: {
        status: { type: [String, Number], default: "" }, // name ("Done", "On-Process") or id (1,2,3,4,5,9,10)
        label: { type: String, default: "" }, // override the displayed text (e.g. translated)
        showIcon: Boolean,
        large: Boolean
    },
    computed: {
        key() {
            const s = this.status;
            if (IDS[s]) return IDS[s];
            const low = String(s || "").trim().toLowerCase();
            return ALIASES[low] || String(s || "");
        },
        meta() {
            return statusMeta(this.key);
        },
        text() {
            return this.label || String(this.status === 3 ? "On-Process" : this.key);
        }
    }
};
</script>
