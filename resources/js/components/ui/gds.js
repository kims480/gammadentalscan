/**
 * $gds helpers (installed by plugins/uiKit.js as Vue.prototype.$gds).
 *   await this.$gds.confirm({ title, text, confirmText, cancelText, danger })  -> true | false
 *   this.$gds.toast("Saved", "success" | "error" | "info")
 *   this.$gds.error(err)  -> error toast using friendlyError(err)
 */
import { friendlyError } from "@/utils/friendlyError";

const isRtl = () => {
    try {
        return !!document.querySelector(".v-application--is-rtl");
    } catch (e) {
        return false;
    }
};

export function createGds(vm) {
    const dispatch = (action, payload) => {
        if (vm.$store) vm.$store.dispatch("notifications/" + action, payload);
    };
    return {
        confirm(opts = {}) {
            const o = typeof opts === "string" ? { title: opts } : opts;
            const rtl = isRtl();
            const swal = vm.$swal;
            if (!swal) return Promise.resolve(window.confirm(o.title || o.text || ""));
            return swal
                .fire({
                    title: o.title || (rtl ? "هل أنت متأكد؟" : "Are you sure?"),
                    text: o.text || "",
                    icon: o.danger ? "warning" : "question",
                    showCancelButton: true,
                    reverseButtons: rtl,
                    focusCancel: !!o.danger,
                    confirmButtonText: o.confirmText || (rtl ? "تأكيد" : "Confirm"),
                    cancelButtonText: o.cancelText || (rtl ? "إلغاء" : "Cancel"),
                    confirmButtonColor: o.danger ? "#e53935" : "#138012",
                    cancelButtonColor: "#757575"
                })
                .then(r => !!(r && (r.isConfirmed !== undefined ? r.isConfirmed : r.value)));
        },
        toast(message, type = "success") {
            if (type === "error") return dispatch("pushErrorNotify", message);
            if (type === "info" || type === "warning") return dispatch("pushNotif", message);
            return dispatch("pushSuccessNotify", message);
        },
        error(err, fallback) {
            return dispatch("pushErrorNotify", friendlyError(err, fallback));
        },
        friendlyError
    };
}
