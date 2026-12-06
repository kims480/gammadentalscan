<template>
    <div class="gds-page msg-page">
        <gds-page-header
            title="Messages"
            subtitle="Internal messages between team members"
            icon="mdi-email-outline"
            :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Messages' }]"
        >
            <template #actions>
                <v-btn outlined :loading="loading" @click="load">
                    <v-icon left>mdi-refresh</v-icon>Refresh
                </v-btn>
            </template>
        </gds-page-header>

        <div v-if="loading && !messages.length" class="gds-card pa-4">
            <gds-skeleton type="lines" :rows="6" />
        </div>
        <div v-else-if="error" class="gds-card pa-4">
            <gds-error-state :error="error" @retry="load" />
        </div>
        <div v-else class="gds-card msg-shell" :class="{ 'msg-shell--detail': !!selected }">
            <!-- list pane -->
            <section class="msg-list" aria-label="Message list">
                <div class="msg-list__tools">
                    <v-text-field
                        v-model="search"
                        outlined
                        dense
                        hide-details
                        clearable
                        label="Search messages"
                        prepend-inner-icon="mdi-magnify"
                        class="msg-search"
                    />
                    <v-chip-group v-model="folder" mandatory active-class="primary--text" class="mt-2">
                        <v-chip v-for="f in folders" :key="f.value" :value="f.value" filter outlined>
                            {{ f.text }}
                            <span class="msg-count">{{ f.count }}</span>
                        </v-chip>
                    </v-chip-group>
                </div>
                <v-divider />

                <div v-if="!filtered.length" class="pa-4">
                    <gds-empty-state
                        icon="mdi-email-open-outline"
                        :title="messages.length ? 'No messages match' : 'No messages yet'"
                        :text="messages.length ? 'Try a different search or folder.' : 'Messages sent to or from your team will show up here.'"
                        compact
                    />
                </div>
                <ul v-else class="msg-items" role="listbox" aria-label="Messages">
                    <li v-for="m in filtered" :key="m.id" role="option" :aria-selected="selected && selected.id === m.id ? 'true' : 'false'">
                        <button
                            type="button"
                            class="msg-item"
                            :class="{ 'is-active': selected && selected.id === m.id }"
                            @click="selected = m"
                        >
                            <v-avatar size="40" color="green lighten-5" class="msg-item__avatar">
                                <span class="green--text text--darken-3 font-weight-bold">{{ initials(counterpart(m)) }}</span>
                            </v-avatar>
                            <span class="msg-item__body">
                                <span class="msg-item__top">
                                    <span class="msg-item__who">{{ counterpart(m) }}</span>
                                    <span class="msg-item__date">{{ shortDate(m.created_at) }}</span>
                                </span>
                                <span class="msg-item__subject">{{ m.name || "(No subject)" }}</span>
                                <span class="msg-item__snippet">{{ m.details }}</span>
                            </span>
                        </button>
                    </li>
                </ul>
            </section>

            <!-- detail pane -->
            <section class="msg-detail" aria-live="polite">
                <template v-if="selected">
                    <div class="msg-detail__bar">
                        <v-btn icon class="msg-back" aria-label="Back to messages" title="Back to messages" @click="selected = null">
                            <v-icon>{{ $vuetify.rtl ? "mdi-arrow-right" : "mdi-arrow-left" }}</v-icon>
                        </v-btn>
                        <h2 class="msg-detail__title">{{ selected.name || "(No subject)" }}</h2>
                    </div>
                    <div class="msg-detail__meta">
                        <v-avatar size="44" color="green lighten-5">
                            <span class="green--text text--darken-3 font-weight-bold">{{ initials(personName(selected.msg_from)) }}</span>
                        </v-avatar>
                        <div class="msg-detail__people">
                            <div class="font-weight-medium">{{ personName(selected.msg_from) }}</div>
                            <div class="gds-caption">To: {{ personName(selected.msg_to) }}</div>
                        </div>
                        <gds-chip :variant="isMine(selected) ? 'info' : 'success'" :label="isMine(selected) ? 'Sent' : 'Received'" />
                    </div>
                    <div class="gds-caption mb-4">{{ longDate(selected.created_at) }}</div>
                    <p class="msg-detail__text">{{ selected.details || "This message has no text." }}</p>
                </template>
                <gds-empty-state
                    v-else
                    icon="mdi-email-search-outline"
                    title="Select a message"
                    text="Pick a message from the list to read it."
                />
            </section>
        </div>

        <v-alert v-if="!loading && !error" text type="info" dense class="mt-4" icon="mdi-information-outline">
            This inbox is read-only for now. Sending and deleting messages from the dashboard is not available yet;
            use Notifications to reach your team.
            <v-btn text small color="primary" to="/admin/notification" class="ms-1">Open notifications</v-btn>
        </v-alert>
    </div>
</template>

<script>
import api from "@/services/PlainApi";
import { friendlyError } from "@/utils/friendlyError";

export default {
    name: "AdminMessages",
    data() {
        return {
            messages: [],
            users: {},
            loading: false,
            error: null,
            search: "",
            folder: "all",
            selected: null
        };
    },
    computed: {
        meId() {
            try {
                const u = this.$store.getters.userInfo;
                return u && u.id ? Number(u.id) : null;
            } catch (e) {
                return null;
            }
        },
        folders() {
            return [
                { value: "all", text: "All", count: this.messages.length },
                { value: "in", text: "Received", count: this.messages.filter(m => !this.isMine(m)).length },
                { value: "out", text: "Sent", count: this.messages.filter(m => this.isMine(m)).length }
            ];
        },
        filtered() {
            const q = (this.search || "").toLowerCase().trim();
            return this.messages
                .filter(m => {
                    if (this.folder === "in" && this.isMine(m)) return false;
                    if (this.folder === "out" && !this.isMine(m)) return false;
                    if (!q) return true;
                    const hay = [m.name, m.details, this.personName(m.msg_from), this.personName(m.msg_to)]
                        .join(" ")
                        .toLowerCase();
                    return hay.indexOf(q) > -1;
                })
                .sort((a, b) => new Date(b.created_at || 0) - new Date(a.created_at || 0));
        }
    },
    created() {
        this.load();
    },
    methods: {
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const [msgs, users] = await Promise.all([
                    api.get("/messages"),
                    api.get("/get-users").catch(() => ({ data: { users: [] } }))
                ]);
                const list = Array.isArray(msgs.data) ? msgs.data : (msgs.data && msgs.data.data) || [];
                this.messages = list;
                const map = {};
                ((users.data && users.data.users) || []).forEach(u => (map[u.id] = u.name));
                this.users = map;
                if (this.selected) this.selected = list.find(m => m.id === this.selected.id) || null;
            } catch (e) {
                this.error = friendlyError(e);
            } finally {
                this.loading = false;
            }
        },
        isMine(m) {
            return this.meId !== null && Number(m.msg_from) === this.meId;
        },
        personName(id) {
            if (this.meId !== null && Number(id) === this.meId) return "You";
            return this.users[id] || "User #" + id;
        },
        counterpart(m) {
            return this.isMine(m) ? "To: " + this.personName(m.msg_to) : this.personName(m.msg_from);
        },
        initials(name) {
            const parts = String(name || "?")
                .replace(/^To:\s*/, "")
                .trim()
                .split(/\s+/);
            return ((parts[0] || "?")[0] + (parts[1] ? parts[1][0] : "")).toUpperCase();
        },
        shortDate(d) {
            if (!d) return "";
            const dt = new Date(d);
            if (isNaN(dt)) return "";
            const now = new Date();
            return dt.toDateString() === now.toDateString()
                ? dt.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })
                : dt.toLocaleDateString([], { month: "short", day: "numeric" });
        },
        longDate(d) {
            const dt = d ? new Date(d) : null;
            return dt && !isNaN(dt) ? dt.toLocaleString() : "";
        }
    }
};
</script>

<style lang="scss" scoped>
.msg-shell {
    display: grid;
    grid-template-columns: minmax(300px, 380px) 1fr;
    min-height: 520px;
    overflow: hidden;
    padding: 0;
}
.msg-list {
    display: flex;
    flex-direction: column;
    min-width: 0;
    border-inline-end: 1px solid rgba(0, 0, 0, 0.08);
    max-height: 70vh;
}
.msg-list__tools {
    padding: 16px;
}
.msg-count {
    margin-inline-start: 6px;
    font-size: 12px;
    opacity: 0.7;
}
.msg-items {
    list-style: none;
    margin: 0;
    padding: 0;
    overflow-y: auto;
    flex: 1;
}
.msg-item {
    display: flex;
    gap: 12px;
    width: 100%;
    min-height: 72px;
    padding: 12px 16px;
    text-align: start;
    background: transparent;
    border: 0;
    border-bottom: 1px solid rgba(0, 0, 0, 0.06);
    cursor: pointer;
    &:hover {
        background: #f3faf3;
    }
    &:focus-visible {
        outline: 2px solid #138012;
        outline-offset: -2px;
    }
    &.is-active {
        background: #e8f5e9;
        box-shadow: inset 3px 0 0 #138012;
    }
}
.msg-item__body {
    display: flex;
    flex-direction: column;
    min-width: 0;
    flex: 1;
}
.msg-item__top {
    display: flex;
    justify-content: space-between;
    gap: 8px;
}
.msg-item__who {
    font-weight: 600;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.msg-item__date {
    font-size: 12px;
    opacity: 0.6;
    white-space: nowrap;
}
.msg-item__subject {
    font-size: 14px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.msg-item__snippet {
    font-size: 13px;
    opacity: 0.65;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.msg-detail {
    padding: 24px;
    min-width: 0;
    overflow-y: auto;
    max-height: 70vh;
}
.msg-detail__bar {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 16px;
}
.msg-back {
    display: none !important;
}
.msg-detail__title {
    font-size: 1.35rem;
    font-weight: 600;
    line-height: 1.3;
    overflow-wrap: anywhere;
}
.msg-detail__meta {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 4px;
}
.msg-detail__people {
    flex: 1;
    min-width: 0;
}
.msg-detail__text {
    font-size: 16px;
    line-height: 1.7;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}
@media (max-width: 959px) {
    .msg-shell {
        grid-template-columns: 1fr;
        min-height: 0;
    }
    .msg-list,
    .msg-detail {
        max-height: none;
    }
    .msg-shell--detail .msg-list {
        display: none;
    }
    .msg-shell:not(.msg-shell--detail) .msg-detail {
        display: none;
    }
    .msg-back {
        display: inline-flex !important;
    }
    .msg-detail {
        padding: 16px;
    }
}
</style>
