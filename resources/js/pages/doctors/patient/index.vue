<template>
  <patients-list />
</template>

<script>
// Doctor portal (/dentist/patients): the shared patients list, scoped to the
// doctor's own patients by the API and adapted by the /dentist route prefix.
import PatientsList from "@/pages/admin/patients/index.vue";

export default {
  name: "DoctorPatients",
  components: { PatientsList },
  head() {
    return { title: "Patients" };
  },
};
</script>
