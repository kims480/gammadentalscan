// Small shared bits of the Content & growth pages.
export const errorText = e => (e && e.response && e.response.data && e.response.data.message) || "Please try again.";

export const toast = (vm, message, bad) => vm.$toasted[bad ? "error" : "success"](message, { position: "top-center" }).goAway(3500);

export const confirmThen = (vm, title, text, run) =>
    vm.$swal
        .fire({ title, text, icon: "warning", showCancelButton: true, confirmButtonText: "Yes" })
        .then(r => (r.isConfirmed ? run().catch(e => toast(vm, errorText(e), true)) : null));
