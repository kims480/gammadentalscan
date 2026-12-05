<template>
  <v-dialog v-model="dialog" persistent max-width="560px">
    <template v-slot:activator="{ on, attrs }">
      <v-icon
        class="mr-2"
        color="success"
        v-bind="attrs"
        v-on="on"
        title="Edit doctor"
        aria-label="Edit doctor"
        @click="reset"
      >
        mdi-account-edit
      </v-icon>
    </template>
    <v-card class="dialog-edit">
      <v-card-title>
        <span class="headline">Edit Doctor</span>
      </v-card-title>
      <v-card-text>
        <v-alert v-if="formError" type="error" dense text>{{
          formError
        }}</v-alert>
        <v-row dense>
          <v-col cols="12" sm="6">
            <v-text-field
              v-model="form.name"
              label="Name (English)*"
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
              v-model="form.whatsapp"
              label="WhatsApp"
              :error-messages="errors.whatsapp"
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
        <v-btn text :disabled="saving" @click="dialog = false">Close</v-btn>
        <v-btn
          color="success"
          text
          :loading="saving"
          :disabled="saving || !form.name"
          @click="save"
          >Save</v-btn
        >
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script>
import DoctorServices from "@/services/DoctorServices";
export default {
  props: ["user"],
  data: () => ({
    dialog: false,
    saving: false,
    formError: "",
    errors: {},
    form: { name: "", name_ar: "", whatsapp: "", active: true }
  }),
  methods: {
    reset() {
      const u = this.user || {};
      this.errors = {};
      this.formError = "";
      this.form = {
        name: u.name || "",
        name_ar: u.name_ar || "",
        whatsapp: u.whatsapp || "",
        active: u.active == 1
      };
    },
    save() {
      this.saving = true;
      this.errors = {};
      this.formError = "";
      DoctorServices.updateDoctor(this.user.id, this.form)
        .then(res => {
          this.saving = false;
          this.$toasted
            .success("Doctor updated", { position: "top-center" })
            .goAway(3000);
          this.$emit("updated", res.data.doctor);
          this.dialog = false;
        })
        .catch(err => {
          this.saving = false;
          const r = err.response;
          if (r && r.status === 422 && r.data) {
            this.errors = r.data.errors || {};
            this.formError = r.data.Message || "Validation failed";
          } else if (r && r.status === 403) {
            this.formError = "You are not authorized to edit doctors";
          } else {
            this.formError = "Could not update the doctor";
          }
        });
    }
  }
};
</script>
<style lang="scss" scoped>
.dialog-edit {
  transform: none;
}
</style>
