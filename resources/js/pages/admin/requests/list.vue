<template>
  <div class="gds-page gds-requests">
    <gds-page-header
      :title="isDoctor ? 'My cases' : 'Requests'"
      :subtitle="subtitle"
      icon="mdi-clipboard-text-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: isDoctor ? 'My cases' : 'Requests' }]"
    >
      <template #primary>
        <v-btn color="primary" depressed class="gds-btn44" :to="{ name: newRoute }">
          <v-icon left>mdi-file-plus-outline</v-icon>New request
        </v-btn>
      </template>
      <template #actions>
        <v-btn outlined class="gds-btn44" :loading="loading" @click="load">
          <v-icon left>mdi-refresh</v-icon>Refresh
        </v-btn>
        <v-btn v-if="!isDoctor" outlined class="gds-btn44" :to="{ name: 'request-print' }">
          <v-icon left>mdi-printer</v-icon>Print forms
        </v-btn>
      </template>
    </gds-page-header>

    <gds-data-list
      :headers="headers"
      :items="visible"
      :loading="loading"
      :error="error"
      :search.sync="search"
      :custom-filter="matches"
      search-placeholder="Search by request no., patient name or ID, or doctor"
      :empty-title="isDoctor ? 'No cases yet' : 'No requests yet'"
      empty-text="New requests will appear here."
      empty-icon="mdi-clipboard-text-outline"
      :options.sync="options"
      :items-per-page="10"
      @retry="load"
      @row-click="view"
    >
      <template #filters>
        <v-chip-group
          v-model="statusFilter"
          mandatory
          show-arrows
          active-class="primary--text"
          class="gds-rq-chips"
          aria-label="Filter by status"
        >
          <v-chip v-for="s in statusTabs" :key="s.key" :value="s.key" filter outlined>
            {{ s.label }}
            <span class="gds-rq-count">{{ s.count }}</span>
          </v-chip>
        </v-chip-group>

        <v-dialog v-model="rangeOpen" width="330">
          <template v-slot:activator="{ on, attrs }">
            <v-text-field
              :value="rangeText"
              label="Date range"
              outlined
              dense
              readonly
              clearable
              hide-details
              prepend-inner-icon="mdi-calendar-range"
              class="gds-rq-range"
              v-bind="attrs"
              v-on="on"
              @click:clear="clearRange"
            />
          </template>
          <v-card>
            <v-date-picker
              v-model="rangePicker"
              range
              no-title
              full-width
              color="primary"
              :max="today"
            />
            <v-card-actions>
              <v-btn text @click="clearRange">Clear</v-btn>
              <v-spacer />
              <v-btn text @click="rangeOpen = false">Cancel</v-btn>
              <v-btn color="primary" depressed :disabled="!rangePicker.length" @click="applyRange">
                Apply
              </v-btn>
            </v-card-actions>
          </v-card>
        </v-dialog>
      </template>

      <template #item.rqNum="{ item }">
        <router-link :to="openTarget(item)" class="gds-rq-no" @click.native.stop>
          {{ item.rqNum }}
        </router-link>
      </template>
      <template #item.patient="{ item }">
        <span dir="auto" class="gds-rq-patient">{{ item.patient || "-" }}</span>
        <div class="gds-caption"><span dir="ltr">{{ item.patientCode }}</span><span v-if="item.patientEn"> &middot; {{ item.patientEn }}</span></div>
      </template>
      <template #item.statusId="{ item }">
        <gds-status-chip v-if="item.statusId" :status="item.statusId" />
        <span v-else class="grey--text">-</span>
      </template>
      <template #item.created="{ item }">
        <span :title="item.createdFull">{{ item.createdText }}</span>
      </template>

      <template #actions="{ item }">
        <gds-row-actions :item="item" :actions="rowActions(item)" :max="4" @action="onAction" />
      </template>
    </gds-data-list>

    <request-view-dialog
      v-model="viewOpen"
      :request-id="viewId"
      :preview="viewItem"
      @status-changed="onStatusChanged"
    />
  </div>
</template>

<script>
import { patientOtherName, requestLabel } from "@/utils/people";
import RequestViewDialog from "@/components/requests/view/RequestViewDialog.vue";

const ADMIN_ROLES = ["SUPER_ADMIN", "DEVELOPER", "ADMIN"];
const DELETE_ROLES = ["SUPER_ADMIN", "DEVELOPER"];

// value sent to PUT /accept-request/{id}
const STATUS_ACTION = {
  1: "Dispatched",
  2: "Accepted",
  3: "On-Process",
  4: "Done",
  5: "Delivered",
  9: "Rejected",
  10: "Canceled",
};
const STATUS_LABEL = {
  1: "Dispatched",
  2: "Accepted",
  3: "Processing",
  4: "Done",
  5: "Delivered",
  9: "Rejected",
  10: "Canceled",
};
const NAME_TO_ID = {
  dispatched: 1,
  accepted: 2,
  processing: 3,
  "on-process": 3,
  done: 4,
  delivered: 5,
  rejected: 9,
  canceled: 10,
  cancelled: 10,
};

const pad = (n) => String(n).padStart(2, "0");
const ymd = (d) => d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate());
const parse = (v) => {
  if (!v) return null;
  const s = String(v);
  const d = new Date(s.indexOf(" ") > 0 && s.indexOf("T") < 0 ? s.replace(" ", "T") : s);
  return isNaN(d.getTime()) ? null : d;
};

export default {
  name: "RequestsList",
  components: { RequestViewDialog },
  head() {
    return { title: this.isDoctor ? "Cases" : "Requests" };
  },
  data() {
    return {
      loading: true,
      error: null,
      items: [],
      search: "",
      options: { sortBy: ["created"], sortDesc: [true], page: 1, itemsPerPage: 10 },
      statusFilter: "all",
      rangePicker: [],
      range: [],
      rangeOpen: false,
      today: ymd(new Date()),
      viewOpen: false,
      viewId: null,
      viewItem: null,
    };
  },
  computed: {
    isDoctor() {
      return this.$route.path.indexOf("/dentist") === 0;
    },
    newRoute() {
      return this.isDoctor ? "doctor-request-new" : "request-new";
    },
    openRoute() {
      return this.isDoctor ? "doctor-request-view" : "request-view";
    },
    roles() {
      try {
        return this.$store.getters["userPermissions"] || [];
      } catch (e) {
        return [];
      }
    },
    isAdmin() {
      return this.roles.some((r) => ADMIN_ROLES.indexOf(r) > -1);
    },
    canDelete() {
      return this.roles.some((r) => DELETE_ROLES.indexOf(r) > -1);
    },
    headers() {
      const h = [
        { text: "Request", value: "rqNum", mobile: "title" },
        { text: "Patient", value: "patient", mobile: "title" },
      ];
      if (!this.isDoctor) h.push({ text: "Doctor", value: "doctor" });
      h.push({ text: "Status", value: "statusId", mobile: "chip" });
      h.push({ text: "Created", value: "created" });
      return h;
    },
    rangeText() {
      if (!this.range.length) return "";
      return this.range.length === 1 || this.range[0] === this.range[1]
        ? this.range[0]
        : this.range[0] + "  to  " + this.range[1];
    },
    inRange() {
      if (!this.range.length) return this.items;
      const from = this.range[0];
      const to = this.range[this.range.length - 1];
      return this.items.filter((r) => r.day && r.day >= from && r.day <= to);
    },
    statusTabs() {
      const base = this.inRange;
      const tabs = [{ key: "all", label: "All", count: base.length }];
      [1, 2, 3, 4, 5, 9, 10].forEach((id) => {
        tabs.push({
          key: id,
          label: STATUS_LABEL[id],
          count: base.filter((r) => r.statusId === id).length,
        });
      });
      return tabs;
    },
    visible() {
      if (this.statusFilter === "all") return this.inRange;
      return this.inRange.filter((r) => r.statusId === this.statusFilter);
    },
    subtitle() {
      if (this.loading && !this.items.length) return "Loading...";
      const n = this.items.length;
      return n + (n === 1 ? " request" : " requests");
    },
  },
  watch: {
    statusFilter(v) {
      this.options = Object.assign({}, this.options, { page: 1 });
      const q = Object.assign({}, this.$route.query);
      const cur = q.status;
      const next = v === "all" ? undefined : STATUS_LABEL[v];
      if (cur === next || (!cur && !next)) return;
      if (next) q.status = next;
      else delete q.status;
      this.$router.replace({ query: q }).catch(() => {});
    },
    range() {
      this.options = Object.assign({}, this.options, { page: 1 });
    },
    "$route.query.status"(v) {
      this.applyQueryStatus(v);
    },
  },
  created() {
    this.applyQueryStatus(this.$route.query.status);
    this.load();
  },
  methods: {
    matches(value, q, item) {
      const s = String(q || "").toLowerCase().trim();
      return [item.rqNum, item.patient, item.patientEn, item.patientCode, item.doctor, item.doctorCode, item.statusText, item.createdText]
        .some((v) => String(v || "").toLowerCase().indexOf(s) > -1);
    },
    applyQueryStatus(v) {
      if (!v) return;
      const id = NAME_TO_ID[String(v).toLowerCase()] || NAME_TO_ID[String(v)] || Number(v);
      if (STATUS_LABEL[id] && this.statusFilter !== id) this.statusFilter = id;
    },
    mapItem(r) {
      const d = parse(r.created_at);
      const st = r.status && typeof r.status === "object" ? r.status : null;
      return {
        id: r.id,
        rqNum: r.rqNum || "",
        patient: (r.patient && r.patient.name) || "",
        patientId: r.patient && r.patient.id,
        patientCode: (r.patient && r.patient.code) || "",
        patientEn: patientOtherName(r.patient),
        doctor: (r.doctor && r.doctor.name) || "",
        doctorId: r.doctor && r.doctor.id,
        doctorCode: (r.doctor && r.doctor.code) || "",
        statusId: st ? Number(st.id) : null,
        statusText: st ? st.text : "",
        created: d ? d.toISOString() : "",
        day: d ? ymd(d) : "",
        createdText: d
          ? d.toLocaleDateString(undefined, { day: "2-digit", month: "short", year: "numeric" }) +
            "  " +
            pad(d.getHours()) +
            ":" +
            pad(d.getMinutes())
          : "-",
        createdFull: d ? d.toLocaleString() : "",
        raw: r,
      };
    },
    load() {
      this.loading = true;
      this.error = null;
      return this.$store
        .dispatch("scanRequest/getRequestsList")
        .then((res) => {
          this.items = ((res && res.requests) || []).map(this.mapItem);
        })
        .catch((err) => {
          this.error = err;
        })
        .then(() => {
          this.loading = false;
        });
    },
    openTarget(item) {
      return { name: this.openRoute, params: { id: item.id, rqNum: item.rqNum } };
    },
    view(item) {
      this.viewItem = item.raw;
      this.viewId = item.id;
      this.viewOpen = true;
    },
    onStatusChanged(ev) {
      const row = this.items.find((r) => r.id == ev.id);
      if (!row || !ev.status) return;
      row.statusId = Number(ev.status.id);
      row.statusText = ev.status.text;
    },

    /* ---- actions ---- */
    rowActions(item) {
      const rq = requestLabel(item.rqNum, item.patient);
      const s = item.statusId;
      const list = [
        { key: "view", icon: "mdi-eye-outline", label: "Quick view" },
        { key: "open", icon: "mdi-open-in-new", label: "Open page" },
      ];
      const status = (to, label, icon, extra) =>
        Object.assign(
          {
            key: "status:" + to,
            to,
            icon,
            label,
            confirm: true,
            confirmTitle: label + "?",
            confirmText: "Request " + rq + " will be set to " + STATUS_LABEL[to] + ".",
          },
          extra || {}
        );
      if (this.isAdmin) {
        if (s === 1) list.push(status(2, "Accept", "mdi-check-circle-outline", { key: "accept" }));
        if (s === 2) list.push(status(3, "Start processing", "mdi-progress-clock", { key: "approve" }));
        if (s === 3) list.push(status(4, "Mark done", "mdi-check-all", { key: "approve" }));
        if (s === 4) list.push(status(5, "Mark delivered", "mdi-truck-check-outline", { key: "approve" }));
        if (s === 1 || s === 2)
          list.push(status(9, "Reject", "mdi-close-circle-outline", { key: "reject", danger: true, confirmText: "Request " + rq + " will be rejected." }));
        if (s && s < 4)
          list.push(status(10, "Cancel request", "mdi-cancel", { key: "cancel", danger: true, divider: s === 3, confirmText: "Request " + rq + " will be canceled." }));
      } else if (s && s < 4) {
        list.push(status(10, "Cancel request", "mdi-cancel", { key: "cancel", danger: true, confirmText: "Request " + rq + " will be canceled." }));
      }
      if (this.canDelete) {
        list.push({
          key: "delete",
          icon: "mdi-trash-can-outline",
          label: "Delete",
          divider: true,
          confirmTitle: "Delete request?",
          confirmText: "Request " + rq + " will be deleted. This cannot be undone.",
        });
      }
      return list;
    },
    onAction(key, item) {
      if (key === "view") return this.view(item);
      if (key === "open") return this.$router.push(this.openTarget(item));
      if (key === "delete") return this.remove(item);
      const act = this.rowActions(item).find((x) => x.key === key);
      if (act && act.to) return this.setStatus(item, act.to);
    },
    setStatus(item, to) {
      return this.$store
        .dispatch("scanRequest/acceptRequest", { id: item.id, action: STATUS_ACTION[to] })
        .then((res) => {
          const st = res && res[0] && res[0].status;
          item.statusId = st ? Number(st.id) : to;
          item.statusText = st ? st.text : STATUS_LABEL[to];
          this.$gds.toast((res && res.message) || "Status updated", "success");
        })
        .catch((err) => this.$gds.error(err));
    },
    remove(item) {
      return this.$store
        .dispatch("scanRequest/delRequest", { id: item.id, action: "Deleted" })
        .then(() => {
          this.items = this.items.filter((r) => r.id !== item.id);
          this.$gds.toast("Request deleted", "success");
        })
        .catch((err) => this.$gds.error(err));
    },

    /* ---- date range ---- */
    applyRange() {
      const r = this.rangePicker.slice().sort();
      this.range = r;
      this.rangeOpen = false;
    },
    clearRange() {
      this.rangePicker = [];
      this.range = [];
      this.rangeOpen = false;
    },
  },
};
</script>

<style lang="scss" scoped>
.gds-btn44 {
  min-height: 44px;
}
.gds-rq-no {
  font-weight: 700;
  color: #138012;
  text-decoration: none;
  white-space: nowrap;
  &:hover {
    text-decoration: underline;
  }
}
.gds-rq-patient {
  overflow-wrap: anywhere;
}
.gds-rq-count {
  margin-inline-start: 6px;
  font-size: 0.75rem;
  opacity: 0.7;
}
.gds-rq-chips {
  flex: 1 1 100%;
  max-width: 100%;
}
.gds-rq-range {
  max-width: 280px;
  min-width: 200px;
  flex: 1 1 200px;
}
::v-deep .v-input input {
  font-size: 16px;
}
</style>
