<template>
    <coming-soon
        title="Offers"
        subtitle="Promotions and special prices"
        icon="mdi-tag-multiple-outline"
        text="Creating and publishing offers from the dashboard is not available yet."
        :points="['Create offers with start and end dates', 'Target doctors or all users', 'Publish offers to the website']"
    />
</template>

<script>
import ComingSoon from "@/components/content/ComingSoon.vue";

export default {
    name: "AdminOffers",
    components: { ComingSoon }
};
</script>
