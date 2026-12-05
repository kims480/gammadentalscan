/** Shared status order/colours for the dashboard (hex values drive charts, names drive Vuetify chips). */
export const STATUS_ORDER = [
    "Dispatched",
    "Accepted",
    "Processing",
    "Done",
    "Delivered",
    "Canceled",
    "Rejected"
];
export const STATUS_META = {
    Dispatched: { hex: "#1e88e5", color: "blue", icon: "mdi-send-outline" },
    Accepted: { hex: "#00897b", color: "teal", icon: "mdi-check-circle-outline" },
    Processing: { hex: "#fb8c00", color: "orange", icon: "mdi-progress-clock" },
    Done: { hex: "#43a047", color: "green", icon: "mdi-check-all" },
    Delivered: { hex: "#1b5e20", color: "green darken-4", icon: "mdi-truck-check-outline" },
    Canceled: { hex: "#9e9e9e", color: "grey", icon: "mdi-cancel" },
    Rejected: { hex: "#e53935", color: "red", icon: "mdi-close-circle-outline" }
};
export function statusMeta(s) {
    return STATUS_META[s] || { hex: "#9e9e9e", color: "grey", icon: "mdi-help-circle-outline" };
}
