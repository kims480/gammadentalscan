// One open tab. It has its own $route, so a page in the background does not react when the address
// changes, and its DOM is taken out of the document while hidden (no duplicate ids when printing).
import Vue from "vue";
import { registerPane, unregisterPane } from "./tabs";

export default {
    name: "TabPane",
    props: {
        tab: { type: Object, required: true },
        active: { type: Boolean, default: false }
    },
    beforeCreate() {
        // runs after vue-router's own mixin: everything below this pane reads the pane's route
        const router = this._routerRoot._router;
        const holder = Vue.observable({ route: this.$options.propsData.tab.route });
        this.paneRoute = holder;
        this._routerRoot = {
            _router: router,
            get _route() {
                return holder.route;
            }
        };
    },
    watch: {
        "tab.route"(route) {
            this.paneRoute.route = route;
        },
        active() {
            this.place();
        }
    },
    created() {
        registerPane(this.tab.key, this);
    },
    mounted() {
        this.body = this.$refs.body;
        this.place();
    },
    beforeDestroy() {
        unregisterPane(this.tab.key, this);
    },
    methods: {
        place() {
            const inside = this.body.parentNode === this.$el;
            if (this.active && !inside) this.$el.appendChild(this.body);
            else if (!this.active && inside) this.$el.removeChild(this.body);
        },
        typed() {
            this.tab.touched = true;
        }
    },
    render(h) {
        return h("div", { class: "gds-pane" }, [
            h("div", { ref: "body", on: { input: this.typed } }, [h("router-view")])
        ]);
    }
};
