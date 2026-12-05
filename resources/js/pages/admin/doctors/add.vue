<template>
    <v-dialog v-model="dialog" persistent max-width="640px">
        <template v-slot:activator="{ on, attrs }">
            <v-btn
                color="success"
                small
                dark
                class="mr-2"
                v-bind="attrs"
                v-on="on"
                title="Add a new doctor"
                aria-label="Add a new doctor"
            >
                <v-icon left small>mdi-account-plus</v-icon>
                Add Doctor
            </v-btn>
        </template>
        <v-card>
            <v-card-title>
                <span class="headline">Add Doctor</span>
            </v-card-title>
            <v-form ref="form" v-model="valid" @submit.prevent="save">
                <v-card-text>
                    <v-alert v-if="formError" type="error" dense text>{{
                        formError
                    }}</v-alert>
                    <v-row dense>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.name"
                                label="Name (English)*"
                                :rules="[rules.required]"
                                :error-messages="errors.name"
                                dense
                            ></v-text-field>
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.name_ar"
                                label="Arabic name"
                                :error-messages="errors.name_ar"
                                dense
                            ></v-text-field>
                        </v-col>
                        <v-col cols="12">
                            <v-text-field
                                v-model="form.email"
                                label="Email*"
                                type="email"
                                :rules="[rules.required, rules.email]"
                                :error-messages="errors.email"
                                dense
                            ></v-text-field>
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.phone"
                                label="Phone*"
                                :rules="[rules.required]"
                                :error-messages="errors.phone"
                                dense
                            ></v-text-field>
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.whatsapp"
                                label="WhatsApp"
                                :error-messages="errors.whatsapp"
                                dense
                            ></v-text-field>
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.password"
                                label="Password* (min 8)"
                                type="password"
                                autocomplete="new-password"
                                :rules="[rules.required, rules.min8]"
                                :error-messages="errors.password"
                                dense
                            ></v-text-field>
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.confirm_password"
                                label="Confirm password*"
                                type="password"
                                autocomplete="new-password"
                                :rules="[rules.required, rules.match]"
                                :error-messages="errors.confirm_password"
                                dense
                            ></v-text-field>
                        </v-col>
                        <v-col cols="12">
                            <v-switch
                                v-model="form.active"
                                label="Active"
                                color="success"
                                dense
                                hide-details
                            ></v-switch>
                        </v-col>
                    </v-row>
                    <small>*indicates required field</small>
                </v-card-text>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn text :disabled="saving" @click="close">Cancel</v-btn>
                    <v-btn
                        color="success"
                        type="submit"
                        :loading="saving"
                        :disabled="saving"
                        >Save</v-btn
                    >
                </v-card-actions>
            </v-form>
        </v-card>
    </v-dialog>
</template>

<script>
import DoctorServices from "@/services/DoctorServices";
const blank = () => ({
    name: "",
    name_ar: "",
    email: "",
    phone: "",
    whatsapp: "",
    password: "",
    confirm_password: "",
    active: true
});
export default {
    name: "AddDoctor",
    data() {
        return {
            dialog: false,
            valid: true,
            saving: false,
            formError: "",
            errors: {},
            form: blank(),
            rules: {
                required: v => !!v || "Required",
                email: v => /.+@.+\..+/.test(v || "") || "Invalid e-mail",
                min8: v => (v || "").length >= 8 || "At least 8 characters",
                match: v => v === this.form.password || "Passwords do not match"
            }
        };
    },
    methods: {
        close() {
            this.dialog = false;
            this.form = blank();
            this.errors = {};
            this.formError = "";
            if (this.$refs.form) this.$refs.form.resetValidation();
        },
        save() {
            this.errors = {};
            this.formError = "";
            if (this.$refs.form && !this.$refs.form.validate()) return;
            this.saving = true;
            DoctorServices.createDoctor(this.form)
                .then(res => {
                    this.saving = false;
                    this.$toasted
                        .success(
                            (res.data && res.data.Message) ||
                                "Doctor registered successfully",
                            { position: "top-center" }
                        )
                        .goAway(3000);
                    this.$emit("created", res.data.doctor);
                    this.close();
                })
                .catch(err => {
                    this.saving = false;
                    const r = err.response;
                    if (r && r.status === 422 && r.data) {
                        this.errors = r.data.errors || {};
                        this.formError = r.data.Message || "Validation failed";
                    } else if (r && r.status === 403) {
                        this.formError = "You are not authorized to add doctors";
                    } else {
                        this.formError =
                            (r && r.data && r.data.Message) ||
                            "Could not save the doctor, please try again";
                    }
                });
        }
    }
};
</script>
