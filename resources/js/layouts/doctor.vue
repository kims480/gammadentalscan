<template>
  <app-shell />
</template>

<script>
import AppShell from "@/layouts/nav/AppShell";

// Doctor layout ("doctor-layout"): same shell as the admin layout. The sidebar
// shows the doctor menu because menuConfig filters the tree by role.
export default {
  name: "DoctorLayout",
  components: { AppShell },
};
</script>
