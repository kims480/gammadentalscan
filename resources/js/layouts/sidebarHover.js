import Vue from "vue";
import store from "@/store/index";

// Shared state for "open sidebar on burger hover".
// hoverOpened === true  -> sidebar was opened by hover (not pinned by a click)
export const hoverState = Vue.observable({ hoverOpened: false });

const CLOSE_DELAY = 250;
let timer = null;

const props = () => store.getters["largeSidebarM/getSideBarToggleProperties"];

export function cancelClose() {
    if (timer) {
        clearTimeout(timer);
        timer = null;
    }
}

export function hoverOpen(isTouchDevice) {
    cancelClose();
    if (isTouchDevice) return;
    if (!props().isSideNavOpen) {
        store.dispatch("largeSidebarM/changeSidebarProperties");
        hoverState.hoverOpened = true;
    }
}

export function scheduleClose() {
    cancelClose();
    if (!hoverState.hoverOpened) return;
    timer = setTimeout(() => {
        timer = null;
        if (!hoverState.hoverOpened) return;
        hoverState.hoverOpened = false;
        const p = props();
        if (p.isSecondarySideNavOpen) {
            store.dispatch("largeSidebarM/changeSecondarySidebarProperties");
        }
        if (p.isSideNavOpen) {
            store.dispatch("largeSidebarM/changeSidebarProperties");
        }
    }, CLOSE_DELAY);
}

// a click pins the sidebar open when it was opened by hover
export function pin() {
    cancelClose();
    const was = hoverState.hoverOpened;
    hoverState.hoverOpened = false;
    return was;
}
