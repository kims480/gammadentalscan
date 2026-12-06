import Vue from "vue";

// Live badge counters for the menu. NotificationMenu (header bell) owns the
// polling and pushes its unread count here, so nothing is fetched twice.
export const navBadges = Vue.observable({
    notifications: 0,
    pendingRequests: 0
});
