<template>
  <profile-page />
</template>

<script>
// Legacy personal-profile route: the modern profile page replaced this file.
import ProfilePage from "@/pages/profile/index.vue";

export default {
  name: "UsersProfileLegacy",
  components: { ProfilePage }
};
</script>
