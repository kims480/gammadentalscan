<template>
    <v-container fluid class="notif-page">
        <v-card elevation="2">
            <v-card-title class="flex-wrap">
                <v-icon color="green darken-2" class="mr-2">mdi-bell-outline</v-icon>
                Notifications
                <v-chip v-if="unread > 0" small color="green" dark class="mx-2">{{ unread }} unread</v-chip>
                <v-spacer />
                <v-btn v-if="isDoctor" text small color="green darken-2" to="/profile?tab=notifications">
                    <v-icon left small>mdi-cog-outline</v-icon>Preferences
                </v-btn>
            </v-card-title>

            <v-tabs v-model="tab" color="green darken-2">
                <v-tab>My notifications</v-tab>
                <v-tab v-if="isAdmin">Compose / Broadcast</v-tab>
                <v-tab v-if="isAdmin">All notifications</v-tab>
            </v-tabs>
            <v-divider />

            <v-tabs-items v-model="tab">
                <!-- My notifications -->
                <v-tab-item>
                    <v-row class="px-4 pt-4" dense>
                        <v-col cols="12" sm="6" md="2">
                            <v-select v-model="filters.status" :items="statusItems" label="Status" dense outlined hide-details />
                        </v-col>
                        <v-col cols="12" sm="6" md="2">
                            <v-select v-model="filters.type" :items="typeItems" label="Type" dense outlined hide-details />
                        </v-col>
                        <v-col cols="6" md="2">
                            <v-text-field v-model="filters.from" type="date" label="From" dense outlined hide-details />
                        </v-col>
                        <v-col cols="6" md="2">
                            <v-text-field v-model="filters.to" type="date" label="To" dense outlined hide-details />
                        </v-col>
                        <v-col cols="12" md="4">
                            <v-text-field v-model="filters.q" label="Search" prepend-inner-icon="mdi-magnify" dense outlined
                                hide-details clearable />
                        </v-col>
                    </v-row>

                    <div class="d-flex flex-wrap align-center px-4 py-2">
                        <v-btn small text :disabled="!selected.length" @click="bulk('read')">
                            <v-icon left small>mdi-email-open-outline</v-icon>Mark read
                        </v-btn>
                        <v-btn small text :disabled="!selected.length" @click="bulk('unread')">
                            <v-icon left small>mdi-email-outline</v-icon>Mark unread
                        </v-btn>
                        <v-btn small text color="red" :disabled="!selected.length" @click="bulkDelete">
                            <v-icon left small>mdi-delete-outline</v-icon>Delete
                        </v-btn>
                        <v-spacer />
                        <v-btn small outlined color="green darken-2" class="mr-2" :disabled="unread === 0" @click="markAll">
                            Mark all as read
                        </v-btn>
                        <v-btn small outlined color="red" @click="deleteRead">Delete all read</v-btn>
                    </div>

                    <v-data-table
                        v-model="selected"
                        :headers="headers"
                        :items="items"
                        :options.sync="options"
                        :server-items-length="total"
                        :loading="loading"
                        :footer-props="{ 'items-per-page-options': [10, 25, 50] }"
                        item-key="id"
                        show-select
                        mobile-breakpoint="700"
                    >
                        <template v-slot:item.type="{ item }">
                            <v-icon :color="meta(item).color">{{ meta(item).icon }}</v-icon>
                        </template>
                        <template v-slot:item.title="{ item }">
                            <span :class="{ 'font-weight-bold': !item.read }">{{ item.title }}</span>
                        </template>
                        <template v-slot:item.body="{ item }">
                            <div class="body-cell" :class="{ expanded: expanded[item.id] }" @click="$set(expanded, item.id, !expanded[item.id])">
                                {{ item.body }}
                            </div>
                        </template>
                        <template v-slot:item.related="{ item }">
                            <a v-if="item.request_id" href="#" @click.prevent="open(item)">{{ item.rq_num || "#" + item.request_id }}</a><div v-if="item.patient" class="caption"><bdi>{{ item.patient }}</bdi></div>
                            <span v-else class="grey--text">-</span>
                        </template>
                        <template v-slot:item.created_at="{ item }">{{ fmt(item.created_at) }}</template>
                        <template v-slot:item.read="{ item }">
                            <v-chip x-small :color="item.read ? 'grey lighten-2' : 'green'" :dark="!item.read">
                                {{ item.read ? "Read" : "Unread" }}
                            </v-chip>
                        </template>
                        <template v-slot:item.actions="{ item }">
                            <v-tooltip v-if="item.link" bottom>
                                <template v-slot:activator="{ on }">
                                    <v-btn icon small v-on="on" @click="open(item)"><v-icon small>mdi-open-in-new</v-icon></v-btn>
                                </template>
                                <span>Open</span>
                            </v-tooltip>
                            <v-tooltip bottom>
                                <template v-slot:activator="{ on }">
                                    <v-btn icon small v-on="on" @click="bulkOne(item, item.read ? 'unread' : 'read')">
                                        <v-icon small>{{ item.read ? "mdi-email-outline" : "mdi-email-open-outline" }}</v-icon>
                                    </v-btn>
                                </template>
                                <span>{{ item.read ? "Mark unread" : "Mark read" }}</span>
                            </v-tooltip>
                            <v-tooltip bottom>
                                <template v-slot:activator="{ on }">
                                    <v-btn icon small color="red" v-on="on" @click="bulkOne(item, 'delete')">
                                        <v-icon small>mdi-delete-outline</v-icon>
                                    </v-btn>
                                </template>
                                <span>Delete</span>
                            </v-tooltip>
                        </template>
                        <template v-slot:no-data>
                            <div class="pa-6 grey--text">You&#39;re all caught up</div>
                        </template>
                    </v-data-table>
                </v-tab-item>

                <!-- Compose -->
                <v-tab-item v-if="isAdmin">
                    <v-form ref="composeForm" class="pa-4" @submit.prevent="send">
                        <v-row>
                            <v-col cols="12" md="6">
                                <v-text-field v-model="compose.title" label="Title" outlined dense counter="200"
                                    :rules="[v => !!v || 'Title is required']" :error-messages="cerr('title')" />
                                <v-textarea v-model="compose.body" label="Message" outlined dense rows="3" counter="250"
                                    :error-messages="cerr('body')" />
                                <v-text-field v-model="compose.link" label="Link (optional, e.g. /admin/request/12)" outlined dense
                                    :error-messages="cerr('link')" />
                            </v-col>
                            <v-col cols="12" md="6">
                                <v-select v-model="compose.roles" :items="roleItems" label="Send to roles" multiple chips
                                    small-chips outlined dense :error-messages="cerr('roles')" />
                                <v-autocomplete v-model="compose.user_ids" :items="users" item-text="name" item-value="id"
                                    label="And / or specific users" multiple chips small-chips outlined dense
                                    :loading="usersLoading" />
                                <v-btn type="submit" color="green darken-2" dark :loading="sending">
                                    <v-icon left>mdi-send</v-icon>Send notification
                                </v-btn>
                            </v-col>
                        </v-row>
                    </v-form>
                </v-tab-item>

                <!-- All -->
                <v-tab-item v-if="isAdmin">
                    <div class="px-4 pt-4">
                        <v-autocomplete v-model="allUser" :items="users" item-text="name" item-value="id" label="Filter by recipient"
                            clearable dense outlined hide-details style="max-width: 360px" />
                    </div>
                    <v-data-table
                        :headers="allHeaders"
                        :items="allItems"
                        :options.sync="allOptions"
                        :server-items-length="allTotal"
                        :loading="allLoading"
                        :footer-props="{ 'items-per-page-options': [10, 25, 50] }"
                        mobile-breakpoint="700"
                    >
                        <template v-slot:item.type="{ item }">
                            <v-icon :color="meta(item).color">{{ meta(item).icon }}</v-icon>
                        </template>
                        <template v-slot:item.created_at="{ item }">{{ fmt(item.created_at) }}</template>
                        <template v-slot:item.read="{ item }">
                            <v-chip x-small :color="item.read ? 'grey lighten-2' : 'green'" :dark="!item.read">
                                {{ item.read ? "Read" : "Unread" }}
                            </v-chip>
                        </template>
                        <template v-slot:item.actions="{ item }">
                            <v-tooltip bottom>
                                <template v-slot:activator="{ on }">
                                    <v-btn icon small color="red" v-on="on" @click="adminDelete(item)">
                                        <v-icon small>mdi-delete-outline</v-icon>
                                    </v-btn>
                                </template>
                                <span>Delete</span>
                            </v-tooltip>
                        </template>
                    </v-data-table>
                </v-tab-item>
            </v-tabs-items>
        </v-card>
        <v-snackbar v-model="snack.show" :color="snack.color" top timeout="3500">{{ snack.text }}</v-snackbar>
    </v-container>
</template>

<script>
import api, { typeMeta, resolveLink } from "@/services/PlainApi";

export default {
    name: "NotificationsPage",
    metaInfo: { title: "Notifications" },
    data() {
        return {
            tab: 0,
            filters: { status: "all", type: "", from: "", to: "", q: "" },
            statusItems: [
                { text: "All", value: "all" },
                { text: "Unread", value: "unread" },
                { text: "Read", value: "read" }
            ],
            typeItems: [
                { text: "All types", value: "" },
                { text: "New request", value: "new_request" },
                { text: "Status change", value: "status_change" },
                { text: "Message", value: "message" },
                { text: "System", value: "system" }
            ],
            headers: [
                { text: "", value: "type", sortable: false, width: 40 },
                { text: "Title", value: "title", sortable: false },
                { text: "Message", value: "body", sortable: false },
                { text: "Related", value: "related", sortable: false },
                { text: "Created", value: "created_at", sortable: false },
                { text: "Status", value: "read", sortable: false },
                { text: "", value: "actions", sortable: false, align: "end" }
            ],
            items: [],
            total: 0,
            unread: 0,
            loading: false,
            options: { page: 1, itemsPerPage: 10 },
            selected: [],
            expanded: {},
            searchTimer: null,
            // compose
            compose: { title: "", body: "", link: "", roles: [], user_ids: [] },
            composeErrors: {},
            roleItems: ["ADMIN", "DOCTOR", "USER", "SUPER_ADMIN", "DEVELOPER"],
            users: [],
            usersLoading: false,
            sending: false,
            // all
            allHeaders: [
                { text: "", value: "type", sortable: false, width: 40 },
                { text: "Recipient", value: "user_name", sortable: false },
                { text: "Title", value: "title", sortable: false },
                { text: "Message", value: "body", sortable: false },
                { text: "Created", value: "created_at", sortable: false },
                { text: "Status", value: "read", sortable: false },
                { text: "", value: "actions", sortable: false, align: "end" }
            ],
            allItems: [],
            allTotal: 0,
            allLoading: false,
            allOptions: { page: 1, itemsPerPage: 10 },
            allUser: null,
            allLoaded: false,
            snack: { show: false, text: "", color: "success" }
        };
    },
    computed: {
        roles() {
            try {
                return this.$store.getters["userPermissions"] || [];
            } catch (e) {
                return [];
            }
        },
        isAdmin() {
            return this.roles.some(r => ["ADMIN", "SUPER_ADMIN", "DEVELOPER"].indexOf(r) > -1);
        },
        isDoctor() {
            return this.roles.indexOf("DOCTOR") > -1;
        }
    },
    watch: {
        options: {
            handler() {
                this.load();
            },
            deep: true
        },
        "filters.status"() {
            this.resetAndLoad();
        },
        "filters.type"() {
            this.resetAndLoad();
        },
        "filters.from"() {
            this.resetAndLoad();
        },
        "filters.to"() {
            this.resetAndLoad();
        },
        "filters.q"() {
            clearTimeout(this.searchTimer);
            this.searchTimer = setTimeout(this.resetAndLoad, 400);
        },
        allOptions: {
            handler() {
                if (this.allLoaded) this.loadAll();
            },
            deep: true
        },
        allUser() {
            this.allOptions.page = 1;
            if (this.allLoaded) this.loadAll();
        },
        tab(v) {
            if (this.isAdmin && v === 2 && !this.allLoaded) {
                this.allLoaded = true;
                this.loadAll();
            }
            if (this.isAdmin && v > 0 && !this.users.length) this.loadUsers();
        }
    },
    beforeDestroy() {
        clearTimeout(this.searchTimer);
    },
    methods: {
        meta(n) {
            return typeMeta(n.type);
        },
        fmt(iso) {
            return iso ? new Date(iso).toLocaleString() : "";
        },
        cerr(f) {
            return this.composeErrors[f] || [];
        },
        notify(text, color = "success") {
            this.snack = { show: true, text, color };
        },
        resetAndLoad() {
            if (this.options.page !== 1) this.options.page = 1;
            else this.load();
        },
        async load() {
            this.loading = true;
            try {
                const { data } = await api.get("/notifications", {
                    params: {
                        page: this.options.page,
                        per_page: this.options.itemsPerPage > 0 ? this.options.itemsPerPage : 10,
                        status: this.filters.status,
                        type: this.filters.type || undefined,
                        q: this.filters.q || undefined,
                        from: this.filters.from || undefined,
                        to: this.filters.to || undefined
                    }
                });
                this.items = data.data;
                this.total = data.meta.total;
                this.unread = data.unread_count;
                this.selected = [];
            } catch (e) {
                this.notify("Could not load notifications", "error");
            } finally {
                this.loading = false;
            }
        },
        open(n) {
            const target = resolveLink(n, this.roles);
            if (!n.read) this.bulkOne(n, "read");
            if (target) this.$router.push(target).catch(() => {});
        },
        async bulkRequest(action, ids) {
            try {
                await api.post("/notifications/bulk", { action, ids });
                await this.load();
            } catch (e) {
                this.notify("Action failed", "error");
            }
        },
        bulk(action) {
            this.bulkRequest(action, this.selected.map(s => s.id));
        },
        bulkOne(item, action) {
            this.bulkRequest(action, [item.id]);
        },
        async confirm(title, text) {
            if (!this.$swal) return window.confirm(title);
            const r = await this.$swal({
                title,
                text,
                icon: "warning",
                showCancelButton: true,
                confirmButtonColor: "#2e7d32",
                confirmButtonText: "Yes"
            });
            return !!(r && r.isConfirmed);
        },
        async bulkDelete() {
            if (await this.confirm("Delete selected notifications?", "This cannot be undone.")) this.bulk("delete");
        },
        async markAll() {
            try {
                await api.post("/notifications/mark-all-read");
                this.load();
            } catch (e) {
                this.notify("Action failed", "error");
            }
        },
        async deleteRead() {
            if (!(await this.confirm("Delete all read notifications?", "This cannot be undone."))) return;
            try {
                await api.post("/notifications/delete-read");
                this.load();
            } catch (e) {
                this.notify("Action failed", "error");
            }
        },
        async loadUsers() {
            this.usersLoading = true;
            try {
                const { data } = await api.get("/get-users");
                this.users = (data.users || []).map(u => ({ id: u.id, name: u.name }));
            } catch (e) {
                // ignore
            } finally {
                this.usersLoading = false;
            }
        },
        async send() {
            if (!this.$refs.composeForm.validate()) return;
            this.sending = true;
            this.composeErrors = {};
            try {
                const { data } = await api.post("/notifications", this.compose);
                this.notify("Sent to " + data.recipients + " recipient(s)");
                this.compose = { title: "", body: "", link: "", roles: [], user_ids: [] };
                this.$refs.composeForm.resetValidation();
                if (this.allLoaded) this.loadAll();
            } catch (e) {
                const r = e.response;
                if (r && r.status === 422) this.composeErrors = r.data.errors || {};
                this.notify(r && r.status === 403 ? "Not authorized" : "Could not send", "error");
            } finally {
                this.sending = false;
            }
        },
        async loadAll() {
            this.allLoading = true;
            try {
                const { data } = await api.get("/notifications/all", {
                    params: {
                        page: this.allOptions.page,
                        per_page: this.allOptions.itemsPerPage > 0 ? this.allOptions.itemsPerPage : 10,
                        user_id: this.allUser || undefined
                    }
                });
                this.allItems = data.data;
                this.allTotal = data.meta.total;
            } catch (e) {
                this.notify("Could not load notifications", "error");
            } finally {
                this.allLoading = false;
            }
        },
        async adminDelete(item) {
            if (!(await this.confirm("Delete this notification?", ""))) return;
            try {
                await api.delete("/notifications/" + item.id);
                this.loadAll();
            } catch (e) {
                this.notify("Delete failed", "error");
            }
        }
    }
};
</script>

<style lang="scss" scoped>
.body-cell {
    max-width: 320px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    cursor: pointer;
    &.expanded {
        white-space: normal;
    }
}
</style>
