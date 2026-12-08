// Live price for the new request form (needs `priceInput`, `priceAllowed`, `calcPrice`, `price` on the component).
import api from "@/services/ServicesConst";

const KEY = "gds.calcPrice";

export default {
    watch: {
        priceInput() {
            this.refreshPrice();
        },
        calcPrice(on) {
            try {
                localStorage.setItem(KEY, on ? "1" : "0");
            } catch (e) {
                // storage blocked: the switch just resets next time
            }
            this.refreshPrice();
        }
    },
    created() {
        api.myApiClient
            .get("pricing/access")
            .then(r => {
                this.priceAllowed = !!r.data.view;
                try {
                    this.calcPrice = this.priceAllowed && localStorage.getItem(KEY) === "1";
                } catch (e) {
                    this.calcPrice = false;
                }
            })
            .catch(() => {});
    },
    beforeDestroy() {
        clearTimeout(this.priceTimer);
    },
    methods: {
        refreshPrice() {
            clearTimeout(this.priceTimer);
            if (!this.priceAllowed || !this.calcPrice) return;
            this.priceTimer = setTimeout(() => {
                const asked = this.priceInput;
                api.myApiClient
                    .post("pricing/quote", JSON.parse(asked))
                    .then(r => {
                        // ignore an answer that arrives after the selection moved on
                        if (asked === this.priceInput) this.price = r.data.price;
                    })
                    .catch(() => {});
            }, 300);
        }
    }
};
