<template>
    <div class="dash2" :class="'dash2--' + view">
        <!-- header strip: greeting, quick actions, what is waiting -->
        <header class="dash2-top">
            <div class="dash2-hello">
                <h1>{{ greeting }}<span v-if="userName">, {{ userName }}</span></h1>
                <div class="dash2-sub">{{ today }}<span v-for="r in shownRoles" :key="r" class="dash2-role">{{ r }}</span></div>
            </div>
            <div class="dash2-actions">
                <v-menu v-if="view === 'admin' && attention.length" offset-y left max-width="360">
                    <template v-slot:activator="{ on, attrs }">
                        <v-btn small depressed color="orange darken-2" dark v-bind="attrs" v-on="on">
                            <v-icon small left>mdi-alert-circle-outline</v-icon>{{ attention.length }} waiting over 24 h
                        </v-btn>
                    </template>
                    <v-list dense>
                        <v-list-item v-for="r in attention" :key="r.id" :to="requestLink(r)">
                            <v-list-item-content>
                                <v-list-item-title>#{{ r.rq_num }} &middot; {{ r.patient_name || "Unknown patient" }}</v-list-item-title>
                                <v-list-item-subtitle>{{ r.doctor_name || "-" }} &middot; waiting {{ waiting(r.hours_waiting) }}</v-list-item-subtitle>
                            </v-list-item-content>
                        </v-list-item>
                    </v-list>
                </v-menu>
                <v-btn v-for="a in quickActions" :key="a.label" :to="a.to" small depressed color="white" class="dash2-quick">
                    <v-icon small left>{{ a.icon }}</v-icon>{{ a.label }}
                </v-btn>
                <v-btn icon small dark :loading="refreshing" aria-label="Refresh dashboard" :title="'Refresh now' + (updatedAt ? ' (updated ' + updatedAt + ')' : '')" @click="load(true)">
                    <v-icon small>mdi-refresh</v-icon>
                </v-btn>
            </div>
        </header>

        <v-alert v-if="error" type="error" outlined dense border="left" class="mb-0">
            <div class="d-flex align-center">
                <span class="flex-grow-1">{{ error }}</span>
                <v-btn small outlined color="error" @click="load(true)">Retry</v-btn>
            </div>
        </v-alert>

        <div v-if="!data && !error" class="dash2-grid">
            <v-skeleton-loader v-for="n in 6" :key="n" type="image" class="dash2-skeleton"></v-skeleton-loader>
        </div>

        <!-- account without clinical access -->
        <template v-if="data && view === 'user'">
            <v-row>
                <v-col cols="12" md="7">
                    <v-card class="rounded-lg" elevation="1" height="100%">
                        <v-card-text class="text-center py-8">
                            <v-icon size="64" color="green darken-2">mdi-hand</v-icon>
                            <div class="text-h6 mt-3">Welcome to Gamma Dental Scan</div>
                            <p class="grey--text text--darken-1 mt-2 mb-4">
                                {{ isCashier ? "Take payments, give discounts and send insurance claims from Billing." : "Your account does not have clinical access yet. You can review your notifications and manage your profile here." }}
                            </p>
                            <v-btn v-if="isCashier" color="green darken-2" dark depressed class="mr-2" to="/admin/billing">
                                <v-icon left>mdi-cash-multiple</v-icon>Open billing
                            </v-btn>
                            <v-btn color="green darken-2" dark depressed to="/profile">
                                <v-icon left>mdi-account-circle-outline</v-icon>My profile
                            </v-btn>
                        </v-card-text>
                    </v-card>
                </v-col>
                <v-col cols="12" md="5">
                    <notif-card :data="data.notifications" :to="notifRoute" @open="openNotification" />
                </v-col>
            </v-row>
        </template>

        <template v-if="data && view !== 'user'">
            <div class="dash2-kpis">
                <kpi-card v-for="k in kpis" :key="k.label" v-bind="k" />
            </div>

            <div class="dash2-grid">
                <section class="dash2-card dash2-trend">
                    <header>
                        <h2>{{ view === "admin" ? "Requests" : "My requests" }}</h2>
                        <small>{{ range === "daily" ? "last 30 days" : "last 12 months" }}</small>
                        <v-spacer></v-spacer>
                        <v-btn-toggle v-model="range" mandatory dense color="green darken-2">
                            <v-btn x-small value="daily" title="Last 30 days">30 days</v-btn>
                            <v-btn x-small value="monthly" title="Last 12 months">12 months</v-btn>
                        </v-btn-toggle>
                    </header>
                    <div class="dash2-body"><column3-d :items="trendItems" label="Requests over time" /></div>
                </section>

                <section class="dash2-card dash2-status">
                    <header><h2>By status</h2></header>
                    <div class="dash2-body"><donut3-d :items="statusItems" /></div>
                </section>

                <section v-if="view === 'admin'" class="dash2-card dash2-doctors">
                    <header><h2>Top doctors</h2></header>
                    <div class="dash2-body">
                        <div v-if="!topDoctors.length" class="dash2-empty">No doctor activity yet.</div>
                        <bars3-d v-else :items="doctorItems" />
                    </div>
                </section>

                <section class="dash2-card dash2-recent">
                    <header>
                        <h2>{{ view === "admin" ? "Recent requests" : "Recent cases" }}</h2>
                        <v-spacer></v-spacer>
                        <v-btn x-small text color="green darken-2" :to="listRoute">View all</v-btn>
                    </header>
                    <div class="dash2-body dash2-scroll">
                        <div v-if="!recent.length" class="dash2-empty">No requests yet.</div>
                        <router-link v-for="r in recent" :key="r.id" :to="requestLink(r)" class="dash2-row" :title="'Open ' + r.rq_num">
                            <i :style="{ background: meta(r.status).hex }"></i>
                            <span class="dash2-row__main">
                                <b>{{ r.patient_name || "-" }}</b>
                                <small>{{ r.rq_num }}<template v-if="view === 'admin'"> &middot; {{ r.doctor_name || "-" }}</template> &middot; {{ fmtDate(r.created_at) }}</small>
                            </span>
                            <status-chip :status="r.status" />
                        </router-link>
                    </div>
                </section>

                <section v-if="view === 'admin'" class="dash2-card dash2-purposes">
                    <header><h2>Top purposes</h2><small>12 months</small></header>
                    <div class="dash2-body">
                        <div v-if="!purposes.length" class="dash2-empty">No purpose data yet.</div>
                        <bars3-d v-else :items="purposeItems" />
                    </div>
                </section>

                <section class="dash2-card dash2-patients">
                    <header>
                        <h2>{{ view === "admin" ? "New patients" : "My patients" }}</h2>
                        <v-spacer></v-spacer>
                        <v-btn x-small text color="green darken-2" :to="patientsRoute">All</v-btn>
                    </header>
                    <div class="dash2-body dash2-scroll">
                        <div v-if="!patients.length" class="dash2-empty">No patients yet.</div>
                        <router-link v-for="p in patients" :key="p.id" :to="patientLink(p)" class="dash2-row">
                            <em>{{ initial(p.name) }}</em>
                            <span class="dash2-row__main">
                                <b>{{ p.name || "Unnamed" }}</b>
                                <small>{{ fmtDate(p.created_at) }}</small>
                            </span>
                        </router-link>
                    </div>
                </section>

                <section class="dash2-card dash2-notes">
                    <header>
                        <h2>Notifications</h2>
                        <span v-if="unread" class="dash2-badge">{{ unread }}</span>
                        <v-spacer></v-spacer>
                        <v-btn x-small text color="green darken-2" :to="notifRoute">All</v-btn>
                    </header>
                    <div class="dash2-body dash2-scroll">
                        <div v-if="!notes.length" class="dash2-empty">You are all caught up.</div>
                        <button v-for="n in notes" :key="n.id" type="button" class="dash2-row" @click="openNotification(n)">
                            <span class="dash2-row__main">
                                <b :class="{ 'is-read': n.read }">{{ n.title }}</b>
                                <small>{{ n.body }}</small>
                            </span>
                        </button>
                    </div>
                </section>
            </div>
        </template>
    </div>
</template>

<script>
import api, { resolveLink } from "@/services/PlainApi";
import KpiCard from "@/components/dashboard/KpiCard.vue";
import StatusChip from "@/components/dashboard/StatusChip.vue";
import NotifCard from "@/components/dashboard/NotifCard.vue";
import Column3D from "@/components/dashboard/Column3D.vue";
import Donut3D from "@/components/dashboard/Donut3D.vue";
import Bars3D from "@/components/dashboard/Bars3D.vue";
import { STATUS_ORDER, statusMeta } from "@/components/dashboard/statusMeta";

export default {
    name: "DashboardHome",
    components: { KpiCard, StatusChip, NotifCard, "column3-d": Column3D, "donut3-d": Donut3D, "bars3-d": Bars3D },
    data() {
        return {
            data: null,
            error: "",
            refreshing: false,
            range: "daily",
            timer: null,
            lastLoad: 0,
            updatedAt: "",
            statusOrder: STATUS_ORDER
        };
    },
    computed: {
        roles() {
            const r = this.$store.getters["userPermissions"];
            if (r && r.length) return r;
            return (this.data && this.data.profile && this.data.profile.roles) || [];
        },
        view() {
            return (this.data && this.data.role_view) || this.fallbackView;
        },
        isCashier() {
            return this.roles.indexOf("CASHIER") > -1;
        },
        fallbackView() {
            const r = this.roles;
            if (r.some(x => ["SUPER_ADMIN", "DEVELOPER", "ADMIN"].indexOf(x) > -1)) return "admin";
            return r.indexOf("DOCTOR") > -1 ? "doctor" : "user";
        },
        userName() {
            return (this.data && this.data.profile && this.data.profile.name) || "";
        },
        shownRoles() {
            return (this.roles || []).filter(Boolean);
        },
        canManageDoctors() {
            return this.roles.some(x => ["SUPER_ADMIN", "DEVELOPER"].indexOf(x) > -1);
        },
        greeting() {
            const h = new Date().getHours();
            return h < 12 ? "Good morning" : h < 18 ? "Good afternoon" : "Good evening";
        },
        today() {
            return new Date().toLocaleDateString(undefined, { weekday: "long", year: "numeric", month: "long", day: "numeric" });
        },
        statusCounts() {
            return (this.data && this.data.status_counts) || {};
        },
        reqs() {
            return (this.data && this.data.requests) || {};
        },
        counts() {
            return (this.data && this.data.counts) || {};
        },
        recent() {
            return (this.data && this.data.recent_requests) || [];
        },
        patients() {
            return (this.data && this.data.recent_patients) || [];
        },
        attention() {
            return (this.data && this.data.needs_attention) || [];
        },
        topDoctors() {
            return (this.data && this.data.top_doctors) || [];
        },
        purposes() {
            return (this.data && this.data.purposes) || [];
        },
        isDoctorView() {
            return this.view === "doctor";
        },
        listRoute() {
            return this.isDoctorView ? "/dentist/cases-list" : "/admin/requests/list";
        },
        patientsRoute() {
            return this.isDoctorView ? "/dentist/patients" : "/admin/patients";
        },
        notifRoute() {
            return this.isDoctorView ? "/dentist/notifications" : "/admin/notification";
        },
        quickActions() {
            if (this.view === "user") return [{ label: "Profile", icon: "mdi-account-circle-outline", to: "/profile" }];
            if (this.isDoctorView) {
                return [
                    { label: "New case", icon: "mdi-plus-circle-outline", to: "/dentist/new-case" },
                    { label: "My patients", icon: "mdi-account-multiple-outline", to: "/dentist/patients" },
                    { label: "My cases", icon: "mdi-clipboard-text-outline", to: "/dentist/cases-list" }
                ];
            }
            const a = [
                { label: "New request", icon: "mdi-plus-circle-outline", to: "/admin/request/new" },
                { label: "New patient", icon: "mdi-account-plus-outline", to: "/admin/patients/add" },
                { label: "Requests", icon: "mdi-clipboard-text-outline", to: "/admin/requests/list" },
                { label: "Patients", icon: "mdi-account-multiple-outline", to: "/admin/patients" }
            ];
            if (this.canManageDoctors) a.push({ label: "Doctors", icon: "mdi-doctor", to: "/admin/doctors" });
            a.push({ label: "Notifications", icon: "mdi-bell-outline", to: "/admin/notification" });
            return a;
        },
        kpis() {
            const r = this.reqs;
            const c = this.counts;
            const month = r.this_month || {};
            const pct = month.change_pct === undefined ? null : month.change_pct;
            if (this.view === "admin") {
                const k = [
                    { label: "Patients", value: c.patients || 0, icon: "mdi-account-multiple-outline", color: "green darken-2", to: "/admin/patients" },
                    { label: "Doctors", value: c.doctors || 0, icon: "mdi-doctor", color: "teal", to: this.canManageDoctors ? "/admin/doctors" : null },
                    { label: "Requests", value: r.total || 0, icon: "mdi-clipboard-text-outline", color: "blue darken-1", to: "/admin/requests/list" },
                    { label: "Awaiting action", value: r.awaiting_action || 0, icon: "mdi-timer-sand", color: "orange darken-2", hint: "Dispatched", to: "/admin/requests/list" },
                    { label: "This month", value: month.current || 0, icon: "mdi-calendar-month-outline", color: "green", changePct: pct },
                    { label: "Delivered", value: r.delivered || 0, icon: "mdi-truck-check-outline", color: "green darken-4" }
                ];
                if (c.users !== undefined) k.push({ label: "Users", value: c.users, icon: "mdi-account-group-outline", color: "indigo", to: this.canManageDoctors ? "/admin/users" : null });
                return k;
            }
            const p = (this.data && this.data.pipeline) || {};
            return [
                { label: "My patients", value: c.patients || 0, icon: "mdi-account-multiple-outline", color: "green darken-2", to: "/dentist/patients" },
                { label: "My cases", value: r.total || 0, icon: "mdi-clipboard-text-outline", color: "blue darken-1", to: "/dentist/cases-list" },
                { label: "In progress", value: p.in_progress || 0, icon: "mdi-progress-clock", color: "orange darken-2", hint: "Accepted + processing" },
                { label: "Ready / delivered", value: p.ready || 0, icon: "mdi-check-all", color: "green darken-4", hint: "Done + delivered" },
                { label: "This month", value: month.current || 0, icon: "mdi-calendar-month-outline", color: "green", changePct: pct }
            ];
        },
        chartPoints() {
            const s = (this.data && this.data.series) || {};
            return this.range === "daily" ? s.daily || [] : s.monthly || [];
        },
        trendItems() {
            return this.chartPoints.map(p => ({ label: this.range === "daily" ? p.date.slice(5) : p.month.slice(2), value: p.count }));
        },
        statusItems() {
            return this.statusOrder.map(s => ({
                label: s,
                value: this.statusCounts[s] || 0,
                color: statusMeta(s).hex,
                to: this.isDoctorView ? { path: "/dentist/cases-list", query: { status: s } } : undefined
            }));
        },
        doctorItems() {
            return this.topDoctors.slice(0, 6).map(d => ({ label: d.name, value: d.count }));
        },
        purposeItems() {
            return this.purposes.slice(0, 7).map(d => ({ label: d.label, value: d.count }));
        },
        notes() {
            return (this.data && this.data.notifications && this.data.notifications.latest) || [];
        },
        unread() {
            return (this.data && this.data.notifications && this.data.notifications.unread_count) || 0;
        }
    },
    created() {
        this.load();
        this.timer = setInterval(() => {
            if (!document.hidden) this.load(false, true);
        }, 60000);
        document.addEventListener("visibilitychange", this.onVisible);
    },
    beforeDestroy() {
        clearInterval(this.timer);
        document.removeEventListener("visibilitychange", this.onVisible);
    },
    methods: {
        meta(s) {
            return statusMeta(s);
        },
        onVisible() {
            if (!document.hidden && Date.now() - this.lastLoad > 60000) this.load(false, true);
        },
        load(manual, silent) {
            if (manual) this.refreshing = true;
            return api
                .get("/dashboard")
                .then(res => {
                    this.data = res.data;
                    this.error = "";
                    this.lastLoad = Date.now();
                    this.updatedAt = new Date().toLocaleTimeString();
                })
                .catch(e => {
                    // keep showing stale data on a silent background failure
                    if (silent && this.data) return;
                    const msg = e && e.response && e.response.data && e.response.data.message;
                    this.error = msg || "Could not load the dashboard. Please check your connection and try again.";
                })
                .then(() => {
                    this.refreshing = false;
                });
        },
        requestLink(r) {
            return this.isDoctorView ? "/dentist/case-details/" + r.rq_num + "/" + r.id : "/admin/request/" + r.id;
        },
        patientLink(p) {
            const n = encodeURIComponent(p.name_en || p.name || "patient");
            return (this.isDoctorView ? "/dentist/patient/" : "/admin/patients/") + n + "/" + p.id;
        },
        openNotification(n) {
            const link = resolveLink(n, this.roles);
            if (link) this.$router.push(link).catch(() => {});
        },
        waiting(h) {
            if (h === null || h === undefined) return "";
            return h >= 48 ? Math.floor(h / 24) + " days" : h + " h";
        },
        fmtDate(iso) {
            return iso ? new Date(iso).toLocaleDateString() : "";
        },
        initial(n) {
            return (n || "?").trim().charAt(0).toUpperCase();
        }
    }
};
</script>

<style lang="scss">
// The dashboard fills one screen on desktops: header, tiles, then a 2-row grid that takes the rest.
.dash2 {
    display: flex;
    flex-direction: column;
    gap: 10px;
    min-width: 0;
}
.dash2-top {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 16px;
    padding: 8px 16px;
    border-radius: 14px;
    color: #fff;
    background: linear-gradient(115deg, #14281e 0%, #1e5b34 60%, #2e7d4f 100%);
}
.dash2-hello {
    flex: 1 1 240px;
    min-width: 0;
    h1 {
        margin: 0;
        font-size: 18px;
        font-weight: 700;
        line-height: 1.3;
        color: #fff;
        span {
            font-weight: 700;
        }
    }
}
.dash2-sub {
    font-size: 12px;
    color: #cfe3d6;
}
.dash2-role {
    margin-inline-start: 8px;
    padding: 0 8px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.15);
    font-size: 10px;
}
.dash2-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}
.dash2-quick.v-btn {
    color: #1e5b34 !important;
}
.dash2-kpis {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 10px;
}
.dash2-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 10px;
}
.dash2-card {
    display: flex;
    flex-direction: column;
    min-width: 0;
    min-height: 260px;
    padding: 8px 12px 10px;
    border: 1px solid var(--gds-line);
    border-radius: 14px;
    background: var(--gds-surface);
    box-shadow: 0 6px 18px rgba(20, 50, 35, 0.07);
    > header {
        display: flex;
        align-items: center;
        gap: 6px;
        min-height: 26px;
        h2 {
            margin: 0;
            font-size: 14px;
            font-weight: 700;
            color: var(--gds-text);
            white-space: nowrap;
        }
        small {
            color: var(--gds-muted);
            font-size: 11px;
        }
    }
}
.dash2-body {
    flex: 1 1 0;
    min-height: 0;
    position: relative;
}
.dash2-scroll {
    overflow-y: auto;
    scrollbar-width: thin;
}
.dash2-empty {
    padding: 24px 8px;
    text-align: center;
    font-size: 12px;
    color: var(--gds-muted);
}
.dash2-row {
    box-sizing: border-box;
    max-width: 100%;
    display: flex;
    align-items: center;
    gap: 8px;
    width: 100%;
    padding: 5px 4px;
    border: 0;
    border-bottom: 1px solid var(--gds-line);
    background: transparent;
    text-align: start;
    color: var(--gds-text) !important;
    text-decoration: none !important;
    cursor: pointer;
    &:hover {
        background: var(--gds-tint);
    }
    i {
        flex: 0 0 4px;
        align-self: stretch;
        border-radius: 3px;
    }
    em {
        flex: 0 0 26px;
        height: 26px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #dcefe3;
        color: #1b6340;
        font-style: normal;
        font-weight: 700;
        font-size: 12px;
    }
}
.dash2-row__main {
    flex: 1 1 auto;
    min-width: 0;
    b,
    small {
        display: block;
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
        line-height: 1.35;
    }
    b {
        font-size: 12.5px;
        font-weight: 600;
        &.is-read {
            font-weight: 400;
        }
    }
    small {
        font-size: 11px;
        color: var(--gds-muted);
    }
}
.dash2-row .v-chip {
    flex: 0 0 auto;
}
.dash2-scroll {
    overflow-x: hidden;
}
.dash2-badge {
    padding: 0 7px;
    border-radius: 999px;
    background: #e53935;
    color: #fff;
    font-size: 11px;
}

@media (min-width: 960px) {
    .dash2-grid {
        grid-template-columns: repeat(12, minmax(0, 1fr));
    }
    .dash2-trend {
        grid-column: span 12;
    }
    .dash2-status,
    .dash2-doctors,
    .dash2-recent,
    .dash2-purposes,
    .dash2-patients,
    .dash2-notes {
        grid-column: span 6;
    }
}

@media (min-width: 1264px) {
    .dash2-trend {
        grid-column: span 6;
    }
    .dash2-status {
        grid-column: span 3;
    }
    .dash2-doctors {
        grid-column: span 3;
    }
    .dash2-recent {
        grid-column: span 4;
    }
    .dash2-purposes {
        grid-column: span 3;
    }
    .dash2-patients {
        grid-column: span 2;
    }
    .dash2-notes {
        grid-column: span 3;
    }
    // doctors have fewer cards
    .dash2--doctor {
        .dash2-trend {
            grid-column: span 8;
        }
        .dash2-status {
            grid-column: span 4;
        }
        .dash2-recent {
            grid-column: span 6;
        }
        .dash2-patients {
            grid-column: span 3;
        }
        .dash2-notes {
            grid-column: span 3;
        }
    }
}

// desktops: the tiles stay on one line
@media (min-width: 1264px) {
    .dash2-kpis {
        grid-template-columns: none;
        grid-auto-flow: column;
        grid-auto-columns: minmax(0, 1fr);
    }
}
// smaller laptops: tighter tiles, and only the two "new" buttons (the rest are in the menu)
@media (min-width: 1264px) and (max-width: 1699px), (min-width: 1264px) and (max-height: 760px) {
    .dash2 {
        gap: 8px;
    }
    .dash2-quick.v-btn:nth-of-type(n + 3) {
        display: none;
    }
    .dash2-kpis {
        gap: 8px;
        .kpi3d {
            gap: 8px;
            padding: 6px 8px;
        }
        .kpi3d__icon {
            flex-basis: 28px;
            height: 28px;
        }
        .kpi3d b {
            font-size: 18px;
        }
        .kpi3d__line small:not(.is-up):not(.is-down) {
            display: none;
        }
    }
    .dash2-top {
        padding: 6px 14px;
    }
    .dash2-grid {
        gap: 8px;
    }
    .dash2-card {
        padding: 6px 10px 8px;
    }
    .d3d__legend {
        font-size: 11px;
        .is-zero {
            display: none;
        }
        .d3d__item {
            padding: 0 2px;
            line-height: 1.35;
        }
        .d3d__name {
            min-width: 56px;
        }
    }
    .b3d__row {
        min-height: 20px;
        font-size: 11px;
    }
    .dash2-row {
        padding: 3px 2px;
    }
}

// one screen: top bar (64) + footer (40) + page padding
@media (min-width: 1264px) and (min-height: 640px) {
    .dash2--admin,
    .dash2--doctor {
        height: calc(100vh - 64px - 40px - 28px);
        .dash2-grid {
            flex: 1 1 0;
            min-height: 0;
            grid-template-rows: minmax(0, 1fr) minmax(0, 1fr);
        }
        .dash2-card {
            min-height: 0;
        }
    }
    // on this page the breadcrumb ("Home") and the floating button only take room
    .gds-page:has(.dash2) {
        padding-top: 12px;
        padding-bottom: 0;
        .gds-crumbs {
            display: none;
        }
        #page-content.gds-content {
            margin-bottom: 12px;
        }
    }
    .gds-shell:has(.dash2) .gds-fab {
        display: none;
    }
}
</style>
