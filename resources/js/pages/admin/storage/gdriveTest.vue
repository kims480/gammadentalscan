<template>
    <storage-page />
</template>

<script>
// Test route (/admin/Test): the old duplicate test copy was retired, it now shows the same page as /admin/storage.
import StoragePage from "./index.vue";

export default {
    name: "AdminGdriveTest",
    components: { StoragePage }
};
</script>
