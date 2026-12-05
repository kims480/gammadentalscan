<template>
  <new-request-form mode="doctor" />
</template>

<script>
import NewRequestForm from "@/components/requests/newrequest/NewRequestForm.vue";

// Doctor entry point (/dentist/new-case): the shared form; the API only
// returns the doctor's own patients and requests are dispatched under the
// doctor's own account.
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
