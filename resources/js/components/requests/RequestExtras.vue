<template>
  <div class="request-extras mt-3">
    <v-progress-linear v-if="loading" indeterminate color="green"></v-progress-linear>
    <v-alert v-if="error" type="error" text dense>{{ error }}</v-alert>

    <v-card v-if="d" outlined>
      <v-card-title class="subtitle-1 green--text text--darken-2 py-2">
        <v-icon left color="green">mdi-clipboard-text</v-icon>Case details
        <v-spacer></v-spacer>
        <v-btn v-if="showPrint" small outlined color="green" class="no-print" @click="print">
          <v-icon left small>mdi-printer</v-icon>Print
        </v-btn>
      </v-card-title>

      <v-card-text>
        <!-- payment + patient age -->
        <v-row dense align="center">
          <v-col cols="12" sm="6" class="d-flex align-center">
            <v-icon small class="mr-2">mdi-cash-multiple</v-icon>
            <span class="mr-2 grey--text text--darken-1">Payment:</span>
            <template v-if="d.can.edit_payment">
              <v-select
                :value="d.payment_method"
                :items="paymentItems"
                dense
                hide-details
                clearable
                placeholder="Not set"
                class="payment-select no-print"
                :loading="savingPayment"
                @change="savePayment"
              ></v-select>
              <strong class="print-only">{{ d.payment_label || "Not set" }}</strong>
            </template>
            <v-chip v-else-if="d.payment_label" small>{{ d.payment_label }}</v-chip>
            <span v-else class="grey--text">Not set</span>
          </v-col>
          <v-col cols="12" sm="6" class="d-flex align-center">
            <v-icon small class="mr-2">mdi-account-clock</v-icon>
            <span class="mr-2 grey--text text--darken-1">Patient age:</span>
            <strong v-if="d.patient_age !== null">{{ d.patient_age }} years</strong>
            <span v-else class="grey--text">Not recorded</span>
          </v-col>
        </v-row>

        <v-divider v-if="showFeedback" class="my-3"></v-divider>

        <!-- feedback (the request page has its own rating card, so it can be turned off) -->
        <div v-if="showFeedback">
        <div class="subtitle-2 mb-1"><v-icon left small>mdi-star-circle</v-icon>Feedback</div>
        <div v-if="d.can.feedback" class="mb-2">
          <v-rating
            v-model="fb.rating"
            color="amber darken-2"
            background-color="grey lighten-1"
            hover
            medium
            class="no-print"
          ></v-rating>
          <v-textarea
            v-model="fb.comment"
            label="How was the service? (optional)"
            rows="2"
            auto-grow
            outlined
            dense
            hide-details
            class="mt-1 no-print"
          ></v-textarea>
          <div class="mt-2 no-print">
            <v-btn
              small
              color="success"
              :disabled="!fb.rating"
              :loading="savingFeedback"
              @click="saveFeedback"
              >{{ d.feedback ? "Update feedback" : "Send feedback" }}</v-btn
            >
          </div>
          <div v-if="d.feedback" class="print-only">
            {{ d.feedback.rating }}/5 <span v-if="d.feedback.comment">- {{ d.feedback.comment }}</span>
          </div>
        </div>
        <div v-else-if="d.feedback">
          <v-rating :value="d.feedback.rating" readonly dense small color="amber darken-2"></v-rating>
          <div v-if="d.feedback.comment" class="pre-wrap">{{ d.feedback.comment }}</div>
        </div>
        <div v-else class="grey--text">
          Feedback can be left once the request is Done or Delivered.
        </div>
        </div>

        <v-divider class="my-3"></v-divider>

        <!-- notes -->
        <div class="subtitle-2 mb-2"><v-icon left small>mdi-note-text</v-icon>Notes</div>
        <div v-if="!d.notes.length" class="grey--text mb-2">No notes yet.</div>
        <div v-for="n in d.notes" :key="n.id" class="note mb-2" :class="{ internal: n.is_internal }">
          <div class="d-flex align-center flex-wrap">
            <strong class="mr-2">{{ n.author ? n.author.name : "—" }}</strong>
            <v-chip v-if="n.status_text" x-small class="mr-1" color="green" dark>{{ n.status_text }}</v-chip>
            <v-chip v-if="n.is_internal" x-small class="mr-1" color="orange" dark>Internal</v-chip>
            <span class="caption grey--text text--darken-1">{{ fmt(n.created_at) }}</span>
            <v-spacer></v-spacer>
            <v-btn
              v-if="n.mine || d.can.edit_payment"
              icon
              x-small
              class="no-print"
              title="Delete note"
              @click="removeNote(n)"
              ><v-icon small>mdi-delete</v-icon></v-btn
            >
          </div>
          <div class="pre-wrap">{{ n.body }}</div>
        </div>

        <div class="no-print mt-3">
          <v-textarea
            v-model="newNote"
            label="Add a note"
            rows="2"
            auto-grow
            outlined
            dense
            hide-details
            :counter="5000"
          ></v-textarea>
          <div class="d-flex align-center mt-2">
            <v-checkbox
              v-if="d.can.internal_note"
              v-model="internal"
              label="Internal (hidden from the doctor)"
              dense
              hide-details
              class="mt-0 pt-0"
            ></v-checkbox>
            <v-spacer></v-spacer>
            <v-btn
              small
              color="success"
              :disabled="!newNote.trim()"
              :loading="savingNote"
              @click="addNote"
              >Add note</v-btn
            >
          </div>
          <div class="caption grey--text mt-1">
            The note is filed under the current step: {{ d.status.text }}.
          </div>
        </div>
      </v-card-text>
    </v-card>
  </div>
</template>

<script>
import ServicesConst from "@/services/ServicesConst";
import { PAYMENT_METHODS } from "@/utils/paymentMethods";

const api = ServicesConst.myApiClient;

export default {
  name: "RequestExtras",
  props: {
    // request id, or its RQ number
    requestId: { type: [Number, String], default: null },
    // DOM id of the element to print (the whole request page)
    printTarget: { type: String, default: "request-details" },
    showFeedback: { type: Boolean, default: true },
    showPrint: { type: Boolean, default: true }
  },
  data: () => ({
    d: null,
    loading: false,
    error: "",
    newNote: "",
    internal: false,
    fb: { rating: 0, comment: "" },
    savingPayment: false,
    savingNote: false,
    savingFeedback: false
  }),
  computed: {
    paymentItems() {
      return PAYMENT_METHODS;
    }
  },
  watch: {
    requestId(v) {
      if (v) this.load();
    }
  },
  created() {
    if (this.requestId) this.load();
  },
  methods: {
    url(tail = "") {
      return "/scanrequest/" + encodeURIComponent(this.requestId) + tail;
    },
    fmt(s) {
      const x = new Date(String(s).replace(" ", "T") + "Z"); // the server keeps UTC
      return isNaN(x)
        ? ""
        : x.toLocaleString(undefined, { year: "numeric", month: "short", day: "numeric", hour: "2-digit", minute: "2-digit" });
    },
    apply(data) {
      this.d = data;
      this.$emit("notes", data.notes || []);
      this.fb = {
        rating: data.feedback ? data.feedback.rating : 0,
        comment: data.feedback && data.feedback.comment ? data.feedback.comment : ""
      };
    },
    fail(err, fallback) {
      const r = err.response;
      this.error =
        r && r.status === 422 && r.data
          ? (r.data.message && !r.data.errors ? r.data.message : Object.values(r.data.errors || {}).map(m => m[0]).join(" ")) || fallback
          : fallback;
    },
    async load() {
      this.loading = true;
      this.error = "";
      try {
        this.apply((await api.get(this.url("/extras"))).data);
      } catch (err) {
        this.error = "Could not load the case details.";
      } finally {
        this.loading = false;
      }
    },
    async savePayment(v) {
      this.savingPayment = true;
      this.error = "";
      try {
        this.apply((await api.put(this.url("/payment"), { payment_method: v || null })).data);
      } catch (err) {
        this.fail(err, "Could not save the payment method.");
        this.load();
      } finally {
        this.savingPayment = false;
      }
    },
    async addNote() {
      this.savingNote = true;
      this.error = "";
      try {
        await api.post(this.url("/notes"), { body: this.newNote, is_internal: this.internal });
        this.newNote = "";
        this.internal = false;
        await this.load();
      } catch (err) {
        this.fail(err, "Could not add the note.");
      } finally {
        this.savingNote = false;
      }
    },
    async removeNote(n) {
      const ok = await this.$swal({
        title: "Delete this note?",
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: "Delete"
      });
      if (!ok || !(ok.value || ok.isConfirmed)) return;
      try {
        await api.delete(this.url("/notes/" + n.id));
        await this.load();
      } catch (err) {
        this.fail(err, "Could not delete the note.");
      }
    },
    async saveFeedback() {
      this.savingFeedback = true;
      this.error = "";
      try {
        this.apply((await api.put(this.url("/feedback"), { rating: this.fb.rating, comment: this.fb.comment })).data);
        this.$toasted && this.$toasted.success("Thank you for your feedback").goAway(2500);
      } catch (err) {
        this.fail(err, "Could not save the feedback.");
      } finally {
        this.savingFeedback = false;
      }
    },
    print() {
      this.$htmlToPaper(this.printTarget);
    }
  }
};
</script>

<style scoped>
.payment-select {
  max-width: 240px;
}
.pre-wrap {
  white-space: pre-wrap;
}
.note {
  border-left: 3px solid #4caf50;
  padding: 4px 10px;
  background: #f6fbf6;
}
.note.internal {
  border-left-color: #fb8c00;
  background: #fff8ee;
}
.print-only {
  display: none;
}
@media print {
  .no-print {
    display: none !important;
  }
  .print-only {
    display: inline !important;
  }
}
</style>
