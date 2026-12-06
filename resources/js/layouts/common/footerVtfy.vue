<template>
  <footer class="gds-footer" role="contentinfo">
    <img class="gds-footer__logo" src="@/assets/images/logo.png" alt="" height="20" width="20" />
    <span class="gds-footer__text">
      &copy; {{ new Date().getFullYear() }} <strong>Gamma Dental Scan</strong>
    </span>
  </footer>
</template>

<script>
export default {
  name: "AppFooterSlim",
};
</script>
