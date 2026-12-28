<template>
  <div class="gds-page">
    <gds-page-header
      title="Users"
      :subtitle="summary"
      icon="mdi-account-group-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Users' }]"
    >
      <template v-if="canManage" #primary>
        <v-btn color="primary" depressed :to="{ name: 'add-user' }">
          <v-icon left>mdi-account-plus-outline</v-icon>Add user
        </v-btn>
      </template>
      <template #actions>
        <v-btn outlined :loading="loading" @click="load">
          <v-icon left>mdi-refresh</v-icon>Refresh
        </v-btn>
      </template>
    </gds-page-header>


    <gds-split>
      <template #list>
        <gds-data-list
          :headers="headers"
          :items="rows"
          :loading="loading"
          :error="error"
          :search.sync="search"
          search-placeholder="Search name, email, phone or role"
          :items-per-page="15"
          empty-title="No users yet"
          empty-text="Users you add will show up here."
          no-results-title="No users match these filters"
          :item-class="rowClass"
          @retry="load"
          @row-click="open"
        >
          <template #filters>
            <div class="users-filters">
              <v-chip-group v-model="roleFilter" active-class="green darken-2 white--text" mandatory aria-label="Filter by role">
                <v-chip :value="''" filter small>All roles</v-chip>
                <v-chip v-for="r in roleOptions" :key="r" :value="r" filter small>{{ roleLabel(r) }}</v-chip>
              </v-chip-group>
              <v-chip-group v-model="statusFilter" active-class="green darken-2 white--text" mandatory aria-label="Filter by status">
                <v-chip value="all" filter small>Any status</v-chip>
                <v-chip value="active" filter small>Active</v-chip>
                <v-chip value="inactive" filter small>Inactive</v-chip>
                <v-chip v-if="canManage" value="deleted" filter small>Deleted</v-chip>
              </v-chip-group>
            </div>
          </template>

          <template #item.name="{ item }">
            <div class="users-name">
              <v-avatar size="34" :color="meta(item.mainRole).bg" class="me-3 flex-shrink-0">
                <span class="users-avatar" :style="{ color: meta(item.mainRole).color }">{{ initials(item.name) }}</span>
              </v-avatar>
              <span class="font-weight-medium">{{ item.name }}</span>
            </div>
          </template>

          <template #item.roleText="{ item }">
            <div class="users-roles">
              <span v-if="!item.roleNames.length" class="grey--text">No role</span>
              <v-chip
                v-for="r in item.roleNames"
                :key="r"
                x-small
                label
                :color="meta(r).bg"
                :text-color="meta(r).color"
              >{{ roleLabel(r) }}</v-chip>
            </div>
          </template>

          <template #item.active="{ item }">
            <div v-if="item.deleted">
              <gds-chip :variant="item.erased ? 'neutral' : 'warn'" :label="item.erased ? 'Details erased' : 'Deleted'" />
              <div v-if="item.erase_on" class="gds-caption">Details are erased on {{ item.erase_on }}</div>
            </div>
            <div v-else class="users-active" @click.stop>
              <gds-chip :variant="item.active ? 'success' : 'neutral'" :label="item.active ? 'Active' : 'Inactive'" />
              <v-switch
                v-if="canManage"
                :input-value="item.active"
                :loading="busyId === item.id"
                :disabled="busyId === item.id || item.id === meId"
                :aria-label="(item.active ? 'Deactivate ' : 'Activate ') + item.name"
                color="green darken-2"
                hide-details
                dense
                class="mt-0 ms-2 pt-0"
                @change="toggle(item)"
              />
            </div>
          </template>

          <template #actions="{ item }">
            <gds-row-actions :item="item" :actions="rowActions(item)" @action="onAction" />
          </template>
        </gds-data-list>
      </template>
      <template #detail>
        <quick-profile kind="user" :id="pickedId" />
      </template>
    </gds-split>
  </div>
</template>

<script>
import GdsSplit from "@/components/ui/GdsSplit.vue";
import QuickProfile from "@/components/people/QuickProfile.vue";
import { myApiClient } from "@/services/ServicesConst";
import { roleMeta, initials, slug, toNames, setUserActive } from "@/components/users/userUtils";

const ROLE_ORDER = ["SUPER_ADMIN", "DEVELOPER", "ADMIN", "DOCTOR", "USER"];

export default {
  name: "UsersList",
  components: { GdsSplit, QuickProfile },
  data() {
    return {
      users: [],
      deletedUsers: [],
      loading: true,
      error: null,
      search: "",
      pickedId: null,
      roleFilter: "",
      statusFilter: "all",
      busyId: null,
      headers: [
        { text: "Name", value: "name", mobile: "title" },
        { text: "Email", value: "email", mobile: "title" },
        { text: "Phone", value: "phone", mobile: "meta" },
        { text: "Roles", value: "roleText", mobile: "meta" },
        { text: "Status", value: "active", mobile: "chip" }
      ]
    };
  },
  computed: {
    myRoles() {
      return this.$store.getters["userPermissions"] || [];
    },
    canManage() {
      return this.myRoles.indexOf("SUPER_ADMIN") > -1;
    },
    meId() {
      const id = this.$store.state.loggedInUserID;
      return id ? Number(id) : null;
    },
    activeCount() {
      return this.users.filter(u => u.active).length;
    },
    roleOptions() {
      const set = {};
      this.users.forEach(u => u.roleNames.forEach(r => (set[r] = true)));
      return Object.keys(set).sort((a, b) => {
        const ia = ROLE_ORDER.indexOf(a);
        const ib = ROLE_ORDER.indexOf(b);
        return (ia < 0 ? 99 : ia) - (ib < 0 ? 99 : ib) || a.localeCompare(b);
      });
    },
    summary() {
      if (!this.users.length) return "Everyone who can sign in, their roles and status";
      return this.users.length + " users, " + this.activeCount + " active, " + this.countRole("DOCTOR") + " doctors";
    },
    rows() {
      return (this.statusFilter === "deleted" ? this.deletedUsers : this.users)
        .filter(u => !this.roleFilter || u.roleNames.indexOf(this.roleFilter) > -1)
        .filter(u => u.deleted || this.statusFilter === "all" || (this.statusFilter === "active") === !!u.active);
    }
  },
  created() {
    this.load();
  },
  methods: {
    initials,
    meta: roleMeta,
    roleLabel(r) {
      return roleMeta(r).label;
    },
    countRole(r) {
      return this.users.filter(u => u.roleNames.indexOf(r) > -1).length;
    },
    async load() {
      this.loading = true;
      this.error = null;
      try {
        const [res, gone] = await Promise.all([
          myApiClient.get("get-users", { silent: true }),
          this.canManage ? myApiClient.get("admin/deleted-users", { silent: true }) : { data: {} }
        ]);
        this.users = (res.data.users || []).map(this.toRow);
        this.deletedUsers = (gone.data.users || []).map(u => Object.assign(this.toRow(u), { deleted: true }));
        if (!this.pickedId && this.$vuetify.breakpoint.mdAndUp && this.users.length) this.pickedId = this.users[0].id;
      } catch (e) {
        this.error = e;
      } finally {
        this.loading = false;
      }
    },
    toRow(u) {
      const roleNames = toNames(u.roles);
      return Object.assign({}, u, {
        active: !!u.active,
        roleNames,
        roleText: roleNames.map(r => roleMeta(r).label).join(", "),
        mainRole: ROLE_ORDER.find(r => roleNames.indexOf(r) > -1) || roleNames[0] || ""
      });
    },
    rowActions(item) {
      if (item.deleted) return [{ key: "restore", icon: "mdi-account-reactivate-outline", label: "Restore", show: !item.erased }];
      const mine = item.id === this.meId;
      return [
        { key: "view", icon: "mdi-eye-outline", label: "View" },
        { key: "edit", icon: "mdi-pencil-outline", label: "Edit", show: this.canManage },
        {
          key: item.active ? "deactivate" : "activate",
          icon: item.active ? "mdi-account-off-outline" : "mdi-account-check-outline",
          label: item.active ? "Deactivate" : "Activate",
          show: this.canManage && !mine
        },
        {
          key: "delete",
          icon: "mdi-trash-can-outline",
          label: "Delete",
          divider: true,
          show: this.canManage && !mine,
          confirmTitle: "Delete " + item.name + "?",
          confirmText: "The user will lose access. You can restore them later from the Deleted filter."
        }
      ];
    },
    onAction(key, item) {
      if (key === "view") return this.open(item);
      if (key === "edit") return this.$router.push({ name: "edit-user", params: { id: item.id, name: slug(item.name) } });
      if (key === "activate" || key === "deactivate") return this.toggle(item);
      if (key === "delete") return this.remove(item);
      if (key === "restore") return this.restore(item);
    },
    rowClass(item) {
      return item.id === this.pickedId ? "is-picked" : "";
    },
    // wide screens show the profile below; phones open the full page
    open(item) {
      if (item.deleted) return;
      if (this.$vuetify.breakpoint.mdAndUp) {
        this.pickedId = item.id;
        return;
      }
      this.$router.push({ name: "admin-users-name", params: { id: item.id, name: slug(item.name) } });
    },
    async toggle(item) {
      if (this.busyId) return;
      this.busyId = item.id;
      const next = !item.active;
      try {
        await setUserActive(this.$store, item.id, next);
        const u = this.users.find(x => x.id === item.id);
        if (u) u.active = next;
        this.$gds.toast(item.name + (next ? " is now active" : " was deactivated"), "success");
      } catch (e) {
        this.$gds.error(e);
        await this.load();
      } finally {
        this.busyId = null;
      }
    },
    async remove(item) {
      try {
        await this.$store.dispatch("users/userDelete", item.id);
        this.users = this.users.filter(u => u.id !== item.id);
        this.$gds.toast("User deleted", "success");
        await this.load();
      } catch (e) {
        this.$gds.error(e);
      }
    },
    async restore(item) {
      try {
        const res = await myApiClient.post("admin/deleted-users/" + item.id + "/restore");
        this.$gds.toast(res.data.message, "success");
        await this.load();
      } catch (e) {
        this.$gds.error(e);
      }
    }
  }
};
</script>

<style lang="scss" scoped>
.users-filters {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 20px;
  width: 100%;
}
.users-name {
  display: flex;
  align-items: center;
  min-width: 0;
}
.users-avatar {
  font-size: 13px;
  font-weight: 700;
}
.users-roles {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}
.users-active {
  display: inline-flex;
  align-items: center;
}
</style>
