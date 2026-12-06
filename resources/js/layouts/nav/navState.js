import Vue from "vue";

// Shared viewport flags for the shell + sidebar (one set of listeners).
//   desktop: >= 960px  (sidebar is a rail / expanded panel)
//   wide:    >= 1264px (expanded panel pushes the content instead of overlaying it)
export const navState = Vue.observable({
    desktop: true,
    wide: true
});

let refs = 0;
let mqDesktop = null;
let mqWide = null;

const sync = () => {
    navState.desktop = !!(mqDesktop && mqDesktop.matches);
    navState.wide = !!(mqWide && mqWide.matches);
};

const listen = (mq, fn) => {
    if (mq.addEventListener) mq.addEventListener("change", fn);
    else if (mq.addListener) mq.addListener(fn);
};
const unlisten = (mq, fn) => {
    if (mq.removeEventListener) mq.removeEventListener("change", fn);
    else if (mq.removeListener) mq.removeListener(fn);
};

// returns a stop() function; safe to call from several components
export function watchViewport() {
    if (typeof window === "undefined" || !window.matchMedia) return () => {};
    if (refs === 0) {
        mqDesktop = window.matchMedia("(min-width: 960px)");
        mqWide = window.matchMedia("(min-width: 1264px)");
        listen(mqDesktop, sync);
        listen(mqWide, sync);
    }
    refs++;
    sync();
    let stopped = false;
    return () => {
        if (stopped) return;
        stopped = true;
        refs--;
        if (refs === 0) {
            unlisten(mqDesktop, sync);
            unlisten(mqWide, sync);
            mqDesktop = mqWide = null;
        }
    };
}
