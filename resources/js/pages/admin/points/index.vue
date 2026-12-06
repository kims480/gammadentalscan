<template>
    <coming-soon
        title="Ratings & Points"
        subtitle="Doctor loyalty points and ratings"
        icon="mdi-star-circle-outline"
        text="Ratings and points are not available in the dashboard yet."
        :points="['Points earned per completed scan', 'Doctor rating overview', 'Rewards and redemption history']"
    />
</template>

<script>
import ComingSoon from "@/components/content/ComingSoon.vue";

export default {
    name: "AdminPoints",
    components: { ComingSoon }
};
</script>
