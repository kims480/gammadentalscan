<template>
  <div class="gds-page">
    <gds-page-header
      :title="isEdit ? 'Edit user' : 'Add user'"
      :subtitle="isEdit ? 'Update the account, roles and permissions' : 'Create an account and decide what it can do'"
      :icon="isEdit ? 'mdi-account-edit-outline' : 'mdi-account-plus-outline'"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Users', to: { name: 'users' } }, { text: isEdit ? 'Edit' : 'Add' }]"
      :back="{ name: 'users' }"
    />

    <v-alert v-if="!canManage" type="warning" text border="left" class="mb-4">
      Only a super administrator can create or change users.
    </v-alert>

    <gds-error-state v-if="loadError" :error="loadError" @retry="init" />
    <gds-skeleton v-else-if="loading" type="lines" :rows="8" />

    <gds-form-card
      v-else
      ref="card"
      :title="isEdit ? form.name || 'User' : 'New user'"
      icon="mdi-account-outline"
      :loading="saving"
      :disabled="!canManage"
      :error="submitError"
      :watch-dirty="form"
      :save-text="isEdit ? 'Save changes' : 'Create user'"
      @submit="save"
      @cancel="cancel"
      @dirty="d => (dirty = d)"
    >
      <gds-form-section title="Profile" description="How this person appears and how we can reach them" :step="1">
        <v-col cols="12" sm="6">
          <v-text-field
            v-model.trim="form.name"
            label="Full name *"
            outlined
            dense
            autocomplete="name"
            :rules="[req, v => (v || '').length >= 3 || 'At least 3 characters']"
            :error-messages="serverErr('name')"
            @input="clearErr('name')"
          />
        </v-col>
        <v-col cols="12" sm="6">
          <v-text-field
            v-model.trim="form.email"
            label="Email *"
            type="email"
            inputmode="email"
            outlined
            dense
            autocomplete="off"
            prepend-inner-icon="mdi-email-outline"
            :rules="[req, v => /^\S+@\S+\.\S+$/.test(v || '') || 'Enter a valid email']"
            :error-messages="serverErr('email')"
            @input="clearErr('email')"
          />
        </v-col>
        <v-col cols="12" sm="6">
          <v-text-field
            v-model.trim="form.phone"
            label="Phone *"
            type="tel"
            inputmode="tel"
            outlined
            dense
            autocomplete="tel"
            prepend-inner-icon="mdi-phone-outline"
            :rules="[req]"
            :error-messages="serverErr('phone')"
            @input="clearErr('phone')"
          />
        </v-col>
        <v-col cols="12" sm="6">
          <v-text-field
            v-model.trim="form.whatsapp"
            label="WhatsApp"
            type="tel"
            inputmode="tel"
            outlined
            dense
            prepend-inner-icon="mdi-whatsapp"
            hint="Optional"
            :error-messages="serverErr('whatsapp')"
            @input="clearErr('whatsapp')"
          />
        </v-col>
      </gds-form-section>

      <gds-form-section
        title="Sign-in"
        :description="isEdit ? 'Leave the password empty to keep the current one' : 'The person can change the password after the first sign-in'"
        :step="2"
      >
        <v-col cols="12" sm="6">
          <v-text-field
            v-model="form.password"
            :label="isEdit ? 'New password' : 'Password *'"
            outlined
            dense
            autocomplete="new-password"
            :type="showPw ? 'text' : 'password'"
            :append-icon="showPw ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
            :rules="pwRules"
            :error-messages="serverErr('password')"
            @click:append="showPw = !showPw"
            @input="clearErr('password')"
          />
          <div v-if="form.password" class="pw-meter" aria-live="polite">
            <v-progress-linear :value="strength.score * 25" :color="strength.color" height="6" rounded />
            <span class="pw-meter__label">{{ strength.label }}</span>
          </div>
          <div v-else class="gds-caption">Use 8 or more characters with letters and numbers.</div>
        </v-col>
        <v-col cols="12" sm="6">
          <v-text-field
            v-model="form.confirm_password"
            :label="isEdit ? 'Confirm new password' : 'Confirm password *'"
            outlined
            dense
            autocomplete="new-password"
            :type="showPw ? 'text' : 'password'"
            :rules="confirmRules"
            :error-messages="serverErr('confirm_password')"
            @input="clearErr('confirm_password')"
          />
        </v-col>
        <v-col cols="12">
          <v-switch
            v-model="form.active"
            color="green darken-2"
            hide-details
            inset
            class="mt-0"
            :label="form.active ? 'Account is active and can sign in' : 'Account is inactive and cannot sign in'"
          />
        </v-col>
      </gds-form-section>

      <gds-form-section title="Roles" description="A role decides which parts of the dashboard the person sees" :step="3">
        <v-col cols="12">
          <v-chip-group v-model="form.roles" multiple column active-class="green darken-2 white--text" aria-label="Roles">
            <v-chip v-for="r in allRoles" :key="r" :value="r" filter outlined :disabled="!canManage">
              <v-icon left small>{{ meta(r).icon }}</v-icon>{{ meta(r).label }}
            </v-chip>
          </v-chip-group>
          <div v-if="!allRoles.length" class="gds-caption">No roles are defined.</div>
          <div v-else-if="!form.roles.length" class="gds-caption warning--text">
            Without a role the person can sign in but sees almost nothing.
          </div>
        </v-col>
      </gds-form-section>

      <gds-form-section title="Extra permissions" description="Optional. Roles already include what they need; use this for exceptions" :step="4">
        <v-col cols="12">
          <permission-picker v-model="form.permissions" :items="allPermissions" :disabled="!canManage" />
        </v-col>
      </gds-form-section>

      <template v-if="isEdit && canManage" #actions>
        <gds-form-actions :loading="saving" :save-text="'Save changes'" @save="$refs.card.onSubmit()" @cancel="cancel">
          <template #start>
            <v-btn text color="error" :disabled="saving || isMe" @click="remove">
              <v-icon left>mdi-trash-can-outline</v-icon>Delete user
            </v-btn>
          </template>
        </gds-form-actions>
      </template>
    </gds-form-card>
  </div>
</template>

<script>
import { tabsState } from "@/layouts/nav/tabs";
import PermissionPicker from "@/components/users/PermissionPicker.vue";
import { roleMeta, toNames, passwordStrength, fieldErrors } from "@/components/users/userUtils";

export default {
  name: "UserForm",
  components: { PermissionPicker },
  props: {
    id: { type: [Number, String], default: null },
    name: { type: String, default: "" }
  },
  data() {
    return {
      loading: true,
      loadError: null,
      saving: false,
      submitError: null,
      fieldErr: {},
      dirty: false,
      leaving: false,
      showPw: false,
      allRoles: [],
      allPermissions: [],
      form: this.blank()
    };
  },
  computed: {
    isEdit() {
      return !!this.id;
    },
    canManage() {
      return (this.$store.getters["userPermissions"] || []).indexOf("SUPER_ADMIN") > -1;
    },
    isMe() {
      return !!this.id && Number(this.$store.state.loggedInUserID) === Number(this.id);
    },
    strength() {
      return passwordStrength(this.form.password);
    },
    pwRules() {
      const min = v => !v || v.length >= 8 || "At least 8 characters";
      return this.isEdit ? [min] : [v => !!v || "Required", min];
    },
    confirmRules() {
      return [
        v => (this.form.password ? !!v || "Please repeat the password" : true),
        v => (this.form.password || v ? v === this.form.password || "Passwords do not match" : true)
      ];
    }
  },
  watch: {
    id() {
      this.init();
    }
  },
  created() {
    this.init();
  },
  beforeRouteLeave(to, from, next) {
    if (this.dirty && !this.leaving && this.canManage && !tabsState.enabled) {
      this.$gds.confirm({ title: "Discard changes?", text: "Your edits have not been saved.", confirmText: "Discard", danger: true }).then(ok => next(ok));
    } else {
      next();
    }
  },
  methods: {
    meta: roleMeta,
    req: v => (v !== null && v !== undefined && String(v).trim() !== "") || "Required",
    blank() {
      return { name: "", email: "", phone: "", whatsapp: "", password: "", confirm_password: "", active: true, roles: [], permissions: [] };
    },
    serverErr(f) {
      return this.fieldErr[f] ? [this.fieldErr[f]] : [];
    },
    clearErr(f) {
      if (this.fieldErr[f]) this.$set(this.fieldErr, f, "");
    },
    async init() {
      this.loading = true;
      this.loadError = null;
      this.form = this.blank();
      try {
        const lists = await this.$store.dispatch("users/getRolesPermissions");
        this.allRoles = toNames(lists.allRoles);
        this.allPermissions = toNames(lists.allPermissions);
        if (this.isEdit) {
          const res = await this.$store.dispatch("users/getUserById", this.id);
          const u = res.user || {};
          this.form = Object.assign(this.blank(), {
            name: u.name || "",
            email: u.email || "",
            phone: u.phone || "",
            whatsapp: u.whatsapp || "",
            active: !!u.active,
            roles: toNames(res.roles),
            permissions: toNames(res.permissions)
          });
        }
      } catch (e) {
        this.loadError = e;
      } finally {
        this.loading = false;
        this.$nextTick(() => this.$refs.card && this.$refs.card.reset());
      }
    },
    cancel() {
      this.$router.push({ name: "users" });
    },
    payload() {
      const f = this.form;
      const entries = [
        ["name", f.name],
        ["email", f.email],
        ["phone", f.phone],
        ["whatsapp", f.whatsapp || ""],
        ["active", f.active ? "1" : "0"],
        ["userRoles", f.roles.slice()],
        ["userPermissions", f.permissions.slice()]
      ];
      if (f.password) {
        entries.push(["password", f.password], ["confirm_password", f.confirm_password]);
      }
      return entries;
    },
    async save() {
      if (this.saving || !this.canManage) return;
      this.saving = true;
      this.submitError = null;
      this.fieldErr = {};
      try {
        const entries = this.payload();
        if (this.isEdit) {
          await this.$store.dispatch("users/userUpdate", { id: this.id, formData: entries });
        } else {
          const fd = new FormData();
          entries.forEach(([k, v]) => {
            if (Array.isArray(v)) v.forEach(x => fd.append(k + "[]", x));
            else fd.append(k, v);
          });
          await this.$store.dispatch("users/userRegister", fd);
        }
        this.$gds.toast(this.isEdit ? "User updated" : "User created", "success");
        this.leaving = true;
        this.$router.push({ name: "users" });
      } catch (e) {
        this.fieldErr = fieldErrors(e);
        this.submitError = Object.keys(this.fieldErr).length ? "Please fix the highlighted fields." : e;
        window.scrollTo({ top: 0, behavior: "smooth" });
      } finally {
        this.saving = false;
      }
    },
    async remove() {
      const ok = await this.$gds.confirm({
        title: "Delete " + this.form.name + "?",
        text: "The user will lose access. This cannot be undone.",
        confirmText: "Delete",
        danger: true
      });
      if (!ok) return;
      try {
        await this.$store.dispatch("users/userDelete", this.id);
        this.$gds.toast("User deleted", "success");
        this.leaving = true;
        this.$router.push({ name: "users" });
      } catch (e) {
        this.$gds.error(e);
      }
    }
  }
};
</script>

<style lang="scss" scoped>
.pw-meter {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-top: -4px;
}
.pw-meter .v-progress-linear {
  flex: 1;
}
.pw-meter__label {
  font-size: 12px;
  min-width: 56px;
  color: rgba(0, 0, 0, 0.6);
}
</style>
