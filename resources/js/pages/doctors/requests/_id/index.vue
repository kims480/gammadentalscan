<template>
  <div class="pb-6">
    <request-view
      :request-id="requestKey"
      :preview="scanRequest"
      @loaded="(item, label) => (title = label)"
      @close="goBack"
    />
  </div>
</template>

<script>
// /dentist/case-details/:rqNum/:id (and /:rqNum) - the doctor's view of a
// case. Shared component; a doctor only gets the "Cancel request" action.
import RequestView from "@/components/requests/view/RequestView.vue";

export default {
  name: "DoctorRequestPage",
  components: { RequestView },
  props: {
    scanRequest: {
      type: Object,
      default: null,
    },
    id: {
      type: [Number, String],
      required: false,
    },
    rqNum: {
      type: String,
      required: false,
    },
  },
  computed: {
    requestKey() {
      return this.id || this.rqNum;
    },
  },
  data: () => ({ title: "" }),
  head() {
    return {
      title: "Case Info | " + (this.title || this.rqNum || this.id),
    };
  },
  methods: {
    goBack() {
      if (window.history.length > 1) this.$router.go(-1);
      else this.$router.push({ name: "doctor-request-list" });
    },
  },
};
</script>
