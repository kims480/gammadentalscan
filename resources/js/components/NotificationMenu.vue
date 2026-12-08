<template>
    <v-menu
        v-model="open"
        offset-y
        :left="!$vuetify.rtl"
        :right="$vuetify.rtl"
        :close-on-content-click="false"
        :nudge-bottom="6"
        z-index="1000"
        content-class="notification-menu-content"
        max-width="92vw"
    >
        <template v-slot:activator="{ on: menuOn }">
            <v-tooltip bottom>
                <template v-slot:activator="{ on: tipOn }">
                    <v-btn icon v-on="{ ...tipOn, ...menuOn }" aria-label="Notifications">
                        <v-badge
                            :value="unread > 0"
                            :content="unread > 9 ? '9+' : String(unread)"
                            color="red"
                            overlap
                            :class="{ 'nm-pulse': pulse }"
                        >
                            <v-icon>mdi-bell-outline</v-icon>
                        </v-badge>
                    </v-btn>
                </template>
                <span>Notifications</span>
            </v-tooltip>
        </template>

        <v-card class="nm-card" elevation="8" color="white">
            <div class="nm-header d-flex align-center px-3 py-2">
                <span class="subtitle-1 font-weight-bold">Notifications</span>
                <v-chip v-if="unread > 0" x-small color="green" dark class="mx-2">{{ unread }}</v-chip>
                <v-spacer />
                <v-btn text small color="green darken-2" :disabled="unread === 0" @click="markAll">
                    Mark all as read
                </v-btn>
            </div>
            <v-divider />

            <div class="nm-list">
                <div v-if="loading && !loaded" class="pa-3">
                    <v-skeleton-loader v-for="i in 3" :key="i" type="list-item-two-line" />
                </div>
                <div v-else-if="!items.length" class="text-center pa-8 grey--text">
                    <v-icon size="48" color="grey lighten-1">mdi-bell-check-outline</v-icon>
                    <div class="mt-2">You&#39;re all caught up</div>
                </div>
                <template v-else>
                    <div
                        v-for="n in items"
                        :key="n.id"
                        class="nm-item d-flex"
                        :class="{ 'nm-unread': !n.read }"
                        @click="openItem(n)"
                    >
                        <v-avatar size="38" :color="meta(n).color + ' lighten-5'" class="nm-avatar">
                            <v-icon :color="meta(n).color" small>{{ meta(n).icon }}</v-icon>
                        </v-avatar>
                        <div class="nm-text">
                            <div class="nm-title font-weight-bold text-truncate">{{ n.title }}</div>
                            <div class="nm-body grey--text text--darken-1">{{ n.body }}</div>
                            <div class="caption grey--text">{{ ago(n.created_at) }}</div>
                        </div>
                        <span v-if="!n.read" class="nm-dot" />
                    </div>
                </template>
            </div>
        </v-card>
    </v-menu>
</template>

<script>
import api, { typeMeta, resolveLink, timeAgo } from "@/services/PlainApi";

export default {
    name: "NotificationMenu",
    data() {
        return {
            open: false,
            items: [],
            unread: 0,
            loading: false,
            loaded: false,
            pulse: false,
            timer: null
        };
    },
    computed: {
        roles() {
            try {
                return this.$store.getters["userPermissions"] || [];
            } catch (e) {
                return [];
            }
        }
    },
    watch: {
        open(v) {
            if (v) this.fetch();
        },
        // lets the sidebar badge reuse this component's polling
        unread: {
            immediate: true,
            handler(v) {
                this.$emit("unread", v);
            }
        }
    },
    mounted() {
        this.fetch();
        this.timer = setInterval(this.fetch, 60000);
    },
    beforeDestroy() {
        if (this.timer) clearInterval(this.timer);
    },
    methods: {
        meta(n) {
            return typeMeta(n.type);
        },
        ago(iso) {
            return timeAgo(iso);
        },
        async fetch() {
            if (!localStorage.getItem("token")) return;
            this.loading = true;
            try {
                const { data } = await api.get("/notifications", { params: { per_page: 10 } });
                const prev = this.unread;
                this.items = data.data || [];
                this.unread = data.unread_count || 0;
                if (this.loaded && this.unread > prev) {
                    this.pulse = true;
                    setTimeout(() => (this.pulse = false), 2500);
                }
                this.loaded = true;
            } catch (e) {
                // silent: the bell must never break the page
            } finally {
                this.loading = false;
            }
        },
        async openItem(n) {
            if (!n.read) {
                n.read = true;
                this.unread = Math.max(0, this.unread - 1);
                try {
                    await api.put("/notifications/" + n.id);
                } catch (e) {
                    n.read = false;
                    this.unread += 1;
                }
            }
            const target = resolveLink(n, this.roles);
            if (target) {
                this.open = false;
                if (this.$route.fullPath !== target) this.$router.push(target).catch(() => {});
            }
        },
        async markAll() {
            this.items.forEach(n => (n.read = true));
            this.unread = 0;
            try {
                await api.post("/notifications/mark-all-read");
            } catch (e) {
                this.fetch();
            }
        }
    }
};
</script>

<style lang="scss">
.notification-menu-content {
    background: var(--gds-surface) !important;
    border-radius: 8px;
    z-index: 1000 !important;
}
.nm-card {
    width: 360px;
    max-width: 92vw;
    max-height: 70vh;
    display: flex;
    flex-direction: column;
    background: var(--gds-surface) !important;
    overflow: hidden;
    border-radius: 8px;
}
.nm-list {
    overflow-y: auto;
    flex: 1 1 auto;
}
.nm-item {
    position: relative;
    padding: 12px;
    cursor: pointer;
    align-items: flex-start;
    border-bottom: 1px solid #f0f0f0;
    &:hover {
        background: #f5f5f5;
    }
    &.nm-unread {
        background: #e8f5e9;
        &:hover {
            background: #dcedc8;
        }
    }
}
.nm-avatar {
    flex: 0 0 38px;
    margin-inline-end: 12px;
}
.nm-text {
    min-width: 0;
    flex: 1 1 auto;
}
.nm-body {
    font-size: 13px;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.nm-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #43a047;
    flex: 0 0 8px;
    margin-top: 6px;
    margin-inline-start: 8px;
}
.nm-pulse .v-badge__badge {
    animation: nm-pulse 0.8s ease-in-out 3;
}
@keyframes nm-pulse {
    0%,
    100% {
        transform: scale(1);
    }
    50% {
        transform: scale(1.35);
    }
}
</style>
