<template>
  <div class="pb-6">
    <request-view
      :request-id="id"
      :preview="scanRequest"
      @loaded="(item, label) => (title = label)"
      @close="goBack"
    />
  </div>
</template>

<script>
// /admin/request/:id - the redesigned request page (progress, services,
// results + Google Drive upload for admins, status actions, activity).
// All the work is done by the shared component; the Drive upload logic lives
// in components/requests/view/ResultsAdmin.vue.
import RequestView from "@/components/requests/view/RequestView.vue";

export default {
  name: "AdminRequestPage",
  components: { RequestView },
  props: {
    scanRequest: {
      type: Object,
      default: null,
    },
    id: {
      type: [Number, String],
      required: true,
    },
  },
  data: () => ({ title: "" }),
  head() {
    return {
      title: "Scan Request Details - " + (this.title || this.id),
    };
  },
  methods: {
    goBack() {
      if (window.history.length > 1) this.$router.go(-1);
      else this.$router.push({ name: "request-list" });
    },
  },
};
</script>
