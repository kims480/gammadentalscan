<template>
  <new-request-form mode="admin" />
</template>

<script>
import NewRequestForm from "@/components/requests/newrequest/NewRequestForm.vue";

// Admin entry point (/admin/request/new): the shared form with the
// "Referring doctor" picker enabled.
export default {
  components: { NewRequestForm },
  head() {
    return {
      title: "New Request",
      meta: [
        {
          hid: "description",
          name: "description",
          content: "New Request | Gamma Dental Scan Radiology",
        },
      ],
    };
  },
};
</script>
