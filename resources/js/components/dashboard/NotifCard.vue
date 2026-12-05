<template>
    <v-card class="rounded-lg" elevation="1" height="100%">
        <v-card-title class="subtitle-1 font-weight-bold">
            Notifications
            <v-chip v-if="unread" small color="red" dark class="ms-2">{{ unread }} new</v-chip>
            <v-spacer></v-spacer>
            <v-btn small text color="green darken-2" :to="to">View all</v-btn>
        </v-card-title>
        <div v-if="!items.length" class="text-center grey--text pa-8">
            <v-icon size="40" color="grey lighten-1">mdi-bell-sleep-outline</v-icon>
            <div class="mt-2">You are all caught up. New notifications will appear here.</div>
        </div>
        <v-list v-else dense>
            <v-list-item v-for="n in items" :key="n.id" @click="$emit('open', n)">
                <v-list-item-avatar size="34" :color="meta(n.type).color" class="my-1">
                    <v-icon dark small>{{ meta(n.type).icon }}</v-icon>
                </v-list-item-avatar>
                <v-list-item-content>
                    <v-list-item-title :class="{ 'font-weight-bold': !n.read }">{{ n.title }}</v-list-item-title>
                    <v-list-item-subtitle>{{ n.body }}</v-list-item-subtitle>
                </v-list-item-content>
                <v-list-item-action-text>{{ ago(n.created_at) }}</v-list-item-action-text>
            </v-list-item>
        </v-list>
    </v-card>
</template>

<script>
import { typeMeta, timeAgo } from "@/services/PlainApi";
export default {
    name: "DashNotifCard",
    props: {
        data: { type: Object, default: () => ({}) },
        to: { type: String, default: "/admin/notification" },
        roles: { type: Array, default: () => [] }
    },
    computed: {
        items() {
            return (this.data && this.data.latest) || [];
        },
        unread() {
            return (this.data && this.data.unread_count) || 0;
        }
    },
    methods: {
        meta: typeMeta,
        ago: timeAgo
    }
};
</script>
