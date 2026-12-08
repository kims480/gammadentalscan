// v-marquee: when a one-line label is cut off, scroll it back and forth while its row is hovered,
// focused or touched (styles in _app-shell.scss, ".is-scrolling"). Does nothing when the text fits.
export default {
    inserted(el) {
        const row = el.closest(".gds-nav__row, .gds-sb__who") || el;
        const start = () => {
            el.classList.remove("is-scrolling");
            const hidden = el.scrollWidth - el.clientWidth;
            if (hidden < 2) return;
            el.style.setProperty("--gds-shift", hidden + 6 + "px");
            el.style.setProperty("--gds-time", Math.max(3, hidden / 20 + 2) + "s");
            el.classList.add("is-scrolling");
        };
        const stop = () => el.classList.remove("is-scrolling");
        const on = { mouseenter: start, mouseleave: stop, focus: start, blur: stop, touchstart: start };
        Object.keys(on).forEach(name => row.addEventListener(name, on[name], { passive: true }));
        el.gdsMarqueeOff = () => Object.keys(on).forEach(name => row.removeEventListener(name, on[name]));
    },
    unbind(el) {
        if (el.gdsMarqueeOff) el.gdsMarqueeOff();
    }
};
