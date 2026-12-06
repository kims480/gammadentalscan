<template>
  <div class="gs-redirect" role="status"></div>
</template>

<script>
// Legacy /login route: the real page is /signin.
export default {
  name: "LoginRedirect",
  layout: "auth",
  created() {
    this.$router.replace({ name: "sign-in", query: this.$route.query }).catch(() => {});
  },
};
</script>
