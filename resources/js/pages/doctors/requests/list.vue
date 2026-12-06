<template>
  <requests-list />
</template>

<script>
// Doctor portal (/dentist/cases-list): the shared requests list. The API only
// returns the doctor's own requests and the /dentist route prefix switches the
// list to the doctor vocabulary and actions (view / open / cancel).
import RequestsList from "@/pages/admin/requests/list.vue";

export default {
  name: "DoctorRequestsList",
  components: { RequestsList },
  head() {
    return { title: "Cases" };
  },
};
</script>
