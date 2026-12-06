<template>
    <storage-page />
</template>

<script>
// Legacy route (/admin/gdrive): the old jQuery-style copy was retired, it now shows the same page as /admin/storage.
import StoragePage from "./index.vue";

export default {
    name: "AdminGdrive",
    components: { StoragePage }
};
</script>
