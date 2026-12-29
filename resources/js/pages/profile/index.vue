<template>
    <v-container class="profile-page" fluid>
        <v-row justify="center">
            <v-col cols="12">
                <v-card class="mb-4" elevation="2">
                    <v-card-text>
                        <v-row align="center">
                            <v-col cols="12" sm="auto" class="text-center">
                                <v-badge bottom overlap offset-x="22" offset-y="22" color="transparent">
                                    <template v-slot:badge>
                                        <v-btn fab x-small color="green darken-2" dark @click="$refs.photo.click()">
                                            <v-icon small>mdi-camera</v-icon>
                                        </v-btn>
                                    </template>
                                    <v-avatar size="104" color="green lighten-4">
                                        <img v-if="photoPreview || profile.photo" :src="photoPreview || profile.photo" alt="photo" />
                                        <span v-else class="display-1 green--text text--darken-2">{{ initials }}</span>
                                    </v-avatar>
                                </v-badge>
                                <input ref="photo" type="file" accept="image/*" class="d-none" @change="onPhoto" />
                            </v-col>
                            <v-col cols="12" sm>
                                <div class="headline font-weight-bold">{{ profile.name }}</div>
                                <div class="grey--text text--darken-1">{{ profile.email }}</div>
                                <div class="mt-2">
                                    <v-chip v-for="r in profile.roles" :key="r" small color="green" dark class="mr-1 mb-1">
                                        {{ r }}
                                    </v-chip>
                                    <v-chip small :color="profile.active ? 'green lighten-4' : 'red lighten-4'" class="mb-1">
                                        {{ profile.active ? "Active" : "Inactive" }}
                                    </v-chip>
                                </div>
                                <div class="mt-2 body-2">
                                    <span v-if="profile.phone" class="mr-4"><v-icon small>mdi-phone</v-icon> {{ profile.phone }}</span>
                                    <span v-if="profile.whatsapp"><v-icon small>mdi-whatsapp</v-icon> {{ profile.whatsapp }}</span>
                                </div>
                            </v-col>
                        </v-row>
                    </v-card-text>
                </v-card>

                <v-alert v-if="loadError" type="error" dense text>{{ loadError }}</v-alert>

                <theme-picker class="mb-4" />

                <v-card elevation="2">
                    <v-tabs v-model="tab" color="green darken-2" grow>
                        <v-tab>Details</v-tab>
                        <v-tab>Security</v-tab>
                        <v-tab v-if="isDoctor">Notifications</v-tab>
                    </v-tabs>
                    <v-divider />
                    <v-tabs-items v-model="tab">
                        <!-- Details -->
                        <v-tab-item>
                            <v-form ref="detailsForm" class="pa-4" @submit.prevent="saveDetails">
                                <v-row>
                                    <v-col cols="12" md="6">
                                        <v-text-field v-model="form.name" label="Name" outlined dense
                                            :rules="[v => !!v || 'Name is required']" :error-messages="err('name')" />
                                    </v-col>
                                    <v-col cols="12" md="6">
                                        <v-text-field :value="profile.email" label="Email" outlined dense disabled
                                            hint="Email cannot be changed here" persistent-hint />
                                    </v-col>
                                    <v-col cols="12" md="6">
                                        <v-text-field v-model="form.phone" label="Phone" outlined dense
                                            :error-messages="err('phone')" />
                                    </v-col>
                                    <v-col cols="12" md="6">
                                        <v-text-field v-model="form.whatsapp" label="WhatsApp" outlined dense
                                            :error-messages="err('whatsapp')" />
                                    </v-col>
                                    <v-col v-if="isDoctor" cols="12" md="6">
                                        <v-text-field v-model="form.name_ar" label="Name (Arabic)" outlined dense
                                            :error-messages="err('name_ar')" />
                                    </v-col>
                                    <v-col v-if="photoError" cols="12">
                                        <v-alert type="error" dense text>{{ photoError }}</v-alert>
                                    </v-col>
                                </v-row>
                                <v-btn type="submit" color="green darken-2" dark :loading="saving">Save changes</v-btn>
                            </v-form>
                        </v-tab-item>

                        <!-- Security -->
                        <v-tab-item>
                            <v-form ref="pwForm" class="pa-4" @submit.prevent="savePassword">
                                <v-row>
                                    <v-col cols="12" md="6">
                                        <v-text-field v-model="pw.current_password" label="Current password" type="password"
                                            outlined dense autocomplete="current-password"
                                            :error-messages="err('current_password')" />
                                    </v-col>
                                </v-row>
                                <v-row>
                                    <v-col cols="12" md="6">
                                        <v-text-field v-model="pw.password" label="New password" type="password" outlined dense
                                            autocomplete="new-password" :rules="[v => (v || '').length >= 8 || 'At least 8 characters']"
                                            :error-messages="err('password')" />
                                    </v-col>
                                    <v-col cols="12" md="6">
                                        <v-text-field v-model="pw.password_confirmation" label="Confirm new password"
                                            type="password" outlined dense autocomplete="new-password"
                                            :rules="[v => v === pw.password || 'Passwords do not match']" />
                                    </v-col>
                                </v-row>
                                <v-btn type="submit" color="green darken-2" dark :loading="savingPw">Change password</v-btn>
                            </v-form>
                        </v-tab-item>

                        <!-- Notifications (doctors) -->
                        <v-tab-item v-if="isDoctor">
                            <div class="pa-4">
                                <v-switch v-model="form.interstedToRecvMails" color="green" inset
                                    label="Email me about my scan requests" />
                                <v-switch v-model="form.interstedToRecvNot" color="green" inset
                                    label="Show in-app notifications for my scan requests" />
                                <v-btn color="green darken-2" dark :loading="saving" @click="saveDetails">Save preferences</v-btn>
                            </div>
                        </v-tab-item>
                    </v-tabs-items>
                </v-card>
            </v-col>
        </v-row>
        <v-snackbar v-model="snack.show" :color="snack.color" top timeout="3500">{{ snack.text }}</v-snackbar>
    </v-container>
</template>

<script>
import api from "@/services/PlainApi";
import ThemePicker from "@/components/ThemePicker";

export default {
    name: "ProfilePage",
    components: { ThemePicker },
    metaInfo: { title: "My Profile" },
    data() {
        return {
            tab: 0,
            profile: { roles: [], name: "", email: "" },
            form: {
                name: "",
                phone: "",
                whatsapp: "",
                name_ar: "",
                interstedToRecvMails: true,
                interstedToRecvNot: true
            },
            pw: { current_password: "", password: "", password_confirmation: "" },
            photoFile: null,
            photoPreview: null,
            photoError: "",
            errors: {},
            loadError: "",
            saving: false,
            savingPw: false,
            snack: { show: false, text: "", color: "success" }
        };
    },
    computed: {
        isDoctor() {
            return !!this.profile.doctor;
        },
        initials() {
            return (this.profile.name || "?")
                .split(" ")
                .filter(Boolean)
                .slice(0, 2)
                .map(s => s[0].toUpperCase())
                .join("");
        }
    },
    created() {
        this.load();
    },
    methods: {
        err(field) {
            return this.errors[field] || [];
        },
        notify(text, color = "success") {
            this.snack = { show: true, text, color };
        },
        applyProfile(p) {
            this.profile = p;
            this.form.name = p.name || "";
            this.form.phone = p.phone || "";
            this.form.whatsapp = p.whatsapp || "";
            if (p.doctor) {
                this.form.name_ar = p.doctor.name_ar || "";
                this.form.interstedToRecvMails = !!p.doctor.interstedToRecvMails;
                this.form.interstedToRecvNot = !!p.doctor.interstedToRecvNot;
            }
        },
        async load() {
            try {
                const { data } = await api.get("/profile");
                this.applyProfile(data.profile);
                if (this.$route.query.tab === "notifications" && this.isDoctor) this.tab = 2;
            } catch (e) {
                this.loadError = "Could not load your profile.";
            }
        },
        onPhoto(e) {
            const f = e.target.files && e.target.files[0];
            this.photoError = "";
            if (!f) return;
            if (f.size > 2 * 1024 * 1024) {
                this.photoError = "Photo must be 2MB or smaller";
                return;
            }
            this.photoFile = f;
            this.photoPreview = URL.createObjectURL(f);
            this.tab = 0;
            this.saveDetails();
        },
        async saveDetails() {
            if (this.$refs.detailsForm && !this.$refs.detailsForm.validate()) return;
            this.saving = true;
            this.errors = {};
            this.photoError = "";
            const fd = new FormData();
            fd.append("_method", "PUT");
            fd.append("name", this.form.name);
            fd.append("phone", this.form.phone || "");
            fd.append("whatsapp", this.form.whatsapp || "");
            if (this.isDoctor) {
                fd.append("name_ar", this.form.name_ar || "");
                fd.append("interstedToRecvMails", this.form.interstedToRecvMails ? 1 : 0);
                fd.append("interstedToRecvNot", this.form.interstedToRecvNot ? 1 : 0);
            }
            if (this.photoFile) fd.append("photo", this.photoFile);
            try {
                const { data } = await api.post("/profile", fd);
                this.photoFile = null;
                this.photoPreview = null;
                this.applyProfile(data.profile);
                this.notify("Profile updated");
                this.$store.dispatch("auth/user");
            } catch (e) {
                const r = e.response;
                if (r && r.status === 422) {
                    this.errors = r.data.errors || {};
                    if (this.errors.photo) this.photoError = this.errors.photo[0];
                    this.notify("Please fix the highlighted fields", "error");
                } else {
                    this.notify("Could not save your profile", "error");
                }
            } finally {
                this.saving = false;
            }
        },
        async savePassword() {
            if (!this.$refs.pwForm.validate()) return;
            this.savingPw = true;
            this.errors = {};
            try {
                await api.put("/profile/password", this.pw);
                this.pw = { current_password: "", password: "", password_confirmation: "" };
                this.$refs.pwForm.resetValidation();
                this.notify("Password changed");
            } catch (e) {
                const r = e.response;
                if (r && r.status === 422) {
                    this.errors = r.data.errors || {};
                    this.notify("Please fix the highlighted fields", "error");
                } else {
                    this.notify("Could not change the password", "error");
                }
            } finally {
                this.savingPw = false;
            }
        }
    }
};
</script>
