<template>
  <error-page :code="code" />
</template>

<script>
import ErrorPage from "@/components/auth/ErrorPage.vue";

// Route /404 (and /error/:code when the lead adds it: 403, 404, 500).
export default {
  name: "NotFound",
  components: { ErrorPage },
  layout: "",
  head() {
    return { title: "Page Not Found" };
  },
  computed: {
    code() {
      const c = parseInt(
        (this.$route && ((this.$route.params && this.$route.params.code) || (this.$route.meta && this.$route.meta.code))) || 404,
        10
      );
      return [403, 404, 500].indexOf(c) !== -1 ? c : 404;
    },
  },
};
</script>
