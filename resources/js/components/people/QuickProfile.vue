<template>
  <section class="qp gds-card" :aria-busy="loading ? 'true' : 'false'">
    <div v-if="!id" class="qp__empty gds-caption">Select a row above to see the profile here.</div>
    <div v-else-if="error" class="qp__empty">
      <gds-error-state title="Could not load the profile" :message="error" retry-text="Retry" @retry="load" />
    </div>
    <div v-else-if="!view" class="pa-4"><gds-skeleton type="lines" :rows="4" /></div>

    <template v-else>
      <header class="qp__head">
        <v-avatar size="44" color="green lighten-5"><span class="qp__initials">{{ view.initials }}</span></v-avatar>
        <div class="qp__who">
          <div class="qp__name">
            {{ view.name }}
            <span v-if="view.nameAr" class="qp__ar" dir="auto">{{ view.nameAr }}</span>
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
          <v-btn v-if="view.newRequest" small outlined color="primary" :to="view.newRequest"><v-icon left small>mdi-file-plus-outline</v-icon>New request</v-btn>
          <v-btn small depressed color="primary" :to="view.full"><v-icon left small>mdi-open-in-new</v-icon>Full profile</v-btn>
        </div>
      </header>

      <div class="qp__stats">
        <div v-for="s in view.stats" :key="s.label" class="qp__stat">
          <div class="qp__value">{{ s.value }}</div>
          <div class="qp__label">{{ s.label }}</div>
        </div>
      </div>

      <div class="qp__cols">
        <div class="qp__panel">
          <h3>Details</h3>
          <dl class="qp__facts">
            <template v-for="f in view.facts">
              <dt :key="f.label + 'k'">{{ f.label }}</dt>
              <dd :key="f.label + 'v'">{{ f.value || "—" }}</dd>
            </template>
          </dl>
        </div>
        <div v-for="list in view.lists" :key="list.title" class="qp__panel">
          <h3>{{ list.title }}</h3>
          <div v-if="!list.rows.length" class="gds-caption">{{ list.empty }}</div>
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

const slug = (t) => String(t || "profile").trim().replace(/\s+/g, "-");
const initials = (t) => String(t || "?").trim().split(/\s+/).slice(0, 2).map((p) => p.charAt(0)).join("").toUpperCase();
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
    return {
      name: doc.name, nameAr: doc.name_ar, phone: user.phone, whatsapp: user.whatsapp, email: user.email,
      chips: [doc.active == 1 ? { text: "Active", color: "green lighten-4" } : { text: "Inactive", color: "grey lighten-2" }],
      full: { name: "admin-doctors-name", params: { id: doc.id, name: slug(doc.name) } },
      newRequest: doc.user_id ? { name: "request-new", query: { doctor: doc.user_id } } : null,
      stats: [
        { label: "Patients", value: s.patients_count || 0 },
        { label: "Requests", value: s.requests_total || 0 },
        { label: "This month", value: s.requests_this_month || 0 },
        { label: "In progress", value: (by.Dispatched || 0) + (by.Accepted || 0) + (by["On-Process"] || 0) },
        { label: "Delivered", value: by.Delivered || 0 },
        { label: "Points", value: doc.points || 0 },
      ],
      facts: [
        { label: "First request", value: day(s.first_request_at) },
        { label: "Last request", value: day(s.last_request_at) },
        { label: "Last sign-in", value: day(user.last_login_at) },
        { label: "Joined", value: day(user.created_at || doc.created_at) },
      ],
      lists: [
        {
          title: "Recent requests", empty: "No requests yet.",
          rows: (d.requests || []).slice(0, 6).map((r) => ({ main: r.patient_name, sub: r.rq_num, tag: statusText(r.status), to: { name: "request-view", params: { id: r.id } } })),
        },
        {
          title: "Patients", empty: "No patients yet.",
          rows: (d.patients || []).slice(0, 6).map((p) => ({ main: p.name_en, sub: p.telephone, tag: p.requests_count ? p.requests_count + " req." : "", to: { name: "admin-patients", params: { id: p.id, name: slug(p.name_en) } } })),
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
      name: p.name_en || p.name_ar, nameAr: p.name_en ? p.name_ar : "", phone: p.telephone, whatsapp: p.whatsapp, email: p.email,
      chips: p.gender ? [{ text: p.gender, color: "blue lighten-5" }] : [],
      full: { name: portal === "doctor" ? "doctor-edit-patient" : "admin-patients", params: { id: p.id, name: slug(p.name_en) } },
      newRequest: { name: portal === "doctor" ? "doctor-request-new" : "request-new", query: { patient: p.id } },
      stats: [
        { label: "Requests", value: requests.length },
        { label: "Completed", value: done },
        { label: "Open", value: requests.length - done },
        { label: "Documents", value: (d.documents || []).length },
        { label: "Age", value: age },
      ],
      facts: [
        { label: "Referring doctor", value: p.referrer && p.referrer.name },
        { label: "Date of birth", value: day(p.dob) },
        { label: "Address", value: p.address },
        { label: "Registered", value: day(p.created_at) },
      ],
      lists: [
        {
          title: "History", empty: "No requests yet.",
          rows: requests.slice(0, 6).map((r) => ({ main: r.rq_num, sub: day(r.created_at) + " " + purposes(r.purpose), tag: statusText(r.status), to: portal === "doctor" ? { name: "doctor-request-view", params: { rqNum: r.rq_num, id: r.id } } : { name: "request-view", params: { id: r.id } } })),
        },
        {
          title: "Documents", empty: "No documents uploaded.",
          rows: (d.documents || []).slice(0, 6).map((x) => ({ main: x.title || x.type, sub: day(x.created_at), tag: x.type })),
        },
      ],
    };
  },
  user(d) {
    const u = d.user || {};
    const s = d.stats || {};
    return {
      name: u.name, phone: u.phone, whatsapp: u.whatsapp, email: u.email,
      chips: [u.active ? { text: "Active", color: "green lighten-4" } : { text: "Inactive", color: "grey lighten-2" }]
        .concat((d.roles || []).map((r) => ({ text: r.replace(/_/g, " "), color: "blue lighten-5" }))),
      full: { name: "admin-users-name", params: { id: u.id, name: slug(u.name) } },
      newRequest: null,
      stats: [
        { label: "Requests referred", value: s.requests || 0 },
        { label: "This month", value: s.requests_month || 0 },
        { label: "Patients", value: s.patients || 0 },
        { label: "Payments taken", value: s.payments || 0 },
      ],
      facts: [
        { label: "Joined", value: u.created_at },
        { label: "Last seen", value: u.last_seen },
        { label: "Permissions", value: (d.permissions || []).join(", ") },
      ],
      lists: [
        {
          title: "Recent requests", empty: "No requests referred by this person.",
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
        .get(URLS[this.kind](asked), { silent: true })
        .then((r) => {
          if (asked !== this.id) return; // another row was picked meanwhile
          const view = SHAPES[this.kind](r.data, this.portal);
          view.initials = initials(view.name);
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
  gap: 12px;
}
.qp__initials {
  font-weight: 700;
  color: #1e6b3f;
}
.qp__who {
  flex: 1 1 260px;
  min-width: 0;
}
.qp__name {
  font-size: 1.05rem;
  font-weight: 700;
}
.qp__ar {
  font-weight: 400;
  color: #5b675f;
  margin-inline-start: 6px;
}
.qp__contacts {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 14px;
  font-size: 0.8125rem;
  a {
    color: #1e6b3f;
    text-decoration: none;
  }
}
.qp__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.qp__stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
  gap: 8px;
  margin: 10px 0;
}
.qp__stat {
  border: 1px solid #e2e8e4;
  border-radius: 12px;
  padding: 6px 12px;
  background: #f8fbf9;
}
.qp__value {
  font-size: 1.25rem;
  font-weight: 700;
  line-height: 1.3;
}
.qp__label {
  font-size: 0.75rem;
  color: #5b675f;
}
.qp__cols {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: 12px;
  align-items: start;
  h3 {
    font-size: 0.875rem;
    margin: 0 0 6px;
  }
}
.qp__panel {
  border: 1px solid #e2e8e4;
  border-radius: 12px;
  padding: 10px 12px;
  min-width: 0;
}
.qp__facts {
  display: grid;
  grid-template-columns: auto 1fr;
  gap: 3px 12px;
  margin: 0;
  font-size: 0.8125rem;
  dt {
    color: #5b675f;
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
  gap: 8px;
  padding: 3px 0;
  border-bottom: 1px solid #edf1ee;
  font-size: 0.8125rem;
  color: inherit;
  text-decoration: none;
  &:last-child {
    border-bottom: 0;
  }
}
a.qp__row:hover {
  background: #f6f9f7;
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
  color: #5b675f;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
</style>
