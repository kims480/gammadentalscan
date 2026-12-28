<template>
  <section class="qp gds-card" :aria-busy="loading ? 'true' : 'false'">
    <!-- loading veil for this panel only: the list above stays usable -->
    <v-overlay absolute :value="loading" :z-index="3" class="qp__veil"><logo-main /></v-overlay>
    <div v-if="!id" class="qp__empty gds-caption">Select a row above to see the profile here.</div>
    <div v-else-if="error" class="qp__empty">
      <gds-error-state title="Could not load the profile" :message="error" retry-text="Retry" @retry="load" />
    </div>
    <div v-else-if="!view" class="pa-4"><gds-skeleton type="lines" :rows="4" /></div>

    <template v-else>
      <header class="qp__head">
        <v-avatar size="58" class="qp__avatar"><span class="qp__initials">{{ view.initials }}</span></v-avatar>
        <div class="qp__who">
          <div class="qp__name">
            <span dir="auto">{{ view.name }}</span>
            <span v-if="view.other" class="qp__ar" dir="auto">{{ view.other }}</span>
            <span v-if="view.code" class="qp__code" dir="ltr">{{ view.code }}</span>
            <v-chip v-for="c in view.chips" :key="c.text" x-small label class="ml-1" :color="c.color">{{ c.text }}</v-chip>
          </div>
          <div class="qp__contacts">
            <a v-if="view.phone" :href="'tel:' + view.phone" dir="ltr"><v-icon x-small>mdi-phone-outline</v-icon> {{ view.phone }}</a>
            <a v-if="view.whatsapp" :href="'https://wa.me/' + String(view.whatsapp).replace(/\D/g, '')" target="_blank" rel="noopener" dir="ltr"><v-icon x-small>mdi-whatsapp</v-icon> {{ view.whatsapp }}</a>
            <a v-if="view.email" :href="'mailto:' + view.email"><v-icon x-small>mdi-email-outline</v-icon> {{ view.email }}</a>
          </div>
        </div>
        <div class="qp__actions">
          <slot name="actions" />
          <v-btn v-if="view.newRequest" outlined class="qp__new" :to="view.newRequest"><v-icon left color="primary">mdi-file-plus-outline</v-icon>New request</v-btn>
          <v-btn depressed dark class="qp__full" :to="view.full"><v-icon left>mdi-account-circle-outline</v-icon>Full profile</v-btn>
        </div>
      </header>

      <div class="qp__stats">
        <div v-for="s in view.stats" :key="s.label" class="qp__stat">
          <span class="qp__bubble"><v-icon>{{ s.icon }}</v-icon></span>
          <div>
            <div class="qp__value">{{ s.value }}</div>
            <div class="qp__label">{{ s.label }}</div>
          </div>
        </div>
      </div>

      <div class="qp__cols">
        <div class="qp__panel">
          <h3><v-icon>mdi-view-grid-outline</v-icon>Details</h3>
          <dl class="qp__facts">
            <template v-for="f in view.facts">
              <dt :key="f.label + 'k'">{{ f.label }}</dt>
              <dd :key="f.label + 'v'">{{ f.value || "—" }}</dd>
            </template>
          </dl>
        </div>
        <div v-for="(list, n) in view.lists" :key="list.title" class="qp__panel" :class="{ 'qp__panel--wide': n === 0 }">
          <h3><v-icon>{{ list.icon }}</v-icon>{{ list.title }}</h3>
          <div v-if="!list.rows.length" class="qp__none">
            <v-icon size="34">{{ list.emptyIcon || list.icon }}</v-icon>
            <div class="gds-caption">{{ list.empty }}</div>
          </div>
          <component :is="r.to ? 'router-link' : 'div'" v-for="(r, i) in list.rows" :key="i" :to="r.to" class="qp__row">
            <span class="qp__row-main">{{ r.main }}</span>
            <span class="qp__row-sub">{{ r.sub }}</span>
            <v-chip v-if="r.tag" x-small label>{{ r.tag }}</v-chip>
          </component>
        </div>
      </div>
    </template>
  </section>
</template>

<script>
import api from "@/services/ServicesConst";
import LogoMain from "@/components/LogoMainLoading";

import { isArabic, nameInitials, patientName, patientOtherName, personKey, requestLabel } from "@/utils/people";

const slug = (t) => String(t || "profile").trim().replace(/\s+/g, "-");
const day = (v) => (v ? String(v).slice(0, 10) : "");
const statusText = (s) => (s && s.text) || s || "";
const purposes = (p) => (p && typeof p === "object" ? Object.keys(p).filter((k) => String(p[k]) === "true") : p ? [p] : []).join(", ");

const URLS = {
  doctor: (id) => "doctors/" + id + "/profile",
  patient: (id) => "patient/" + id + "/profile",
  user: (id) => "admin/users/" + id + "/insights",
};

// one shape for the three kinds of people
const SHAPES = {
  doctor(d) {
    const doc = d.doctor || {};
    const user = d.user || {};
    const s = d.stats || {};
    const by = s.requests_by_status || {};
    const x = d.details || {};
    const clinics = x.clinics || [];
    return {
      name: doc.name, other: doc.name_ar, code: doc.code, phone: user.phone, whatsapp: user.whatsapp, email: user.email,
      chips: [doc.active == 1 ? { text: "Active", color: "green lighten-4" } : { text: "Inactive", color: "grey lighten-2" }],
      full: { name: "admin-doctors-name", params: { id: personKey(doc) } },
      newRequest: doc.user_id ? { name: "request-new", query: { doctor: doc.code || doc.user_id } } : null,
      stats: [
        { icon: "mdi-account-multiple-outline", label: "Patients", value: s.patients_count || 0 },
        { icon: "mdi-file-document-outline", label: "Requests", value: s.requests_total || 0 },
        { icon: "mdi-calendar-month-outline", label: "This month", value: s.requests_this_month || 0 },
        { icon: "mdi-lightning-bolt-outline", label: "In progress", value: (by.Dispatched || 0) + (by.Accepted || 0) + (by["On-Process"] || 0) },
        { icon: "mdi-check-circle-outline", label: "Delivered", value: by.Delivered || 0 },
        { icon: "mdi-gift-outline", label: "Points", value: doc.points || 0 },
      ],
      facts: [
        { label: "First request", value: day(s.first_request_at) },
        { label: "Last request", value: day(s.last_request_at) },
        { label: "Last sign-in", value: day(user.last_login_at) },
        { label: "Joined", value: day(user.created_at || doc.created_at) },
        { label: "Second phone", value: x.phone2 },
        { label: "Address", value: x.address },
        { label: "Keywords", value: x.keywords },
        { label: "Notes", value: x.notes },
        { label: "Login", value: x.has_login ? "Has a login" : "Record only (no login)" },
      ],
      lists: [
        {
          icon: "mdi-history", title: "Recent requests", empty: "No requests yet.",
          rows: (d.requests || []).slice(0, 6).map((r) => ({ main: r.patient_name, sub: r.rq_num, tag: statusText(r.status), to: { name: "request-view", params: { id: r.id } } })),
        },
        {
          icon: "mdi-hospital-building", title: "Clinics", empty: "No clinics added.",
          rows: clinics.map((c) => ({ main: c.name || c.address, sub: [c.name ? c.address : "", c.phone].filter(Boolean).join(" · "), tag: c.is_primary ? "Main" : "" })),
        },
        {
          icon: "mdi-account-multiple-outline", title: "Patients", empty: "No patients yet.",
          rows: (d.patients || []).slice(0, 6).map((p) => ({ main: patientName(p), sub: [p.code, p.telephone].filter(Boolean).join(" · "), tag: p.requests_count ? p.requests_count + " req." : "", to: { name: "admin-patients", params: { id: personKey(p) } } })),
        },
      ],
    };
  },
  patient(d, portal) {
    const p = d.patient || {};
    const requests = d.requests || [];
    const done = requests.filter((r) => ["Done", "Delivered"].includes(statusText(r.status))).length;
    const age = p.dob ? Math.floor((Date.now() - new Date(p.dob).getTime()) / 31557600000) : "—";
    return {
      name: patientName(p), other: patientOtherName(p), code: p.code, phone: p.telephone, whatsapp: p.whatsapp, email: p.email,
      chips: (p.gender ? [{ text: p.gender, color: "blue lighten-5" }] : [])
        .concat(isArabic(p.name_ar) ? [] : [{ text: "Arabic name missing", color: "orange lighten-4" }]),
      full: { name: portal === "doctor" ? "doctor-edit-patient" : "admin-patients", params: { id: personKey(p) } },
      newRequest: { name: portal === "doctor" ? "doctor-request-new" : "request-new", query: { patient: personKey(p) } },
      stats: [
        { icon: "mdi-file-document-outline", label: "Requests", value: requests.length },
        { icon: "mdi-check-circle-outline", label: "Completed", value: done },
        { icon: "mdi-lightning-bolt-outline", label: "Open", value: requests.length - done },
        { icon: "mdi-folder-open-outline", label: "Documents", value: (d.documents || []).length },
        { icon: "mdi-calendar-month-outline", label: "Age", value: age },
      ],
      facts: [
        { label: "Referring doctor", value: p.referrer && p.referrer.name },
        { label: "Date of birth", value: day(p.dob) },
        { label: "Address", value: p.address },
        { label: "Registered", value: day(p.created_at) },
      ],
      lists: [
        {
          icon: "mdi-history", title: "History", empty: "No requests yet.",
          rows: requests.slice(0, 6).map((r) => ({ main: requestLabel(r.rq_num, patientName(p)), sub: day(r.created_at) + " " + purposes(r.purpose), tag: statusText(r.status), to: portal === "doctor" ? { name: "doctor-request-view", params: { rqNum: r.rq_num, id: r.id } } : { name: "request-view", params: { id: r.id } } })),
        },
        {
          icon: "mdi-folder-open-outline", emptyIcon: "mdi-cloud-upload-outline", title: "Documents", empty: "No documents uploaded.",
          rows: (d.documents || []).slice(0, 6).map((x) => ({ main: x.title || x.type, sub: day(x.created_at), tag: x.type })),
        },
      ],
    };
  },
  user(d) {
    const u = d.user || {};
    const s = d.stats || {};
    return {
      name: u.name, code: u.doctor_code, phone: u.phone, whatsapp: u.whatsapp, email: u.email,
      chips: [u.active ? { text: "Active", color: "green lighten-4" } : { text: "Inactive", color: "grey lighten-2" }]
        .concat((d.roles || []).map((r) => ({ text: r.replace(/_/g, " "), color: "blue lighten-5" }))),
      full: { name: "admin-users-name", params: { id: u.id, name: slug(u.name) } },
      newRequest: null,
      stats: [
        { icon: "mdi-file-document-outline", label: "Requests referred", value: s.requests || 0 },
        { icon: "mdi-calendar-month-outline", label: "This month", value: s.requests_month || 0 },
        { icon: "mdi-account-multiple-outline", label: "Patients", value: s.patients || 0 },
        { icon: "mdi-cash-multiple", label: "Payments taken", value: s.payments || 0 },
      ],
      facts: [
        { label: "Joined", value: u.created_at },
        { label: "Last seen", value: u.last_seen },
        { label: "Permissions", value: (d.permissions || []).join(", ") },
      ],
      lists: [
        {
          icon: "mdi-history", title: "Recent requests", empty: "No requests referred by this person.",
          rows: (d.requests || []).map((r) => ({ main: r.patient, sub: r.rq_num + " · " + r.date, tag: statusText(r.status), to: { name: "request-view", params: { id: r.id } } })),
        },
      ],
    };
  },
};

export default {
  name: "QuickProfile",
  props: {
    kind: { type: String, required: true },
    id: { type: [Number, String], default: null },
    portal: { type: String, default: "admin" },
  },
  components: { LogoMain },
  data: () => ({ view: null, loading: false, error: "" }),
  watch: {
    id() {
      this.load();
    },
  },
  created() {
    this.load();
  },
  methods: {
    load() {
      this.error = "";
      this.view = null;
      if (!this.id) return;
      const asked = this.id;
      this.loading = true;
      api.myApiClient
        .get(URLS[this.kind](asked), { silent: true, localLoading: true })
        .then((r) => {
          if (asked !== this.id) return; // another row was picked meanwhile
          const view = SHAPES[this.kind](r.data, this.portal);
          view.initials = nameInitials(view.name);
          this.view = view;
        })
        .catch((e) => {
          if (asked === this.id) this.error = (e.response && e.response.data && e.response.data.message) || "Please try again.";
        })
        .finally(() => (this.loading = false));
    },
  },
};
</script>

<style lang="scss" scoped>
.qp {
  position: relative;
  min-height: 100%;
  padding: 12px 16px;
}
.qp__empty {
  padding: 24px;
  text-align: center;
}
.qp__head {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 16px;
}
.qp__avatar {
  background: linear-gradient(180deg, #2f9a43, #14652a);
}
.qp__initials {
  font-size: 1.2rem;
  font-weight: 700;
  color: #fff;
}
.qp__who {
  flex: 1 1 260px;
  min-width: 0;
}
.qp__name {
  font-size: 1.3rem;
  font-weight: 700;
}
.qp__ar {
  font-size: 1.05rem;
  margin-inline-start: 14px;
}
.qp__code {
  font-size: 0.8125rem;
  color: var(--gds-accent);
  margin-inline-start: 14px;
}
.qp__contacts {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 22px;
  font-size: 0.875rem;
  a {
    color: var(--gds-text);
    text-decoration: none;
    .v-icon {
      color: var(--gds-text);
    }
  }
}
.qp__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}
.qp__new {
  background: var(--gds-surface);
  box-shadow: var(--gds-shadow);
}
.qp__full {
  background: linear-gradient(180deg, #14803a, #0a5426) !important;
}
.qp__stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
  gap: 10px;
  margin: 10px 0;
}
.qp__stat {
  display: flex;
  align-items: center;
  gap: 14px;
  border: 1px solid var(--gds-line);
  border-radius: 14px;
  padding: 8px 14px;
  background: var(--gds-glass);
  box-shadow: var(--gds-shadow);
}
.qp__bubble {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 44px;
  height: 44px;
  flex: 0 0 auto;
  border-radius: 50%;
  background: var(--gds-soft);
  .v-icon {
    color: var(--gds-accent);
  }
}
.qp__value {
  font-size: 1.4rem;
  font-weight: 700;
  line-height: 1.2;
}
.qp__label {
  font-size: 0.8125rem;
}
.qp__cols {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: stretch;
  h3 {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 0.95rem;
    margin: 0 0 4px;
    padding-bottom: 6px;
    border-bottom: 1px solid var(--gds-line);
    .v-icon {
      color: var(--gds-accent);
    }
  }
}
.qp__panel {
  flex: 1 1 250px;
  border: 1px solid var(--gds-line);
  border-radius: 14px;
  padding: 8px 14px;
  min-width: 0;
  background: var(--gds-glass);
  box-shadow: var(--gds-shadow);
}
.qp__panel--wide {
  flex: 1.8 1 360px;
}
.qp__none {
  text-align: center;
  padding-top: 10px;
}
.qp__facts {
  display: grid;
  grid-template-columns: minmax(110px, auto) 1fr;
  gap: 3px 16px;
  margin: 0;
  font-size: 0.8125rem;
  dt {
    color: var(--gds-muted);
    font-weight: 400;
  }
  dd {
    margin: 0;
    overflow-wrap: anywhere;
  }
}
.qp__row {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 5px 0;
  border-bottom: 1px solid var(--gds-line);
  font-size: 0.8125rem;
  color: inherit;
  text-decoration: none;
  &:last-child {
    border-bottom: 0;
  }
}
a.qp__row:hover {
  background: var(--gds-tint);
}
.qp__row-main {
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  max-width: 45%;
}
.qp__row-sub {
  flex: 1 1 0;
  min-width: 0;
  color: var(--gds-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
</style>

<style lang="scss">
html[data-theme="dark"] .qp {
  .qp__full.v-btn {
    background: #123521 !important;
    border: 1px solid #2f6b43;
  }
}
</style>
