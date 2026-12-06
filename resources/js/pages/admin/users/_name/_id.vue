<template>
  <div class="gds-page">
    <gds-page-header
      title="User profile"
      icon="mdi-account-circle-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Users', to: { name: 'users' } }, { text: user ? user.name : 'Profile' }]"
      :back="{ name: 'users' }"
    >
      <template v-if="user && canManage" #primary>
        <v-btn color="primary" depressed :to="{ name: 'edit-user', params: { id: user.id, name: slug(user.name) } }">
          <v-icon left>mdi-pencil-outline</v-icon>Edit
        </v-btn>
      </template>
      <template v-if="user && canManage && !isMe" #actions>
        <v-btn outlined :loading="busy" @click="toggleActive">
          <v-icon left>{{ user.active ? "mdi-account-off-outline" : "mdi-account-check-outline" }}</v-icon>
          {{ user.active ? "Deactivate" : "Activate" }}
        </v-btn>
        <v-btn outlined color="error" :disabled="busy" @click="remove">
          <v-icon left>mdi-trash-can-outline</v-icon>Delete
        </v-btn>
      </template>
    </gds-page-header>

    <gds-error-state v-if="error" :error="error" @retry="load" />
    <template v-else-if="loading">
      <gds-skeleton type="stat" />
      <gds-skeleton type="lines" :rows="5" class="mt-4" />
    </template>

    <template v-else-if="user">
      <section class="gds-card up-hero">
        <v-avatar size="84" :color="meta(mainRole).bg" class="up-hero__avatar">
          <span class="up-hero__initials" :style="{ color: meta(mainRole).color }">{{ initials(user.name) }}</span>
        </v-avatar>
        <div class="up-hero__body">
          <h2 class="gds-h1 up-hero__name">{{ user.name }}</h2>
          <div class="gds-caption up-hero__email">{{ user.email }}</div>
          <div class="up-chips mt-2">
            <v-chip v-for="r in roles" :key="r" small label :color="meta(r).bg" :text-color="meta(r).color">
              <v-icon left x-small>{{ meta(r).icon }}</v-icon>{{ meta(r).label }}
            </v-chip>
            <span v-if="!roles.length" class="gds-caption">No role assigned</span>
            <gds-chip :variant="user.active ? 'success' : 'neutral'" :label="user.active ? 'Active' : 'Inactive'" />
          </div>
        </div>
      </section>

      <v-row class="mt-1">
        <v-col cols="12" md="5">
          <gds-section title="Contact" icon="mdi-card-account-phone-outline">
            <ul class="up-list">
              <li>
                <v-icon small>mdi-email-outline</v-icon>
                <a :href="'mailto:' + user.email">{{ user.email }}</a>
              </li>
              <li>
                <v-icon small>mdi-phone-outline</v-icon>
                <a v-if="user.phone" :href="'tel:' + user.phone">{{ user.phone }}</a>
                <span v-else class="gds-caption">No phone</span>
              </li>
              <li>
                <v-icon small>mdi-whatsapp</v-icon>
                <a v-if="user.whatsapp" :href="'https://wa.me/' + waNumber" target="_blank" rel="noopener">{{ user.whatsapp }}</a>
                <span v-else class="gds-caption">No WhatsApp</span>
              </li>
            </ul>
          </gds-section>

          <gds-section title="Summary" icon="mdi-chart-box-outline" class="mt-4">
            <v-row dense>
              <v-col cols="6"><gds-stat-card label="Roles" :value="roles.length" icon="mdi-shield-account-outline" /></v-col>
              <v-col cols="6"><gds-stat-card label="Permissions" :value="permissions.length" icon="mdi-key-outline" color="#0277bd" /></v-col>
            </v-row>
          </gds-section>

          <gds-section v-if="doctors.length" title="Doctor profile" icon="mdi-doctor" class="mt-4">
            <v-list dense class="pa-0 transparent">
              <v-list-item
                v-for="d in doctors"
                :key="d.id"
                two-line
                :to="{ name: 'admin-doctors-name', params: { id: d.id, name: slug(d.name || user.name) } }"
              >
                <v-list-item-content>
                  <v-list-item-title>{{ d.name || user.name }}</v-list-item-title>
                  <v-list-item-subtitle>Open doctor profile</v-list-item-subtitle>
                </v-list-item-content>
                <v-list-item-action><v-icon>mdi-chevron-right</v-icon></v-list-item-action>
              </v-list-item>
            </v-list>
          </gds-section>
        </v-col>

        <v-col cols="12" md="7">
          <gds-section title="Access" icon="mdi-shield-key-outline" :subtitle="restricted ? 'Detailed permissions are visible to super administrators only' : ''">
            <template v-if="!restricted">
              <h3 class="up-sub">Direct permissions</h3>
              <gds-empty-state v-if="!permissions.length" compact icon="mdi-key-remove" title="No extra permissions" text="This account relies on its roles only." />
              <div v-for="g in groups" :key="g.key" class="up-group">
                <div class="up-group__title">{{ g.key }}</div>
                <div class="up-chips">
                  <v-chip v-for="p in g.items" :key="p" small outlined color="green darken-2">{{ p }}</v-chip>
                </div>
              </div>
            </template>
          </gds-section>
        </v-col>
      </v-row>
    </template>
  </div>
</template>

<script>
import { myApiClient } from "@/services/ServicesConst";
import { roleMeta, initials, slug, toNames, groupPermissions, setUserActive } from "@/components/users/userUtils";

const ROLE_ORDER = ["SUPER_ADMIN", "DEVELOPER", "ADMIN", "DOCTOR", "USER"];

export default {
  name: "UserDetail",
  props: {
    id: { type: [Number, String], default: null },
    name: { type: String, default: "" }
  },
  data() {
    return { user: null, roles: [], permissions: [], doctors: [], restricted: false, loading: true, error: null, busy: false };
  },
  computed: {
    canManage() {
      return (this.$store.getters["userPermissions"] || []).indexOf("SUPER_ADMIN") > -1;
    },
    isMe() {
      return Number(this.$store.state.loggedInUserID) === Number(this.userId);
    },
    userId() {
      return this.id || this.$route.params.id;
    },
    mainRole() {
      return ROLE_ORDER.find(r => this.roles.indexOf(r) > -1) || this.roles[0] || "";
    },
    groups() {
      return groupPermissions(this.permissions);
    },
    waNumber() {
      return String((this.user && this.user.whatsapp) || "").replace(/[^\d]/g, "");
    }
  },
  watch: {
    userId() {
      this.load();
    }
  },
  created() {
    this.load();
  },
  methods: {
    meta: roleMeta,
    initials,
    slug,
    async load() {
      this.loading = true;
      this.error = null;
      this.restricted = false;
      try {
        if (this.canManage) {
          const res = await myApiClient.get("users/" + this.userId, { silent: true });
          this.user = Object.assign({}, res.data.user, { active: !!res.data.user.active });
          this.roles = toNames(res.data.roles);
          this.permissions = toNames(res.data.permissions);
          this.doctors = res.data.user.doctors || [];
        } else {
          // the single-user endpoint is for super administrators; others get the directory entry
          const res = await myApiClient.get("get-users", { silent: true });
          const u = (res.data.users || []).find(x => String(x.id) === String(this.userId));
          if (!u) {
            const err = new Error("not found");
            err.response = { status: 404 };
            throw err;
          }
          this.user = Object.assign({}, u, { active: !!u.active });
          this.roles = toNames(u.roles);
          this.permissions = [];
          this.doctors = [];
          this.restricted = true;
        }
      } catch (e) {
        this.error = e;
        this.user = null;
      } finally {
        this.loading = false;
      }
    },
    async toggleActive() {
      if (this.busy) return;
      this.busy = true;
      const next = !this.user.active;
      try {
        await setUserActive(this.$store, this.user.id, next);
        this.user.active = next;
        this.$gds.toast(next ? "User activated" : "User deactivated", "success");
      } catch (e) {
        this.$gds.error(e);
      } finally {
        this.busy = false;
      }
    },
    async remove() {
      const ok = await this.$gds.confirm({
        title: "Delete " + this.user.name + "?",
        text: "The user will lose access. This cannot be undone.",
        confirmText: "Delete",
        danger: true
      });
      if (!ok) return;
      this.busy = true;
      try {
        await this.$store.dispatch("users/userDelete", this.user.id);
        this.$gds.toast("User deleted", "success");
        this.$router.push({ name: "users" });
      } catch (e) {
        this.$gds.error(e);
      } finally {
        this.busy = false;
      }
    }
  }
};
</script>

<style lang="scss" scoped>
.up-hero {
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 20px;
  flex-wrap: wrap;
}
.up-hero__initials {
  font-size: 28px;
  font-weight: 700;
}
.up-hero__body {
  flex: 1 1 240px;
  min-width: 0;
}
.up-hero__name,
.up-hero__email {
  overflow-wrap: anywhere;
}
.up-chips {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}
.up-list {
  list-style: none;
  margin: 0;
  padding: 0;
}
.up-list li {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 44px;
  overflow-wrap: anywhere;
}
.up-list a {
  color: inherit;
  text-decoration: none;
}
.up-list a:hover {
  text-decoration: underline;
}
.up-sub {
  font-size: 14px;
  margin-bottom: 8px;
  color: rgba(0, 0, 0, 0.7);
}
.up-group {
  margin-bottom: 14px;
}
.up-group__title {
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: rgba(0, 0, 0, 0.55);
  margin-bottom: 6px;
}
</style>
