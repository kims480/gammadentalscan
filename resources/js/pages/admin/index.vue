<template>
    <div class="dash pa-2 pa-sm-4">
        <!-- Header -->
        <v-card class="dash-hero rounded-lg mb-4" elevation="2" dark>
            <v-card-text class="d-flex flex-wrap align-center">
                <div class="flex-grow-1 me-4 mb-2 mb-sm-0">
                    <div class="text-h5 text-sm-h4 font-weight-bold">
                        {{ greeting }}<span v-if="userName">, {{ userName }}</span>
                    </div>
                    <div class="mt-1 d-flex flex-wrap align-center">
                        <v-chip v-for="r in shownRoles" :key="r" small label outlined class="me-1 mb-1">{{ r }}</v-chip>
                        <span class="body-2 ms-1 mb-1">
                            <v-icon small dark class="me-1">mdi-calendar-today</v-icon>{{ today }}
                        </span>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-center">
                    <v-btn
                        v-for="a in quickActions"
                        :key="a.label"
                        :to="a.to"
                        small
                        depressed
                        color="white"
                        class="green--text text--darken-3 me-2 mb-1"
                    >
                        <v-icon small left>{{ a.icon }}</v-icon>{{ a.label }}
                    </v-btn>
                    <v-tooltip bottom>
                        <template v-slot:activator="{ on }">
                            <v-btn icon dark v-on="on" :loading="refreshing" aria-label="Refresh dashboard" @click="load(true)">
                                <v-icon>mdi-refresh</v-icon>
                            </v-btn>
                        </template>
                        <span>Refresh now{{ updatedAt ? " (updated " + updatedAt + ")" : "" }}</span>
                    </v-tooltip>
                </div>
            </v-card-text>
        </v-card>

        <v-alert v-if="error" type="error" outlined dense border="left" class="mb-4">
            <div class="d-flex align-center">
                <span class="flex-grow-1">{{ error }}</span>
                <v-btn small outlined color="error" @click="load(true)">Retry</v-btn>
            </div>
        </v-alert>

        <!-- Loading skeleton -->
        <div v-if="!data && !error">
            <v-row>
                <v-col v-for="n in 4" :key="n" cols="6" md="3">
                    <v-skeleton-loader type="list-item-avatar-two-line" class="rounded-lg"></v-skeleton-loader>
                </v-col>
            </v-row>
            <v-row>
                <v-col cols="12" md="8"><v-skeleton-loader type="image" class="rounded-lg"></v-skeleton-loader></v-col>
                <v-col cols="12" md="4"><v-skeleton-loader type="image" class="rounded-lg"></v-skeleton-loader></v-col>
            </v-row>
            <v-skeleton-loader type="table" class="rounded-lg"></v-skeleton-loader>
        </div>

        <template v-if="data">
            <!-- USER VIEW -->
            <template v-if="view === 'user'">
                <v-row>
                    <v-col cols="12" md="7">
                        <v-card class="rounded-lg" elevation="1" height="100%">
                            <v-card-text class="text-center py-8">
                                <v-icon size="64" color="green darken-2">mdi-hand-wave-outline</v-icon>
                                <div class="text-h6 mt-3">Welcome to Gamma Dental Scan</div>
                                <p class="grey--text text--darken-1 mt-2 mb-4">
                                    Your account does not have clinical access yet. You can review your notifications and manage your profile here.
                                </p>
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

            <!-- ADMIN + DOCTOR VIEW -->
            <template v-else>
                <!-- Doctor pipeline -->
                <v-card v-if="view === 'doctor'" class="rounded-lg mb-4" elevation="1">
                    <v-card-title class="subtitle-1 font-weight-bold pb-0">My cases</v-card-title>
                    <v-card-text>
                        <div class="dash-pipeline d-flex">
                            <router-link
                                v-for="s in statusOrder"
                                :key="s"
                                :to="{ path: '/dentist/cases-list', query: { status: s } }"
                                class="dash-tile rounded-lg text-center me-2"
                                :style="{ borderColor: meta(s).hex }"
                                :title="'Show ' + s + ' cases'"
                            >
                                <v-icon :color="meta(s).color" small>{{ meta(s).icon }}</v-icon>
                                <div class="text-h6 font-weight-bold">{{ statusCounts[s] || 0 }}</div>
                                <div class="caption grey--text text--darken-1">{{ s }}</div>
                            </router-link>
                        </div>
                    </v-card-text>
                </v-card>

                <!-- KPIs -->
                <v-row>
                    <v-col v-for="k in kpis" :key="k.label" cols="6" sm="4" :lg="view === 'admin' ? 2 : true">
                        <kpi-card v-bind="k" />
                    </v-col>
                </v-row>

                <!-- Needs attention (admin) -->
                <v-card v-if="view === 'admin' && attention.length" class="rounded-lg mb-4 dash-attention" elevation="1">
                    <v-card-title class="subtitle-1 font-weight-bold">
                        <v-icon color="orange darken-2" class="me-2">mdi-alert-circle-outline</v-icon>Needs attention
                        <v-chip small class="ms-2" color="orange" dark>{{ attention.length }}</v-chip>
                    </v-card-title>
                    <v-card-subtitle class="pb-0">Requests still waiting to be accepted for more than 24 hours.</v-card-subtitle>
                    <v-list dense>
                        <v-list-item v-for="r in attention" :key="r.id" :to="requestLink(r)">
                            <v-list-item-content>
                                <v-list-item-title>#{{ r.rq_num }} &middot; {{ r.patient_name || "Unknown patient" }}</v-list-item-title>
                                <v-list-item-subtitle>
                                    Dr. {{ r.doctor_name || "-" }} &middot; waiting {{ waiting(r.hours_waiting) }}
                                </v-list-item-subtitle>
                            </v-list-item-content>
                            <v-list-item-action>
                                <v-btn small outlined color="green darken-2" :to="requestLink(r)">Open</v-btn>
                            </v-list-item-action>
                        </v-list-item>
                    </v-list>
                </v-card>

                <!-- Charts -->
                <v-row>
                    <v-col cols="12" md="8">
                        <v-card class="rounded-lg" elevation="1" height="100%">
                            <v-card-title class="subtitle-1 font-weight-bold">
                                {{ view === "admin" ? "Requests" : "My requests" }} &ndash; {{ range === "daily" ? "last 30 days" : "last 12 months" }}
                                <v-spacer></v-spacer>
                                <v-btn-toggle v-model="range" mandatory dense color="green darken-2">
                                    <v-btn small value="daily" title="Last 30 days">30 days</v-btn>
                                    <v-btn small value="monthly" title="Last 12 months">12 months</v-btn>
                                </v-btn-toggle>
                            </v-card-title>
                            <v-card-text>
                                <apexchart type="area" height="280" width="100%" :options="lineOptions" :series="lineSeries" />
                            </v-card-text>
                        </v-card>
                    </v-col>
                    <v-col cols="12" md="4">
                        <v-card class="rounded-lg" elevation="1" height="100%">
                            <v-card-title class="subtitle-1 font-weight-bold">Requests by status</v-card-title>
                            <v-card-text>
                                <div v-if="!totalRequests" class="text-center grey--text py-10">
                                    <v-icon size="40" color="grey lighten-1">mdi-chart-donut</v-icon>
                                    <div class="mt-2">No requests yet.</div>
                                </div>
                                <apexchart v-else type="donut" height="280" width="100%" :options="donutOptions" :series="donutSeries" />
                            </v-card-text>
                        </v-card>
                    </v-col>
                </v-row>

                <v-row v-if="view === 'admin'">
                    <v-col cols="12" md="6">
                        <v-card class="rounded-lg" elevation="1" height="100%">
                            <v-card-title class="subtitle-1 font-weight-bold">Top doctors</v-card-title>
                            <v-card-text>
                                <div v-if="!topDoctors.length" class="text-center grey--text py-8">No doctor activity yet.</div>
                                <apexchart v-else type="bar" :height="Math.max(160, topDoctors.length * 52)" width="100%" :options="doctorsOptions" :series="doctorsSeries" />
                            </v-card-text>
                        </v-card>
                    </v-col>
                    <v-col cols="12" md="6">
                        <v-card class="rounded-lg" elevation="1" height="100%">
                            <v-card-title class="subtitle-1 font-weight-bold">Top purposes <span class="caption grey--text ms-2">last 12 months</span></v-card-title>
                            <v-card-text>
                                <div v-if="!purposes.length" class="text-center grey--text py-8">No purpose data available.</div>
                                <apexchart v-else type="bar" :height="Math.max(160, purposes.length * 40)" width="100%" :options="purposesOptions" :series="purposesSeries" />
                            </v-card-text>
                        </v-card>
                    </v-col>
                </v-row>

                <!-- Tables -->
                <v-row>
                    <v-col cols="12" lg="8">
                        <v-card class="rounded-lg" elevation="1" height="100%">
                            <v-card-title class="subtitle-1 font-weight-bold">
                                {{ view === "admin" ? "Recent requests" : "Recent cases" }}
                                <v-spacer></v-spacer>
                                <v-btn small text color="green darken-2" :to="listRoute">View all</v-btn>
                            </v-card-title>
                            <div v-if="!recent.length" class="text-center grey--text pa-8">
                                <v-icon size="40" color="grey lighten-1">mdi-file-document-outline</v-icon>
                                <div class="mt-2">No requests yet. Create the first one with the "{{ isDoctorView ? "New case" : "New request" }}" button.</div>
                            </div>
                            <v-simple-table v-else dense>
                                <thead>
                                    <tr>
                                        <th class="text-start">#</th>
                                        <th class="text-start">Patient</th>
                                        <th v-if="view === 'admin'" class="text-start d-none d-sm-table-cell">Doctor</th>
                                        <th class="text-start">Status</th>
                                        <th class="text-start d-none d-sm-table-cell">Date</th>
                                        <th class="text-end"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="r in recent" :key="r.id">
                                        <td>{{ r.rq_num }}</td>
                                        <td>{{ r.patient_name || "-" }}</td>
                                        <td v-if="view === 'admin'" class="d-none d-sm-table-cell">{{ r.doctor_name || "-" }}</td>
                                        <td><status-chip :status="r.status" /></td>
                                        <td class="d-none d-sm-table-cell">{{ fmtDate(r.created_at) }}</td>
                                        <td class="text-end">
                                            <v-btn icon small :to="requestLink(r)" title="Open request" aria-label="Open request">
                                                <v-icon small>mdi-open-in-new</v-icon>
                                            </v-btn>
                                        </td>
                                    </tr>
                                </tbody>
                            </v-simple-table>
                        </v-card>
                    </v-col>
                    <v-col cols="12" lg="4">
                        <v-card class="rounded-lg" elevation="1" height="100%">
                            <v-card-title class="subtitle-1 font-weight-bold">
                                {{ view === "admin" ? "Recent patients" : "My recent patients" }}
                                <v-spacer></v-spacer>
                                <v-btn small text color="green darken-2" :to="patientsRoute">View all</v-btn>
                            </v-card-title>
                            <div v-if="!patients.length" class="text-center grey--text pa-8">
                                <v-icon size="40" color="grey lighten-1">mdi-account-multiple-outline</v-icon>
                                <div class="mt-2">No patients yet.</div>
                            </div>
                            <v-list v-else dense>
                                <v-list-item v-for="p in patients" :key="p.id" :to="patientLink(p)">
                                    <v-list-item-avatar color="green lighten-4" size="34">
                                        <span class="green--text text--darken-3 font-weight-bold">{{ initial(p.name) }}</span>
                                    </v-list-item-avatar>
                                    <v-list-item-content>
                                        <v-list-item-title>{{ p.name || "Unnamed" }}</v-list-item-title>
                                        <v-list-item-subtitle>{{ fmtDate(p.created_at) }}</v-list-item-subtitle>
                                    </v-list-item-content>
                                </v-list-item>
                            </v-list>
                        </v-card>
                    </v-col>
                </v-row>

                <v-row>
                    <v-col cols="12">
                        <notif-card :data="data.notifications" :to="notifRoute" @open="openNotification" />
                    </v-col>
                </v-row>
            </template>
        </template>
    </div>
</template>

<script>
import api, { resolveLink } from "@/services/PlainApi";
import KpiCard from "@/components/dashboard/KpiCard.vue";
import StatusChip from "@/components/dashboard/StatusChip.vue";
import NotifCard from "@/components/dashboard/NotifCard.vue";
import { STATUS_ORDER, statusMeta } from "@/components/dashboard/statusMeta";

const GREEN = "#138012";

export default {
    name: "DashboardHome",
    components: { KpiCard, StatusChip, NotifCard },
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
        fallbackView() {
            const r = this.roles;
            if (r.some(x => ["SUPER_ADMIN", "DEVELOPER", "ADMIN"].indexOf(x) > -1)) return "admin";
            return r.indexOf("DOCTOR") > -1 ? "doctor" : "user";
        },
        isRtl() {
            return !!(this.$vuetify && this.$vuetify.rtl);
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
        totalRequests() {
            return this.statusOrder.reduce((a, s) => a + (this.statusCounts[s] || 0), 0);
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
        lineSeries() {
            return [{ name: "Requests", data: this.chartPoints.map(p => p.count) }];
        },
        lineOptions() {
            const cats = this.chartPoints.map(p => (this.range === "daily" ? p.date.slice(5) : p.month));
            const max = Math.max(0, ...this.chartPoints.map(p => p.count));
            return {
                chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: "inherit" },
                colors: [GREEN],
                stroke: { curve: "smooth", width: 2 },
                fill: { type: "gradient", gradient: { shadeIntensity: 1, opacityFrom: 0.4, opacityTo: 0.05, stops: [0, 95, 100] } },
                dataLabels: { enabled: false },
                xaxis: { categories: cats, tickAmount: this.range === "daily" ? 10 : undefined, labels: { rotate: 0, hideOverlappingLabels: true }, tooltip: { enabled: false } },
                yaxis: { min: 0, max: max < 4 ? 4 : undefined, forceNiceScale: true, labels: { formatter: v => Math.round(v) }, opposite: this.isRtl },
                grid: { borderColor: "#e0e0e0", strokeDashArray: 3 },
                noData: { text: "No data" },
                tooltip: { y: { formatter: v => v + " request" + (v === 1 ? "" : "s") } }
            };
        },
        donutSeries() {
            return this.statusOrder.map(s => this.statusCounts[s] || 0);
        },
        donutOptions() {
            return {
                chart: { fontFamily: "inherit" },
                labels: this.statusOrder,
                colors: this.statusOrder.map(s => statusMeta(s).hex),
                legend: { position: "bottom", horizontalAlign: "center" },
                dataLabels: { enabled: false },
                stroke: { width: 1 },
                plotOptions: {
                    pie: { donut: { size: "68%", labels: { show: true, total: { show: true, label: "Total", formatter: () => this.totalRequests } } } }
                }
            };
        },
        doctorsSeries() {
            return [{ name: "Requests", data: this.topDoctors.map(d => d.count) }];
        },
        doctorsOptions() {
            return this.barOptions(this.topDoctors.map(d => d.name), "#138012");
        },
        purposesSeries() {
            return [{ name: "Requests", data: this.purposes.map(d => d.count) }];
        },
        purposesOptions() {
            return this.barOptions(this.purposes.map(d => d.label), "#4caf50");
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
        barOptions(categories, color) {
            return {
                chart: { toolbar: { show: false }, fontFamily: "inherit" },
                plotOptions: { bar: { horizontal: true, borderRadius: 4, barHeight: "60%" } },
                colors: [color],
                dataLabels: { enabled: true },
                xaxis: { categories, labels: { formatter: v => Math.round(v) } },
                yaxis: { opposite: this.isRtl },
                grid: { borderColor: "#e0e0e0", strokeDashArray: 3 },
                legend: { show: false }
            };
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

<style lang="scss" scoped>
.dash {
    background: #e8f5e9;
    min-height: 100%;
}
.dash-hero {
    background: linear-gradient(135deg, #138012 0%, #4caf50 100%) !important;
}
.dash-pipeline {
    overflow-x: auto;
    padding-bottom: 4px;
}
.dash-tile {
    flex: 1 0 96px;
    border: 2px solid;
    padding: 10px 6px;
    background: #fff;
    text-decoration: none;
    color: inherit;
    transition: transform 0.15s, box-shadow 0.15s;
    &:hover {
        transform: translateY(-2px);
        box-shadow: 0 3px 8px rgba(0, 0, 0, 0.15);
    }
}
.dash-attention {
    border-inline-start: 4px solid #fb8c00;
}
</style>
