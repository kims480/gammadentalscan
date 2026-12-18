<template>
  <div class="main-content">
    <v-btn text small class="mb-2 no-print" :to="{ name: 'doctors' }">
      <v-icon left small>mdi-arrow-left</v-icon>All doctors
    </v-btn>
    <doctor-profile :doctor-id="$route.params.id"></doctor-profile>
  </div>
</template>

<script>
import DoctorProfile from "@/components/doctors/DoctorProfile";

export default {
  components: { DoctorProfile },
  head() {
    return { title: "Doctor profile" };
  }
};
</script>
