<template>
  <div class="main-content">
    <!-- no id: the component loads the signed-in doctor (GET /api/doctors/me) -->
    <doctor-profile></doctor-profile>
  </div>
</template>

<script>
import DoctorProfile from "@/components/doctors/DoctorProfile";

export default {
  components: { DoctorProfile },
  head() {
    return { title: "My profile" };
  }
};
</script>
