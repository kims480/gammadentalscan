<template>
  <v-main class="gs-auth-main">
    <transition name="page" mode="out-in">
      <router-view />
    </transition>
    <!-- <template v-if="show">
        <notifications :snackbar="notifications.show" :text="notifications.message" ></notifications>
    </template> -->
  </v-main>
</template>

<script>
import { mapGetters } from "vuex";
export default {
  name: "AuthLayout",
  head() {
    return {
      titleTemplate: "%s | Gamma Dental Radiology Center",
      meta: [
        {
          hid: "description",
          name: "description",
          content: "Main page for Gamma Dental Scan Radiology",
        },
      ],
    };
  },
  computed: {
    //   ...mapGetters({notifications:"notifications/notifications",show:"notifications/showNotifications"}),
    ...mapGetters(["lng"]),
  },
};
</script>

<style lang="scss">
.gs-auth-main {
  background: #f4f8f4;
}
.gs-auth-main > .v-main__wrap {
  display: flex;
  flex-direction: column;
}
</style>
