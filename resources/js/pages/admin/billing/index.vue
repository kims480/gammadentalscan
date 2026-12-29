<template>
  <div class="gds-page">
    <gds-page-header title="Billing" subtitle="Bills, payments and what is still owed" icon="mdi-cash-multiple">
      <template #primary>
        <v-btn outlined color="primary" :loading="loading" @click="load"><v-icon left>mdi-refresh</v-icon>Refresh</v-btn>
      </template>
    </gds-page-header>

    <div v-if="loadError" class="gds-card pa-4">
      <gds-error-state title="Could not load billing" :message="loadError" retry-text="Retry" @retry="load" />
    </div>

    <template v-else>
      <v-row dense class="mb-1">
        <v-col v-for="k in kpis" :key="k.label" cols="6" md="3">
          <div class="gds-card pa-4 bill-kpi">
            <div class="d-flex align-center mb-1">
              <v-icon :color="k.color" class="mr-2">{{ k.icon }}</v-icon>
              <span class="gds-caption">{{ k.label }}</span>
            </div>
            <div class="bill-kpi__value">{{ money(k.value) }}</div>
            <div class="gds-caption">{{ k.hint }}</div>
          </div>
        </v-col>
      </v-row>

      <v-row dense class="mb-3">
        <v-col v-for="chart in charts" :key="chart.title" cols="12" md="6">
          <div class="gds-card pa-4 fill-height">
            <div class="gds-h3 mb-3">{{ chart.title }}</div>
            <div v-if="!chart.rows.length" class="gds-caption">{{ chart.empty }}</div>
            <div v-for="r in chart.rows" :key="r.name" class="bill-bar">
              <span class="bill-bar__name" :title="r.name">{{ r.name }}</span>
              <span class="bill-bar__track"><span :style="{ width: r.percent + '%' }"></span></span>
              <span class="bill-bar__value">{{ money(r.amount) }}</span>
            </div>
          </div>
        </v-col>
      </v-row>

      <div class="gds-card pa-4">
        <v-tabs v-model="tab" class="mb-3" height="40">
          <v-tab>Payment history ({{ bills.length }})</v-tab>
          <v-tab>Not billed yet ({{ unbilled.length }})</v-tab>
        </v-tabs>

        <div class="d-flex flex-wrap align-center bill-filters mb-3">
          <v-text-field v-model="search" prepend-inner-icon="mdi-magnify" label="Search patient, request or doctor" dense outlined hide-details clearable class="bill-search"></v-text-field>
          <v-select v-if="tab === 0" v-model="category" :items="categoryNames" label="Category" dense outlined hide-details clearable class="bill-select"></v-select>
          <v-text-field v-model="from" type="date" label="From" dense outlined hide-details class="bill-date" @change="load"></v-text-field>
          <v-text-field v-model="to" type="date" label="To" dense outlined hide-details class="bill-date" @change="load"></v-text-field>
        </div>

        <v-chip-group v-if="tab === 0" v-model="status" mandatory active-class="primary--text" class="mb-1">
          <v-chip v-for="s in statusFilters" :key="s.value" :value="s.value" filter outlined>{{ s.text }}</v-chip>
        </v-chip-group>

        <v-data-table
          v-if="tab === 0"
          :headers="headers"
          :items="shownBills"
          :loading="loading"
          :items-per-page="15"
          sort-by="date"
          sort-desc
          no-data-text="No bills yet. A request becomes a bill when its price is saved."
          @click:row="(item) => open(item.id)"
        >
          <template v-slot:item.patient="{ item }">
            <b>{{ item.patient || "—" }}</b>
            <div class="gds-caption">{{ item.patient_code }} · {{ item.invoice_no }} · {{ item.rq_num }}<span v-if="item.insurer"> · {{ item.insurer }}</span></div>
          </template>
          <template v-slot:item.categories="{ item }"><span class="gds-caption">{{ item.categories.join(", ") }}</span></template>
          <template v-slot:item.date="{ item }"><span class="text-no-wrap">{{ item.date }}</span></template>
          <template v-slot:item.total="{ item }"><span class="text-no-wrap">{{ money(item.total) }}</span></template>
          <template v-slot:item.paid="{ item }"><span class="text-no-wrap">{{ money(item.paid) }}</span></template>
          <template v-slot:item.balance="{ item }"><b class="text-no-wrap" :class="{ 'red--text text--darken-2': item.balance > 0 }">{{ money(item.balance) }}</b></template>
          <template v-slot:item.status="{ item }">
            <v-chip small :color="look[item.status].color" :text-color="look[item.status].text">{{ look[item.status].label }}</v-chip>
          </template>
        </v-data-table>

        <v-data-table v-else :headers="unbilledHeaders" :items="shownUnbilled" :loading="loading" :items-per-page="15" no-data-text="Every request has a bill.">
          <template v-slot:item.actions="{ item }">
            <v-btn small depressed color="primary" :loading="creating === item.id" @click="createBill(item)">Create bill</v-btn>
          </template>
        </v-data-table>
      </div>
    </template>

    <v-dialog v-model="dialog" max-width="1100" scrollable>
      <v-card v-if="bill">
        <v-card-title class="d-flex align-center py-3">
          <div>
            <div class="gds-h2">{{ bill.invoice_no }}</div>
            <div class="gds-caption">{{ bill.rq_num }} · {{ bill.patient }} · {{ bill.patient_code }} · {{ bill.date }}</div>
          </div>
          <v-spacer></v-spacer>
          <v-chip v-if="bill.claimed" small color="blue lighten-5" class="mr-2">On a claim</v-chip>
          <v-chip small :color="look[bill.status].color" :text-color="look[bill.status].text">{{ look[bill.status].label }}</v-chip>
          <v-btn icon aria-label="Close" class="ml-2" @click="dialog = false"><v-icon>mdi-close</v-icon></v-btn>
        </v-card-title>

        <v-card-text>
          <v-row dense>
            <!-- who pays, and the discount -->
            <v-col cols="12" md="5">
              <div class="bill-box">
                <v-btn-toggle v-model="terms.mode" mandatory dense color="primary" class="bill-mode mb-3" :disabled="bill.claimed">
                  <v-btn value="cash" small><v-icon left small>mdi-cash</v-icon>Direct cash</v-btn>
                  <v-btn value="insurance" small><v-icon left small>mdi-shield-plus-outline</v-icon>Medical insurance</v-btn>
                </v-btn-toggle>
                <v-row dense>
                  <template v-if="terms.mode === 'insurance'">
                    <v-col cols="12">
                      <v-select v-model="terms.insurer_id" :items="bill.insurers" item-text="name" item-value="id" label="Insurance company" dense outlined hide-details :disabled="bill.claimed" no-data-text="Add companies under Billing > Insurance"></v-select>
                    </v-col>
                    <v-col v-for="f in cardFields" :key="f.key" cols="6">
                      <v-text-field v-model="terms[f.key]" :label="f.label" dense outlined hide-details :disabled="bill.claimed"></v-text-field>
                    </v-col>
                  </template>
                  <v-col cols="6"><v-text-field v-model="terms.id_card" label="ID card no." dense outlined hide-details :disabled="bill.claimed"></v-text-field></v-col>
                  <v-col cols="6"><v-text-field v-model="terms.nationality" label="Nationality" dense outlined hide-details :disabled="bill.claimed"></v-text-field></v-col>
                  <v-col cols="12" class="py-0"></v-col>
                  <v-col cols="4">
                    <v-text-field v-model="terms.discount_percent" type="number" min="0" max="100" label="Discount" suffix="%" dense outlined hide-details :disabled="bill.claimed || !bill.can_discount"></v-text-field>
                  </v-col>
                  <v-col cols="8"><v-text-field v-model="terms.discount_reason" label="Reason for discount" dense outlined hide-details :disabled="bill.claimed || !bill.can_discount"></v-text-field></v-col>
                </v-row>
                <v-alert v-if="termsError" type="error" dense text class="mt-2 mb-0">{{ termsError }}</v-alert>
                <v-btn depressed color="primary" small class="mt-3" :loading="saving" :disabled="bill.claimed || (terms.mode === 'insurance' && !terms.insurer_id)" @click="saveTerms">
                  <v-icon left small>mdi-calculator-variant-outline</v-icon>Apply to invoice
                </v-btn>
              </div>
            </v-col>

            <!-- amounts and money received -->
            <v-col cols="12" md="7">
              <table class="bill-table">
                <tr class="bill-table__head"><td>Service</td><td>Price</td><td>Discount</td><td>Amount</td></tr>
                <tr v-for="(l, i) in bill.figures.lines" :key="i">
                  <td>{{ l.label }}<span v-if="l.qty > 1"> × {{ l.qty }}</span><div v-if="(l.includes || []).length" class="gds-caption">{{ l.includes.join(" + ") }}</div></td><td>{{ money(l.gross) }}</td><td>{{ l.discount ? money(l.discount) : "—" }}</td><td>{{ money(l.amount) }}</td>
                </tr>
              </table>
              <div class="bill-sums">
                <div v-if="bill.offer"><span>Offer: {{ bill.offer.title }}</span><b>- {{ money(bill.figures.offer_discount) }}</b></div>
                <div v-if="bill.figures.tax"><span>VAT</span><b>{{ money(bill.figures.tax) }}</b></div>
                <div class="is-sum"><span>Total</span><b>{{ money(bill.total) }}</b></div>
                <div v-if="bill.mode === 'insurance'"><span>Billed to {{ bill.insurer }}</span><b>{{ money(bill.company_total) }}</b></div>
                <div><span>Patient pays</span><b>{{ money(bill.patient_total) }}</b></div>
                <div><span>Paid</span><b>{{ money(bill.paid) }}</b></div>
                <div class="is-sum"><span>Balance due</span><b :class="{ 'red--text text--darken-2': bill.balance > 0 }">{{ money(bill.balance) }}</b></div>
              </div>

              <div v-for="p in bill.payments" :key="p.id" class="bill-pay" :class="{ 'is-void': p.voided }">
                <div class="flex-grow-1">
                  <b>{{ money(p.amount) }}</b> · {{ methodName(p.method) }}
                  <span class="gds-caption">
                    · {{ p.paid_on }}<span v-if="p.by"> · {{ p.by }}</span><span v-if="p.note"> · {{ p.note }}</span>
                    <span v-if="p.voided"> · voided<span v-if="p.voided_by"> by {{ p.voided_by }}</span></span>
                  </span>
                </div>
                <v-btn v-if="canVoid && !p.voided" x-small text color="error" @click="voidPayment(p)">Void</v-btn>
              </div>

              <v-form v-if="bill.balance > 0" class="mt-2" @submit.prevent="pay">
                <v-row dense align="center">
                  <v-col cols="6" sm="3"><v-text-field v-model="form.amount" type="number" min="0" step="any" label="Amount" dense outlined hide-details></v-text-field></v-col>
                  <v-col cols="6" sm="3"><v-select v-model="form.method" :items="methods" label="Method" dense outlined hide-details></v-select></v-col>
                  <v-col cols="6" sm="3"><v-text-field v-model="form.note" label="Note" maxlength="255" dense outlined hide-details></v-text-field></v-col>
                  <v-col cols="6" sm="3">
                    <v-btn type="submit" depressed color="primary" block :loading="paying" :disabled="!(Number(form.amount) > 0)">Record payment</v-btn>
                  </v-col>
                </v-row>
                <v-alert v-if="payError" type="error" dense text class="mt-2 mb-0">{{ payError }}</v-alert>
              </v-form>
            </v-col>
          </v-row>
        </v-card-text>

        <v-card-actions class="px-6 pb-4">
          <v-btn text color="primary" :to="{ name: 'request-view', params: { id: bill.id } }"><v-icon left>mdi-open-in-new</v-icon>Open request</v-btn>
          <v-spacer></v-spacer>
          <v-btn outlined color="primary" @click="print"><v-icon left>mdi-printer</v-icon>Print invoice</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script>
import api from "@/services/ServicesConst";
import { errorText, toast, confirmThen } from "@/pages/admin/content/helpers";
import { printInvoice } from "./invoice";

const METHODS = { cash: "Cash", card: "Card", transfer: "Bank transfer", wallet: "Mobile wallet" };
const CARD_FIELDS = [["policy_no", "Policy no."], ["certificate_no", "Certificate / member no."], ["class_name", "Class"], ["employee_no", "Employee no."], ["approval_no", "Approval no."]];
const blank = () => ({ amount: "", method: "cash", paid_on: "", note: "" });

export default {
  name: "Billing",
  data: () => ({
    loading: true, loadError: "", currency: "EGP", canVoid: false,
    bills: [], unbilled: [], stats: { counts: {} }, categories: [], byMethod: [],
    tab: 0, search: "", status: "all", category: null, from: "", to: "",
    dialog: false, bill: null, form: blank(), paying: false, payError: "", creating: null,
    terms: {}, saving: false, termsError: "",
    cardFields: CARD_FIELDS.map(([key, label]) => ({ key, label })),
    methods: Object.keys(METHODS).map((value) => ({ value, text: METHODS[value] })),
    look: {
      unpaid: { label: "Unpaid", color: "red lighten-5", text: "red darken-3" },
      partial: { label: "Partly paid", color: "amber lighten-4", text: "brown darken-3" },
      paid: { label: "Paid", color: "green lighten-5", text: "green darken-4" },
      cancelled: { label: "Cancelled", color: "grey lighten-3", text: "grey darken-2" },
    },
    headers: [
      { text: "Patient", value: "patient" }, { text: "Date", value: "date" }, { text: "Category", value: "categories", sortable: false },
      { text: "Total", value: "total", align: "end" }, { text: "Paid", value: "paid", align: "end" },
      { text: "Patient balance", value: "balance", align: "end" }, { text: "Status", value: "status" },
    ],
    unbilledHeaders: [
      { text: "Request", value: "rq_num" }, { text: "Patient", value: "patient" }, { text: "Doctor", value: "doctor" },
      { text: "Date", value: "date" }, { text: "", value: "actions", sortable: false, align: "end" },
    ],
  }),
  computed: {
    kpis() {
      const s = this.stats;
      const c = s.counts || {};
      return [
        { label: "Billed", value: s.billed, hint: this.money(s.insurance) + " to insurers, " + this.money(s.discounts) + " discounts", icon: "mdi-file-document-outline", color: "primary" },
        { label: "Collected", value: s.collected, hint: "on the bills listed", icon: "mdi-cash-check", color: "green darken-2" },
        { label: "Patients owe", value: s.outstanding, hint: (c.unpaid || 0) + " unpaid, " + (c.partial || 0) + " partly paid", icon: "mdi-clock-alert-outline", color: "orange darken-3" },
        { label: "Taken today", value: s.today, hint: this.money(s.month) + " this month", icon: "mdi-calendar-today", color: "blue darken-2" },
      ];
    },
    charts() {
      const bars = (rows) => {
        const max = Math.max(...rows.map((r) => r.amount), 0);
        return rows.map((r) => Object.assign({}, r, { percent: max ? Math.max(2, Math.round((r.amount / max) * 100)) : 0 }));
      };
      return [
        { title: "Billed by category (before offers)", rows: bars(this.categories), empty: "Nothing billed yet." },
        { title: "Collected by payment method", rows: bars(this.byMethod.map((m) => ({ name: this.methodName(m.name), amount: m.amount }))), empty: "No payment recorded yet." },
      ];
    },
    categoryNames() {
      return this.categories.map((c) => c.name);
    },
    statusFilters() {
      return [{ value: "all", text: "All" }, { value: "unpaid", text: "Unpaid" }, { value: "partial", text: "Partly paid" }, { value: "paid", text: "Paid" }, { value: "cancelled", text: "Cancelled" }];
    },
    shownBills() {
      return this.bills.filter((b) => (this.status === "all" || b.status === this.status) && (!this.category || b.categories.includes(this.category)) && this.matches(b));
    },
    shownUnbilled() {
      return this.unbilled.filter(this.matches);
    },
  },
  watch: {
    "$route.query.request"(id) {
      if (id) this.open(id);
    },
  },
  created() {
    this.load().then(() => {
      if (this.$route.query.request) this.open(this.$route.query.request);
    });
  },
  methods: {
    money(value) {
      return Number(value || 0).toLocaleString("en", { maximumFractionDigits: 3 }) + " " + this.currency;
    },
    methodName(m) {
      return METHODS[m] || m;
    },
    matches(b) {
      const q = (this.search || "").trim().toLowerCase();
      return !q || [b.patient, b.patient_code, b.rq_num, b.doctor, b.phone].some((v) => String(v || "").toLowerCase().includes(q));
    },
    load() {
      this.loading = true;
      this.loadError = "";
      const params = {};
      if (this.from) params.from = this.from;
      if (this.to) params.to = this.to;
      return api.myApiClient
        .get("billing", { params })
        .then((r) => {
          const d = r.data;
          this.currency = d.currency;
          this.canVoid = d.can_void;
          this.bills = d.bills;
          this.unbilled = d.unbilled;
          this.stats = d.stats;
          this.categories = d.categories;
          this.byMethod = d.methods;
        })
        .catch((e) => (this.loadError = errorText(e)))
        .finally(() => (this.loading = false));
    },
    show(bill) {
      this.bill = bill;
      this.terms = Object.assign({}, bill.terms);
      this.form = Object.assign(blank(), { amount: bill.balance || "" });
      this.payError = "";
      this.termsError = "";
      this.dialog = true;
    },
    open(id) {
      api.myApiClient
        .get("billing/" + id)
        .then((r) => this.show(r.data.bill))
        .catch((e) => toast(this, errorText(e), true));
    },
    saveTerms() {
      this.saving = true;
      this.termsError = "";
      api.myApiClient
        .put("billing/" + this.bill.id + "/terms", Object.assign({}, this.terms, { discount_percent: Number(this.terms.discount_percent) || 0 }))
        .then((r) => {
          toast(this, "Invoice updated.");
          this.show(r.data.bill);
          this.load();
        })
        .catch((e) => (this.termsError = errorText(e)))
        .finally(() => (this.saving = false));
    },
    pay() {
      if (this.paying) return;
      this.paying = true;
      this.payError = "";
      const data = Object.assign({}, this.form);
      if (!data.paid_on) delete data.paid_on;
      api.myApiClient
        .post("billing/" + this.bill.id + "/payments", data)
        .then((r) => {
          toast(this, "Payment recorded.");
          this.show(r.data.bill);
          this.load();
        })
        .catch((e) => (this.payError = errorText(e)))
        .finally(() => (this.paying = false));
    },
    voidPayment(p) {
      this.dialog = false;
      const id = this.bill.id;
      confirmThen(this, "Void this payment?", this.money(p.amount) + " will no longer count as paid.", () =>
        api.myApiClient.delete("billing/payments/" + p.id).then((r) => {
          this.show(r.data.bill);
          this.load();
        })
      ).then(() => (this.dialog || this.open(id)));
    },
    createBill(item) {
      this.creating = item.id;
      api.myApiClient
        .post("pricing/requests/" + item.id)
        .then(() => this.load())
        .then(() => {
          this.tab = 0;
          this.open(item.id);
        })
        .catch((e) => toast(this, errorText(e), true))
        .finally(() => (this.creating = null));
    },
    print() {
      if (!printInvoice(this.bill)) toast(this, "Allow pop-ups to print.", true);
    },
  },
};
</script>

<style lang="scss" scoped>
.bill-kpi__value {
  font-size: 1.5rem;
  font-weight: 700;
  line-height: 1.3;
  word-break: break-word;
}
.bill-bar {
  display: grid;
  grid-template-columns: minmax(90px, 38%) 1fr auto;
  align-items: center;
  gap: 10px;
  margin-bottom: 8px;
  font-size: 0.8125rem;
}
.bill-bar__name {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.bill-bar__track {
  height: 8px;
  border-radius: 8px;
  background: #eef3ef;
  overflow: hidden;
  span {
    display: block;
    height: 100%;
    border-radius: 8px;
    background: var(--gds-accent);
  }
}
.bill-filters {
  gap: 8px;
}
.bill-search {
  flex: 1 1 260px;
}
.bill-select {
  flex: 0 1 220px;
}
.bill-date {
  flex: 0 1 170px;
}
.bill-box {
  border: 1px solid var(--gds-line);
  border-radius: 12px;
  padding: 12px;
}
.bill-mode {
  display: flex;
  .v-btn {
    flex: 1 1 0;
  }
}
.bill-table__head td {
  color: var(--gds-muted);
  font-size: 0.75rem;
}
.bill-sums {
  margin: 6px 0 10px;
  > div {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 1px 0;
  }
  .is-sum {
    font-size: 1rem;
    border-top: 1px solid var(--gds-line);
  }
}
.bill-table {
  width: 100%;
  border-collapse: collapse;
  td {
    padding: 6px 0;
    border-bottom: 1px solid var(--gds-line);
  }
  td {
    border-width: 0 0 1px !important;
  }
  td + td {
    text-align: end;
    white-space: nowrap;
    padding-inline-start: 10px;
  }
}
.bill-pay {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 4px 10px;
  border: 1px solid var(--gds-line);
  border-radius: 12px;
  margin-bottom: 4px;
  &.is-void {
    opacity: 0.55;
    text-decoration: line-through;
  }
}
</style>
