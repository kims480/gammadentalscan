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
            <div class="gds-caption">{{ item.rq_num }}<span v-if="item.doctor"> · {{ item.doctor }}</span></div>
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

    <v-dialog v-model="dialog" max-width="640" scrollable>
      <v-card v-if="bill">
        <v-card-title class="d-flex align-center">
          <div>
            <div class="gds-h2">{{ bill.rq_num }}</div>
            <div class="gds-caption">{{ bill.patient }} · {{ bill.date }}</div>
          </div>
          <v-spacer></v-spacer>
          <v-chip small :color="look[bill.status].color" :text-color="look[bill.status].text">{{ look[bill.status].label }}</v-chip>
          <v-btn icon aria-label="Close" class="ml-2" @click="dialog = false"><v-icon>mdi-close</v-icon></v-btn>
        </v-card-title>
        <v-card-text>
          <table class="bill-table">
            <tr v-for="(l, i) in bill.lines" :key="i"><td>{{ l.label }}<span v-if="l.qty > 1"> × {{ l.qty }}</span></td><td>{{ money(l.amount) }}</td></tr>
            <tr v-if="bill.offer" class="green--text text--darken-2"><td>Offer: {{ bill.offer.title }}</td><td>- {{ money(bill.offer.amount) }}</td></tr>
            <tr class="is-sum"><td>Total</td><td>{{ money(bill.total) }}</td></tr>
            <tr><td>Paid</td><td>{{ money(bill.paid) }}</td></tr>
            <tr class="is-sum"><td>Balance due</td><td>{{ money(bill.balance) }}</td></tr>
          </table>

          <div class="gds-h3 mt-5 mb-2">Payments</div>
          <div v-if="!bill.payments.length" class="gds-caption">No payment recorded yet.</div>
          <div v-for="p in bill.payments" :key="p.id" class="bill-pay" :class="{ 'is-void': p.voided }">
            <div class="flex-grow-1">
              <b>{{ money(p.amount) }}</b> · {{ methodName(p.method) }}
              <div class="gds-caption">
                {{ p.paid_on }}<span v-if="p.by"> · {{ p.by }}</span><span v-if="p.note"> · {{ p.note }}</span>
                <span v-if="p.voided"> · voided<span v-if="p.voided_by"> by {{ p.voided_by }}</span></span>
              </div>
            </div>
            <v-btn v-if="canVoid && !p.voided" small text color="error" @click="voidPayment(p)">Void</v-btn>
          </div>

          <v-form v-if="bill.balance > 0" class="mt-4" @submit.prevent="pay">
            <div class="gds-h3 mb-2">Record a payment</div>
            <v-row dense>
              <v-col cols="6" sm="4"><v-text-field v-model="form.amount" type="number" min="0" step="any" label="Amount" :suffix="currency" dense outlined hide-details></v-text-field></v-col>
              <v-col cols="6" sm="4"><v-select v-model="form.method" :items="methods" label="Method" dense outlined hide-details></v-select></v-col>
              <v-col cols="12" sm="4"><v-text-field v-model="form.paid_on" type="date" label="Date" dense outlined hide-details></v-text-field></v-col>
              <v-col cols="12"><v-text-field v-model="form.note" label="Note (optional)" maxlength="255" dense outlined hide-details></v-text-field></v-col>
            </v-row>
            <v-alert v-if="payError" type="error" dense text class="mt-2 mb-0">{{ payError }}</v-alert>
            <v-btn type="submit" depressed color="primary" class="mt-3" :loading="paying" :disabled="!(Number(form.amount) > 0)">
              <v-icon left>mdi-cash-check</v-icon>Record payment
            </v-btn>
          </v-form>
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-btn text color="primary" :to="{ name: 'request-view', params: { id: bill.id } }"><v-icon left>mdi-open-in-new</v-icon>Open request</v-btn>
          <v-spacer></v-spacer>
          <v-btn outlined color="primary" @click="print"><v-icon left>mdi-printer-outline</v-icon>Print receipt</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script>
import api from "@/services/ServicesConst";
import { errorText, toast, confirmThen } from "@/pages/admin/content/helpers";
import { printReceipt } from "./receipt";

const METHODS = { cash: "Cash", card: "Card", transfer: "Bank transfer", wallet: "Mobile wallet", insurance: "Insurance" };
const blank = () => ({ amount: "", method: "cash", paid_on: "", note: "" });

export default {
  name: "Billing",
  data: () => ({
    loading: true, loadError: "", currency: "EGP", canVoid: false,
    bills: [], unbilled: [], stats: { counts: {} }, categories: [], byMethod: [],
    tab: 0, search: "", status: "all", category: null, from: "", to: "",
    dialog: false, bill: null, form: blank(), paying: false, payError: "", creating: null,
    methods: Object.keys(METHODS).map((value) => ({ value, text: METHODS[value] })),
    look: {
      unpaid: { label: "Unpaid", color: "red lighten-5", text: "red darken-3" },
      partial: { label: "Partly paid", color: "amber lighten-4", text: "brown darken-3" },
      paid: { label: "Paid", color: "green lighten-5", text: "green darken-4" },
      cancelled: { label: "Cancelled", color: "grey lighten-3", text: "grey darken-2" },
    },
    headers: [
      { text: "Patient", value: "patient" }, { text: "Date", value: "date" }, { text: "Category", value: "categories", sortable: false },
      { text: "Amount", value: "total", align: "end" }, { text: "Paid", value: "paid", align: "end" },
      { text: "Balance", value: "balance", align: "end" }, { text: "Status", value: "status" },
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
        { label: "Billed", value: s.billed, hint: "after " + this.money(s.discounts) + " in offers", icon: "mdi-file-document-outline", color: "primary" },
        { label: "Collected", value: s.collected, hint: "on the bills listed", icon: "mdi-cash-check", color: "green darken-2" },
        { label: "Outstanding", value: s.outstanding, hint: (c.unpaid || 0) + " unpaid, " + (c.partial || 0) + " partly paid", icon: "mdi-clock-alert-outline", color: "orange darken-3" },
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
      return !q || [b.patient, b.rq_num, b.doctor, b.phone].some((v) => String(v || "").toLowerCase().includes(q));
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
      this.form = Object.assign(blank(), { amount: bill.balance || "" });
      this.payError = "";
      this.dialog = true;
    },
    open(id) {
      api.myApiClient
        .get("billing/" + id)
        .then((r) => this.show(r.data.bill))
        .catch((e) => toast(this, errorText(e), true));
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
      if (!printReceipt(this.bill, this.money, this.methodName)) toast(this, "Allow pop-ups to print.", true);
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
    background: #2e7d50;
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
.bill-table {
  width: 100%;
  border-collapse: collapse;
  td {
    padding: 6px 0;
    border-bottom: 1px solid #edf1ee;
  }
  td:last-child {
    text-align: end;
    white-space: nowrap;
  }
  .is-sum td {
    font-weight: 700;
    font-size: 1rem;
  }
}
.bill-pay {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 8px 12px;
  border: 1px solid #e2e8e4;
  border-radius: 12px;
  margin-bottom: 6px;
  &.is-void {
    opacity: 0.55;
    text-decoration: line-through;
  }
}
</style>
