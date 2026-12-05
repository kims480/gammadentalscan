<template>
  <div class="main-content">
    <doctor-profile :id="id" />
  </div>
</template>

<script>
import DoctorProfile from "@/components/doctor/DoctorProfile.vue";
export default {
  components: { DoctorProfile },
  computed: {
    id() {
      return this.$route.params.id;
    }
  }
};
</script>
