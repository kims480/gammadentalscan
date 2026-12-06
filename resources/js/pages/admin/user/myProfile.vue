<template>
  <profile-page />
</template>

<script>
// Legacy "/user/profile" route: the modern profile page replaced this file.
import ProfilePage from "@/pages/profile/index.vue";

export default {
  name: "MyProfileLegacy",
  components: { ProfilePage }
};
</script>
