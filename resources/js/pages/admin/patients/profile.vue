<template>
  <div class="main-content">
    <patient-profile :id="id" :portal="portal" />
  </div>
</template>

<script>
import PatientProfile from "@/components/patient/PatientProfile.vue";
export default {
  components: { PatientProfile },
  props: {
    id: { type: [Number, String], required: true },
    name: { type: String, default: "" },
  },
  computed: {
    portal() {
      return this.$route.path.indexOf("/dentist") === 0 ? "doctor" : "admin";
    },
  },
};
</script>
