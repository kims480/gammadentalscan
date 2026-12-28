<template>
  <div class="gds-page">
    <gds-page-header title="Insurance companies" subtitle="Contracts, claims and what each company owes" icon="mdi-shield-plus-outline">
      <template v-if="canManage" #primary>
        <v-btn color="primary" depressed @click="edit(null)"><v-icon left>mdi-plus</v-icon>Add company</v-btn>
      </template>
      <template #actions>
        <v-btn outlined :loading="loading" @click="load"><v-icon left>mdi-refresh</v-icon>Refresh</v-btn>
      </template>
    </gds-page-header>

    <gds-split>
      <template #list>
        <gds-data-list
          :headers="headers"
          :items="insurers"
          :loading="loading"
          :error="error"
          :search.sync="search"
          search-placeholder="Search company"
          :items-per-page="15"
          :item-class="rowClass"
          empty-title="No insurance companies yet"
          empty-text="Add a company with its discount and patient share."
          empty-icon="mdi-shield-plus-outline"
          @retry="load"
          @row-click="pick"
        >
          <template #item.name="{ item }">
            <b>{{ item.name }}</b>
            <v-chip v-if="!item.active" x-small class="ml-2">Inactive</v-chip>
          </template>
          <template #item.terms="{ item }"><span class="gds-caption">{{ termsText(item) }}</span></template>
          <template #item.unclaimed="{ item }">{{ money(item.figures.unclaimed) }}</template>
          <template #item.outstanding="{ item }"><b>{{ money(item.figures.outstanding) }}</b></template>
        </gds-data-list>
      </template>

      <template #detail>
        <section class="gds-card pa-4 ins-detail">
          <div v-if="!company" class="gds-caption text-center pa-6">Select a company above to manage its bills.</div>
          <template v-else>
            <div class="d-flex flex-wrap align-center ins-head">
              <div class="flex-grow-1">
                <div class="gds-h2">{{ company.name }}</div>
                <div class="gds-caption">{{ termsText(company) }}</div>
              </div>
              <v-btn v-if="canManage" small outlined color="primary" @click="edit(company)"><v-icon left small>mdi-pencil-outline</v-icon>Edit contract</v-btn>
            </div>

            <div class="ins-stats">
              <div v-for="s in stats" :key="s.label" class="ins-stat"><div class="ins-stat__v">{{ money(s.value) }}</div><div class="gds-caption">{{ s.label }}</div></div>
            </div>

            <v-tabs v-model="tab" height="36" class="mb-2">
              <v-tab>Invoices to claim ({{ unclaimed.length }})</v-tab>
              <v-tab>Claims ({{ claims.length }})</v-tab>
            </v-tabs>

            <template v-if="tab === 0">
              <v-data-table v-model="selected" show-select item-key="bill_id" dense :headers="billHeaders" :items="unclaimed" :items-per-page="10" no-data-text="Nothing waiting. Insured invoices appear here.">
                <template v-slot:item.gross="{ item }">{{ money(item.gross) }}</template>
                <template v-slot:item.patient_share="{ item }">{{ money(item.patient_share) }}</template>
                <template v-slot:item.amount="{ item }"><b>{{ money(item.amount) }}</b></template>
              </v-data-table>
              <v-btn depressed color="primary" small class="mt-2" :disabled="!selected.length" :loading="busy" @click="createClaim">
                <v-icon left small>mdi-file-send-outline</v-icon>Create claim for {{ selected.length }} ({{ money(selectedTotal) }})
              </v-btn>
            </template>

            <v-data-table v-else dense :headers="claimHeaders" :items="claims" :items-per-page="10" no-data-text="No claims yet." @click:row="(c) => openClaim(c.id)">
              <template v-slot:item.total="{ item }">{{ money(item.total) }}</template>
              <template v-slot:item.paid="{ item }">{{ money(item.paid) }}</template>
              <template v-slot:item.balance="{ item }"><b>{{ money(item.balance) }}</b></template>
              <template v-slot:item.status="{ item }"><v-chip x-small label :color="look[item.status].color">{{ look[item.status].label }}</v-chip></template>
            </v-data-table>
          </template>
        </section>
      </template>
    </gds-split>

    <!-- company and contract -->
    <v-dialog v-model="formOpen" max-width="820">
      <v-card>
        <v-card-title class="gds-h2">{{ form.id ? "Edit company" : "Add company" }}</v-card-title>
        <v-card-text>
          <v-row dense>
            <v-col cols="12" sm="6"><v-text-field v-model="form.name" label="Company name *" dense outlined hide-details="auto"></v-text-field></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.name_ar" label="Arabic name" dense outlined hide-details dir="auto"></v-text-field></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.phone" label="Phone" dense outlined hide-details></v-text-field></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.email" label="Email" dense outlined hide-details="auto"></v-text-field></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model="form.vatin" label="VATIN" dense outlined hide-details></v-text-field></v-col>
            <v-col cols="12" sm="8"><v-text-field v-model="form.address" label="Address" dense outlined hide-details></v-text-field></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model="form.credit_days" type="number" min="0" label="Pays within (days)" dense outlined hide-details></v-text-field></v-col>

            <v-col cols="12" class="gds-h3 pt-3">Contract</v-col>
            <v-col cols="12" sm="4"><v-text-field v-model="form.discount_percent" type="number" min="0" max="100" label="Discount on our prices" suffix="%" dense outlined hide-details="auto"></v-text-field></v-col>
            <v-col cols="12" sm="4"><v-select v-model="form.patient_type" :items="shareTypes" label="Patient pays" dense outlined hide-details></v-select></v-col>
            <v-col v-if="form.patient_type !== 'none'" cols="6" sm="2">
              <v-text-field v-model="form.patient_value" type="number" min="0" :label="form.patient_type === 'percent' ? 'Share' : 'Amount'" :suffix="form.patient_type === 'percent' ? '%' : currency" dense outlined hide-details="auto"></v-text-field>
            </v-col>
            <v-col v-if="form.patient_type === 'percent'" cols="6" sm="2"><v-text-field v-model="form.patient_max" type="number" min="0" label="At most" dense outlined hide-details></v-text-field></v-col>
            <v-col cols="12" sm="9"><v-select v-model="form.excluded_categories" :items="categories" multiple chips small-chips deletable-chips label="Not covered (patient pays these in full)" dense outlined hide-details></v-select></v-col>
            <v-col cols="12" sm="3"><v-switch v-model="form.active" label="Active" hide-details inset class="mt-1"></v-switch></v-col>
          </v-row>
          <v-alert v-if="formError" type="error" dense text class="mt-3 mb-0">{{ formError }}</v-alert>
          <div v-if="form.id" class="gds-caption mt-2">Invoices already issued keep the terms they were made with.</div>
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-spacer></v-spacer>
          <v-btn text @click="formOpen = false">Cancel</v-btn>
          <v-btn depressed color="primary" :loading="busy" :disabled="!form.name" @click="save">Save company</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- one claim -->
    <v-dialog v-model="claimOpen" max-width="860" scrollable>
      <v-card v-if="claim">
        <v-card-title class="d-flex align-center py-3">
          <div>
            <div class="gds-h2">{{ claim.claim.claim_no }}</div>
            <div class="gds-caption">{{ claim.company.name }} · {{ claim.claim.count }} invoices<span v-if="claim.claim.submitted_on"> · sent {{ claim.claim.submitted_on }}</span></div>
          </div>
          <v-spacer></v-spacer>
          <v-chip small :color="look[claim.claim.status].color">{{ look[claim.claim.status].label }}</v-chip>
          <v-btn icon aria-label="Close" class="ml-2" @click="claimOpen = false"><v-icon>mdi-close</v-icon></v-btn>
        </v-card-title>
        <v-card-text>
          <v-data-table dense :headers="billHeaders" :items="claim.items" :items-per-page="-1" hide-default-footer>
            <template v-slot:item.gross="{ item }">{{ money(item.gross) }}</template>
            <template v-slot:item.patient_share="{ item }">{{ money(item.patient_share) }}</template>
            <template v-slot:item.amount="{ item }"><b>{{ money(item.amount) }}</b></template>
          </v-data-table>

          <div class="ins-stats mt-3">
            <div class="ins-stat"><div class="ins-stat__v">{{ money(claim.claim.total) }}</div><div class="gds-caption">Claimed</div></div>
            <div class="ins-stat"><div class="ins-stat__v">{{ money(claim.claim.paid) }}</div><div class="gds-caption">Received</div></div>
            <div class="ins-stat"><div class="ins-stat__v">{{ money(claim.claim.rejected) }}</div><div class="gds-caption">Rejected</div></div>
            <div class="ins-stat"><div class="ins-stat__v">{{ money(claim.claim.balance) }}</div><div class="gds-caption">Still owed</div></div>
          </div>

          <div v-for="p in claim.payments" :key="p.id" class="ins-pay">
            <span class="flex-grow-1"><b>{{ money(p.amount) }}</b> · {{ String(p.paid_on).slice(0, 10) }}<span v-if="p.reference"> · {{ p.reference }}</span></span>
            <v-btn v-if="claim.can_void" x-small text color="error" @click="voidReceipt(p)">Void</v-btn>
          </div>

          <template v-if="claim.claim.status !== 'draft'">
            <v-row v-if="claim.claim.balance > 0" dense align="center" class="mt-1">
              <v-col cols="6" sm="3"><v-text-field v-model="receipt.amount" type="number" min="0" label="Amount received" dense outlined hide-details></v-text-field></v-col>
              <v-col cols="6" sm="3"><v-text-field v-model="receipt.paid_on" type="date" label="Date" dense outlined hide-details></v-text-field></v-col>
              <v-col cols="6" sm="3"><v-text-field v-model="receipt.reference" label="Reference" dense outlined hide-details></v-text-field></v-col>
              <v-col cols="6" sm="3"><v-btn depressed color="primary" block :loading="busy" :disabled="!(Number(receipt.amount) > 0)" @click="receive">Record receipt</v-btn></v-col>
            </v-row>
            <v-row dense align="center" class="mt-1">
              <v-col cols="6" sm="3"><v-text-field v-model="rejected" type="number" min="0" label="Rejected by company" dense outlined hide-details></v-text-field></v-col>
              <v-col cols="6" sm="3"><v-btn outlined color="primary" block :loading="busy" @click="update({ rejected_amount: Number(rejected) || 0 })">Save rejection</v-btn></v-col>
            </v-row>
          </template>
          <v-alert v-if="claimError" type="error" dense text class="mt-3 mb-0">{{ claimError }}</v-alert>
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-btn v-if="claim.claim.status === 'draft'" text color="error" :loading="busy" @click="removeClaim">Remove draft</v-btn>
          <v-spacer></v-spacer>
          <v-btn outlined color="primary" @click="print"><v-icon left>mdi-printer</v-icon>Print claim</v-btn>
          <v-btn v-if="claim.claim.status === 'draft'" depressed color="primary" :loading="busy" @click="update({ submit: true })"><v-icon left>mdi-send-outline</v-icon>Mark as sent</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script>
import api from "@/services/ServicesConst";
import GdsSplit from "@/components/ui/GdsSplit.vue";
import { errorText, toast } from "@/pages/admin/content/helpers";
import { printClaim } from "./invoice";

const blank = () => ({
  id: null, name: "", name_ar: "", phone: "", email: "", vatin: "", address: "", credit_days: 30,
  discount_percent: 0, patient_type: "none", patient_value: 0, patient_max: null, excluded_categories: [], active: true,
});

export default {
  name: "Insurance",
  components: { GdsSplit },
  data: () => ({
    loading: true, error: null, search: "", insurers: [], categories: [], currency: "EGP", canManage: false,
    pickedId: null, detail: null, tab: 0, selected: [], busy: false,
    formOpen: false, form: blank(), formError: "",
    claimOpen: false, claim: null, claimError: "", receipt: { amount: "", paid_on: "", reference: "" }, rejected: 0,
    shareTypes: [{ value: "none", text: "Nothing (company pays all)" }, { value: "percent", text: "A percentage" }, { value: "fixed", text: "A fixed amount" }],
    look: {
      draft: { label: "Draft", color: "grey lighten-3" }, submitted: { label: "Sent", color: "blue lighten-4" },
      partial: { label: "Partly paid", color: "amber lighten-4" }, settled: { label: "Settled", color: "green lighten-4" },
    },
    headers: [
      { text: "Company", value: "name", mobile: "title" }, { text: "Contract", value: "terms", sortable: false, mobile: "meta" },
      { text: "To claim", value: "unclaimed", align: "end", sortable: false, mobile: "meta" }, { text: "Owes us", value: "outstanding", align: "end", sortable: false, mobile: "chip" },
    ],
    billHeaders: [
      { text: "Invoice", value: "invoice_no" }, { text: "Request", value: "rq_num" }, { text: "Date", value: "date" }, { text: "Patient", value: "patient" }, { text: "Policy", value: "policy_no" },
      { text: "Gross", value: "gross", align: "end" }, { text: "Patient share", value: "patient_share", align: "end" }, { text: "Claim", value: "amount", align: "end" },
    ],
    claimHeaders: [
      { text: "Claim", value: "claim_no" }, { text: "Created", value: "created" }, { text: "Invoices", value: "count", align: "end" },
      { text: "Claimed", value: "total", align: "end" }, { text: "Received", value: "paid", align: "end" }, { text: "Owed", value: "balance", align: "end" }, { text: "Status", value: "status" },
    ],
  }),
  computed: {
    company() {
      return this.insurers.find((i) => i.id === this.pickedId) || null;
    },
    unclaimed() {
      return (this.detail && this.detail.unclaimed) || [];
    },
    claims() {
      return (this.detail && this.detail.claims) || [];
    },
    selectedTotal() {
      return this.selected.reduce((s, i) => s + i.amount, 0);
    },
    stats() {
      const f = (this.detail && this.detail.figures) || {};
      return [
        { label: "Not yet sent", value: f.unclaimed }, { label: "Claimed", value: f.claimed }, { label: "Received", value: f.received },
        { label: "Rejected", value: f.rejected }, { label: "Owes us", value: f.outstanding },
      ];
    },
  },
  created() {
    this.load();
  },
  methods: {
    money(value) {
      return Number(value || 0).toLocaleString("en", { maximumFractionDigits: 3 }) + " " + this.currency;
    },
    termsText(c) {
      const parts = [Number(c.discount_percent) + "% discount"];
      if (c.patient_type === "percent") parts.push("patient pays " + Number(c.patient_value) + "%" + (c.patient_max ? " up to " + this.money(c.patient_max) : ""));
      else if (c.patient_type === "fixed") parts.push("patient pays " + this.money(c.patient_value));
      else parts.push("company pays all");
      if ((c.excluded_categories || []).length) parts.push("not covered: " + c.excluded_categories.join(", "));
      return parts.join(" · ");
    },
    load() {
      this.loading = true;
      this.error = null;
      return api.myApiClient
        .get("insurance")
        .then((r) => {
          this.insurers = r.data.insurers;
          this.categories = r.data.categories;
          this.currency = r.data.currency;
          this.canManage = r.data.can_manage;
          if (!this.company && this.insurers.length) this.pickedId = this.insurers[0].id;
          if (this.pickedId) this.loadCompany();
        })
        .catch((e) => (this.error = e))
        .finally(() => (this.loading = false));
    },
    loadCompany() {
      const asked = this.pickedId;
      api.myApiClient
        .get("insurance/" + asked)
        .then((r) => {
          if (asked !== this.pickedId) return;
          this.detail = r.data;
          this.selected = [];
        })
        .catch((e) => toast(this, errorText(e), true));
    },
    rowClass(item) {
      return item.id === this.pickedId ? "is-picked" : "";
    },
    pick(item) {
      this.pickedId = item.id;
      this.detail = null;
      this.loadCompany();
      // on phones there is no lower half: open the contract
      if (!this.$vuetify.breakpoint.mdAndUp && this.canManage) this.edit(item);
    },
    edit(item) {
      this.form = Object.assign(blank(), item || {});
      this.form.excluded_categories = (item && item.excluded_categories) || [];
      this.formError = "";
      this.formOpen = true;
    },
    save() {
      this.busy = true;
      this.formError = "";
      const id = this.form.id;
      const call = id ? api.myApiClient.put("insurance/" + id, this.form) : api.myApiClient.post("insurance", this.form);
      call
        .then((r) => {
          this.formOpen = false;
          this.pickedId = r.data.insurer.id;
          toast(this, "Company saved.");
          this.load();
        })
        .catch((e) => (this.formError = errorText(e)))
        .finally(() => (this.busy = false));
    },
    createClaim() {
      this.busy = true;
      api.myApiClient
        .post("insurance/" + this.pickedId + "/claims", { bill_ids: this.selected.map((i) => i.bill_id) })
        .then((r) => {
          this.tab = 1;
          this.load();
          this.openClaim(r.data.claim_id);
        })
        .catch((e) => toast(this, errorText(e), true))
        .finally(() => (this.busy = false));
    },
    showClaim(data) {
      this.claim = data;
      this.claimError = "";
      this.receipt = { amount: data.claim.balance || "", paid_on: "", reference: "" };
      this.rejected = data.claim.rejected;
      this.claimOpen = true;
    },
    openClaim(id) {
      api.myApiClient
        .get("claims/" + id)
        .then((r) => this.showClaim(r.data))
        .catch((e) => toast(this, errorText(e), true));
    },
    run(call) {
      this.busy = true;
      this.claimError = "";
      call
        .then((r) => {
          this.showClaim(r.data);
          this.load();
        })
        .catch((e) => (this.claimError = errorText(e)))
        .finally(() => (this.busy = false));
    },
    update(data) {
      this.run(api.myApiClient.put("claims/" + this.claim.claim.id, data));
    },
    receive() {
      const data = Object.assign({}, this.receipt);
      if (!data.paid_on) delete data.paid_on;
      this.run(api.myApiClient.post("claims/" + this.claim.claim.id + "/payments", data));
    },
    voidReceipt(p) {
      this.run(api.myApiClient.delete("claim-payments/" + p.id));
    },
    removeClaim() {
      this.busy = true;
      api.myApiClient
        .delete("claims/" + this.claim.claim.id)
        .then(() => {
          this.claimOpen = false;
          this.tab = 0;
          this.load();
        })
        .catch((e) => (this.claimError = errorText(e)))
        .finally(() => (this.busy = false));
    },
    print() {
      if (!printClaim(this.claim)) toast(this, "Allow pop-ups to print.", true);
    },
  },
};
</script>

<style lang="scss" scoped>
.ins-detail {
  min-height: 100%;
}
.ins-head {
  gap: 8px;
}
.ins-stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
  gap: 8px;
  margin: 10px 0;
}
.ins-stat {
  border: 1px solid var(--gds-line);
  border-radius: 12px;
  padding: 6px 12px;
  background: var(--gds-tint);
}
.ins-stat__v {
  font-size: 1.1rem;
  font-weight: 700;
}
.ins-pay {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 4px 10px;
  border: 1px solid var(--gds-line);
  border-radius: 12px;
  margin-bottom: 4px;
}
</style>
