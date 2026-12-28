<template>
  <div class="gds-sum">
    <div class="gds-sum__who">
      <div class="gds-sum__row">
        <span class="gds-avatar" :class="{ 'is-empty': !patient }" aria-hidden="true">
          {{ patient ? initials(names.main) : "?" }}
        </span>
        <div class="gds-sum__who-text">
          <span class="gds-sum__label">Patient</span>
          <strong v-if="patient" class="gds-sum__value" dir="auto">{{ names.main }}</strong>
          <span v-if="names.other" class="gds-sum__ar" dir="auto">{{ names.other }}</span>
          <small v-if="patient && patient.code" dir="ltr">{{ patient.code }}</small>
          <span v-if="!patient" class="gds-sum__none">Not selected yet</span>
        </div>
        <v-btn
          v-if="!readonly"
          icon
          small
          class="gds-sum__edit"
          aria-label="Edit patient"
          title="Edit patient"
          @click="$emit('goto', 1)"
        >
          <v-icon small>mdi-pencil-outline</v-icon>
        </v-btn>
      </div>
      <div v-if="showDoctor" class="gds-sum__row gds-sum__row--doctor">
        <v-icon color="green darken-2" class="gds-sum__doc-ico"
          >mdi-doctor</v-icon
        >
        <div class="gds-sum__who-text">
          <span class="gds-sum__label">Referring doctor</span>
          <strong v-if="doctor" class="gds-sum__value">{{ doctor.name }}</strong>
          <span v-else class="gds-sum__none">Defaults to you</span>
          <small v-if="doctor && doctor.code" dir="ltr">{{ doctor.code }}</small>
        </div>
      </div>
    </div>

    <p v-if="!hasAny" class="gds-sum__empty">
      <v-icon small class="mr-1">mdi-information-outline</v-icon>
      Nothing selected yet. Choose a purpose, imaging, photography or printing
      option.
    </p>

    <template v-for="g in visibleGroups">
      <div :key="g.id" class="gds-sum__group">
        <div class="gds-sum__group-head">
          <span class="gds-sum__label">{{ g.title }}</span>
          <span class="gds-sum__n">{{ g.items.length }}</span>
        </div>
        <div class="gds-sum__chips">
          <v-chip
            v-for="it in g.items"
            :key="g.id + it.key"
            small
            label
            color="green lighten-5"
            text-color="green darken-4"
            class="gds-sum__chip"
            :close="!readonly"
            close-label="Remove"
            @click:close="$emit('remove', g.id, it.key)"
          >
            {{ it.label }}
          </v-chip>
        </div>
      </div>
    </template>

    <div v-if="notes && notes.trim()" class="gds-sum__group">
      <div class="gds-sum__group-head"><span class="gds-sum__label">Doctor's notes</span></div>
      <div class="gds-sum__notes" dir="auto">{{ notes.trim() }}</div>
    </div>

    <slot name="footer" />
  </div>
</template>

<script>
import { patientNames } from "./config";
import { nameInitials } from "@/utils/people";

export default {
  name: "RequestSummary",
  props: {
    summary: { type: Array, required: true },
    patient: { type: Object, default: null },
    doctor: { type: Object, default: null },
    showDoctor: { type: Boolean, default: false },
    notes: { type: String, default: "" },
    readonly: { type: Boolean, default: false },
  },
  computed: {
    names() {
      return patientNames(this.patient);
    },
    visibleGroups() {
      return this.summary.filter((g) => g.items.length > 0);
    },
    hasAny() {
      return this.summary.some(
        (g) => g.id !== "delivery" && g.items.length > 0
      );
    },
  },
  methods: { initials: nameInitials },
};
</script>
