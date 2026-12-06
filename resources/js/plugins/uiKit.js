/**
 * Gamma Dental Scan UI kit - global registration.
 * Registers every Gds* component (use as <gds-page-header>, <gds-data-list> ...) and
 * adds this.$gds.confirm / toast / error. See resources/js/components/ui/README.md
 */
import GdsPageHeader from "@/components/ui/GdsPageHeader.vue";
import GdsDataList from "@/components/ui/GdsDataList.vue";
import GdsRowActions from "@/components/ui/GdsRowActions.vue";
import GdsStatusChip from "@/components/ui/GdsStatusChip.vue";
import GdsChip from "@/components/ui/GdsChip.vue";
import GdsEmptyState from "@/components/ui/GdsEmptyState.vue";
import GdsErrorState from "@/components/ui/GdsErrorState.vue";
import GdsSkeleton from "@/components/ui/GdsSkeleton.vue";
import GdsFormCard from "@/components/ui/GdsFormCard.vue";
import GdsFormSection from "@/components/ui/GdsFormSection.vue";
import GdsFormActions from "@/components/ui/GdsFormActions.vue";
import GdsStatCard from "@/components/ui/GdsStatCard.vue";
import GdsSection from "@/components/ui/GdsSection.vue";
import { createGds } from "@/components/ui/gds";

const components = {
    GdsPageHeader,
    GdsDataList,
    GdsRowActions,
    GdsStatusChip,
    GdsChip,
    GdsEmptyState,
    GdsErrorState,
    GdsSkeleton,
    GdsFormCard,
    GdsFormSection,
    GdsFormActions,
    GdsStatCard,
    GdsSection
};

export default {
    install(Vue) {
        Object.keys(components).forEach(name => Vue.component(name, components[name]));
        Object.defineProperty(Vue.prototype, "$gds", {
            get() {
                if (!this.__gds) this.__gds = createGds(this);
                return this.__gds;
            }
        });
    }
};
