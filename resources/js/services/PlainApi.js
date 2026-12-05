/** Plain axios client (no global overlay/progress interceptors). */
import axios from "axios";
import ServicesConst from "@/services/ServicesConst";

const api = axios.create({
    baseURL: ServicesConst.myFullBaseURL + "api",
    withCredentials: true,
    headers: {
        Accept: "application/json",
        "X-Requested-With": "XMLHttpRequest"
    },
    timeout: 20000
});
api.interceptors.request.use(config => {
    const token = localStorage.getItem("token");
    if (token) config.headers.Authorization = "Bearer " + token;
    return config;
});

export const TYPE_META = {
    new_request: { icon: "mdi-file-plus-outline", color: "green", label: "New request" },
    status_change: { icon: "mdi-swap-horizontal-circle-outline", color: "blue", label: "Status change" },
    message: { icon: "mdi-email-outline", color: "orange", label: "Message" },
    system: { icon: "mdi-bell-outline", color: "grey darken-1", label: "System" }
};

export function typeMeta(type) {
    return TYPE_META[type] || TYPE_META.system;
}

/** Turn a stored link into a router location for the given roles. */
export function resolveLink(n, roles) {
    if (!n || !n.link) return null;
    const r = roles || [];
    const isDoctor =
        r.indexOf("DOCTOR") > -1 &&
        !r.some(x => ["ADMIN", "SUPER_ADMIN", "DEVELOPER"].indexOf(x) > -1);
    if (isDoctor && n.request_id) {
        return "/dentist/case-details/" + (n.rq_num || n.request_id) + "/" + n.request_id;
    }
    return n.link;
}

export function timeAgo(iso) {
    if (!iso) return "";
    const s = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 1000));
    if (s < 60) return "just now";
    const m = Math.floor(s / 60);
    if (m < 60) return m + " min ago";
    const h = Math.floor(m / 60);
    if (h < 24) return h + " h ago";
    const d = Math.floor(h / 24);
    if (d < 30) return d + " d ago";
    return new Date(iso).toLocaleDateString();
}

export default api;
