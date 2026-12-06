<template>
  <app-shell />
</template>

<script>
import AppShell from "@/layouts/nav/AppShell";

// Admin layout ("large-sidebar-layout"): the shared shell + data-driven sidebar.
export default {
  name: "LargeSidebarLayout",
  components: { AppShell },
};
</script>
