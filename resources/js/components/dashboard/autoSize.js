// Keeps `w` and `h` equal to the size of the component's `box` element, for charts drawn in pixels.
export default {
    data() {
        return { w: 0, h: 0 };
    },
    mounted() {
        const measure = () => {
            const el = this.$refs.box;
            if (!el) return;
            this.w = el.clientWidth;
            this.h = el.clientHeight;
        };
        measure();
        if (window.ResizeObserver) {
            this.sizeWatcher = new ResizeObserver(measure);
            this.sizeWatcher.observe(this.$refs.box);
        } else {
            window.addEventListener("resize", measure);
            this.sizeWatcher = { disconnect: () => window.removeEventListener("resize", measure) };
        }
    },
    beforeDestroy() {
        if (this.sizeWatcher) this.sizeWatcher.disconnect();
    }
};
