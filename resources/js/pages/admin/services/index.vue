<template>
    <coming-soon
        title="Services"
        subtitle="The scan services offered by the clinic"
        icon="mdi-tooth-outline"
        text="Managing the list of services from the dashboard is not available yet."
        :points="['Add and edit scan services', 'Set prices and availability', 'Show services on the public website']"
    />
</template>

<script>
import ComingSoon from "@/components/content/ComingSoon.vue";

export default {
    name: "AdminServices",
    components: { ComingSoon }
};
</script>
