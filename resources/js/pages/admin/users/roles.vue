<template>
  <div class="gds-page">
    <gds-page-header
      title="Roles"
      subtitle="Who can do what, and who holds each role"
      icon="mdi-account-key-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Administration' }, { text: 'Roles' }]"
    />
    <div v-if="loading" class="gds-card pa-4"><gds-skeleton type="lines" :rows="5" /></div>
    <div v-else-if="loadError" class="gds-card pa-4">
      <gds-error-state title="Could not load the roles" :message="loadError" retry-text="Retry" @retry="load" />
    </div>
    <v-row v-else>
      <v-col v-for="r in roles" :key="r.name" cols="12" md="6" xl="4">
        <div class="gds-card pa-4 role-card">
          <div class="d-flex align-center mb-1">
            <v-avatar size="38" color="green lighten-5" class="mr-3"><v-icon color="green darken-2">{{ info(r.name).icon }}</v-icon></v-avatar>
            <div class="flex-grow-1">
              <div class="gds-h2">{{ info(r.name).title }}</div>
              <div class="gds-caption">{{ r.members.length }} member{{ r.members.length === 1 ? "" : "s" }}</div>
            </div>
          </div>
          <v-switch :input-value="r.prices" label="Can see prices" dense hide-details class="mt-0 mb-2" @change="setPrices(r, $event)"></v-switch>
          <ul class="role-card__can">
            <li v-for="line in info(r.name).can" :key="line">{{ line }}</li>
          </ul>
          <div class="role-card__members">
            <v-chip v-for="u in r.members" :key="u.id" small class="mr-1 mb-1" :close="!(r.name === 'SUPER_ADMIN' && u.id === me)" :title="u.email" @click:close="set(r.name, u, false)">
              {{ u.name }}
            </v-chip>
            <span v-if="!r.members.length" class="gds-caption">Nobody yet.</span>
          </div>
          <v-autocomplete
            v-model="adding[r.name]"
            :items="candidates(r)"
            item-text="label"
            item-value="id"
            label="Add a person to this role"
            dense
            outlined
            hide-details
            class="mt-3"
            @change="add(r)"
          ></v-autocomplete>
        </div>
      </v-col>
    </v-row>
    <p class="gds-caption mt-2">
      What each role may open is fixed by the system. To create or switch off accounts, use Administration &gt; User list.
    </p>
  </div>
</template>

<script>
import ServicesConst from "@/services/ServicesConst";

const INFO = {
  SUPER_ADMIN: { title: "Super admin", icon: "mdi-shield-crown-outline", can: ["Everything in the system", "Users, roles and integrations"] },
  DEVELOPER: { title: "Developer", icon: "mdi-code-braces", can: ["Technical support access", "Integrations and storage"] },
  ADMIN: { title: "Admin", icon: "mdi-briefcase-account-outline", can: ["Requests, patients and result files", "Messages and storage choice"] },
  DOCTOR: { title: "Doctor", icon: "mdi-doctor", can: ["Send requests for own patients", "See and share their own results"] },
  USER: { title: "User", icon: "mdi-account-outline", can: ["Own profile and notifications only"] },
};

export default {
  name: "AdminRoles",
  data() {
    return { loading: true, loadError: "", roles: [], users: [], me: null, adding: {} };
  },
  created() {
    this.load();
  },
  methods: {
    info(name) {
      return INFO[name] || { title: name, icon: "mdi-account-outline", can: [] };
    },
    candidates(r) {
      const ids = r.members.map((u) => u.id);
      return this.users.filter((u) => ids.indexOf(u.id) === -1).map((u) => ({ id: u.id, label: u.name + " - " + u.email }));
    },
    error(e) {
      return (e.response && e.response.data && e.response.data.message) || "Please try again.";
    },
    load() {
      ServicesConst.myApiClient
        .get("admin/roles")
        .then((res) => {
          this.roles = res.data.roles;
          this.users = res.data.users;
          this.me = res.data.me;
          this.loadError = "";
        })
        .catch((e) => {
          this.loadError = this.error(e);
        })
        .finally(() => {
          this.loading = false;
        });
    },
    setPrices(r, granted) {
      ServicesConst.myApiClient
        .put("admin/roles/" + r.name + "/prices", { granted: !!granted })
        .then((res) => this.$toasted.success(res.data.message, { position: "top-center" }).goAway(3000))
        .catch((e) => this.$toasted.error(this.error(e), { position: "top-center" }).goAway(4000))
        .finally(() => this.load());
    },
    add(r) {
      const id = this.adding[r.name];
      if (id) this.set(r.name, this.users.find((u) => u.id === id), true);
    },
    set(role, user, member) {
      const go = () =>
        ServicesConst.myApiClient
          .put("admin/roles/" + role + "/members", { user_id: user.id, member })
          .then((res) => this.$toasted.success(res.data.message, { position: "top-center" }).goAway(3000))
          .catch((e) => this.$toasted.error(this.error(e), { position: "top-center" }).goAway(4000))
          .finally(() => {
            this.$set(this.adding, role, null);
            this.load();
          });
      this.$swal
        .fire({
          title: member ? "Give this role?" : "Remove this role?",
          text: user.name + (member ? " becomes " : " is no longer ") + this.info(role).title + ".",
          icon: "question",
          showCancelButton: true,
          confirmButtonText: "Yes",
        })
        .then((r) => {
          if (r.isConfirmed) go();
          else this.$set(this.adding, role, null);
        });
    },
  },
};
</script>

<style>
.role-card {
  height: 100%;
}
.role-card__can {
  margin: 0 0 8px;
  padding-left: 18px;
  font-size: 13px;
  color: #455a64;
}
.role-card__members {
  max-height: 110px;
  overflow: auto;
}
</style>
