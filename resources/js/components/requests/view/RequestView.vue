<template>
  <div class="gdv" :class="{ 'gdv--dialog': embedded, 'gdv--rtl': $vuetify.rtl }" id="request-view-sheet">
    <!-- Loading skeleton -->
    <div v-if="loading && !req" class="gdv-skel" aria-busy="true" aria-live="polite">
      <v-skeleton-loader type="heading, list-item-two-line" class="mb-3 rounded-lg"></v-skeleton-loader>
      <v-skeleton-loader type="image" height="90" class="mb-3 rounded-lg"></v-skeleton-loader>
      <div class="gdv-grid">
        <div class="gdv-aside">
          <v-skeleton-loader type="card-heading, list-item-three-line, list-item-two-line" class="mb-3 rounded-lg"></v-skeleton-loader>
        </div>
        <div class="gdv-main">
          <v-skeleton-loader type="card-heading, image, list-item-two-line" class="mb-3 rounded-lg"></v-skeleton-loader>
          <v-skeleton-loader type="card-heading, list-item-two-line, list-item-two-line" class="rounded-lg"></v-skeleton-loader>
        </div>
      </div>
    </div>

    <!-- Error / not found / forbidden -->
    <div v-else-if="error" class="gdv-state" role="alert">
      <v-icon size="56" :color="error.code === 403 ? 'orange darken-1' : 'grey'">
        {{ error.code === 403 ? "mdi-lock-outline" : error.code === 404 ? "mdi-file-search-outline" : "mdi-alert-circle-outline" }}
      </v-icon>
      <h2 class="gdv-state__title">{{ error.title }}</h2>
      <p class="gdv-state__text">{{ error.message }}</p>
      <div class="d-flex justify-center flex-wrap" style="gap: 8px">
        <v-btn v-if="error.code !== 403 && error.code !== 404" color="green darken-2" dark depressed @click="load()">
          <v-icon left>mdi-reload</v-icon> Retry
        </v-btn>
        <v-btn outlined color="green darken-2" @click="$emit('close')">
          <v-icon left>mdi-arrow-left</v-icon> {{ embedded ? "Close" : "Back" }}
        </v-btn>
      </div>
    </div>

    <!-- Content -->
    <template v-else-if="req">
      <!-- Header -->
      <header class="gdv-card gdv-hero" :style="{ '--sc': meta.color }">
        <div class="gdv-hero__top">
          <div class="gdv-hero__id">
            <div class="gdv-hero__label">Request</div>
            <h1 class="gdv-hero__rq">
              {{ req.rqNum }}
              <span v-if="patient.main" class="gdv-hero__patient" dir="auto">{{ patient.main }}</span>
            </h1>
            <div class="gdv-hero__meta">
              <v-chip :color="meta.color" dark small class="font-weight-bold mr-2 gdv-hero__status">
                <v-icon left x-small>{{ meta.icon }}</v-icon>{{ meta.label }}
              </v-chip>
              <span class="gdv-hero__when">
                <v-icon x-small>mdi-calendar-clock</v-icon>
                {{ createdText }}
                <span class="grey--text text--darken-1">({{ createdRelative }})</span>
              </span>
              <span class="gdv-hero__by" v-if="branchLabel">
                <v-icon x-small>mdi-source-branch</v-icon> <strong>{{ branchLabel }}</strong> branch
              </span>
              <span class="gdv-hero__by" v-if="doctorName">
                <v-icon x-small>mdi-stethoscope</v-icon> Requested by <strong>{{ doctorName }}</strong>
              </span>
            </div>
          </div>

          <div class="gdv-hero__tools no-print">
            <v-tooltip bottom v-if="canTransfer">
              <template v-slot:activator="{ on, attrs }">
                <v-btn icon v-bind="attrs" v-on="on" aria-label="Transfer to another branch" @click="transferOpen = true">
                  <v-icon>mdi-swap-horizontal</v-icon>
                </v-btn>
              </template>
              <span>Transfer to another branch</span>
            </v-tooltip>
            <v-tooltip bottom>
              <template v-slot:activator="{ on, attrs }">
                <v-btn icon v-bind="attrs" v-on="on" aria-label="Print" @click="printSheet">
                  <v-icon>mdi-printer</v-icon>
                </v-btn>
              </template>
              <span>Print</span>
            </v-tooltip>
            <v-tooltip bottom>
              <template v-slot:activator="{ on, attrs }">
                <v-btn icon v-bind="attrs" v-on="on" aria-label="Copy link" @click="copyLink">
                  <v-icon>{{ copied ? "mdi-check" : "mdi-link-variant" }}</v-icon>
                </v-btn>
              </template>
              <span>{{ copied ? "Link copied" : "Copy link" }}</span>
            </v-tooltip>
            <v-tooltip bottom v-if="!embedded">
              <template v-slot:activator="{ on, attrs }">
                <v-btn icon v-bind="attrs" v-on="on" aria-label="Close" @click="$emit('close')">
                  <v-icon>mdi-close</v-icon>
                </v-btn>
              </template>
              <span>Close</span>
            </v-tooltip>
          </div>
        </div>

        <!-- Status actions (role aware) -->
        <div class="gdv-actions no-print" v-if="showActions && hasActions">
          <v-btn
            v-if="primaryAction"
            depressed
            dark
            :color="primaryAction.color"
            :loading="updating === primaryAction.target"
            :disabled="!!updating"
            @click="changeStatus(primaryAction)"
          >
            <v-icon left>{{ primaryAction.icon }}</v-icon> {{ primaryAction.label }}
          </v-btn>

          <v-btn
            v-if="doctorCancel"
            outlined
            color="red darken-1"
            :loading="updating === 10"
            :disabled="!!updating"
            @click="changeStatus(cancelAction)"
          >
            <v-icon left>mdi-cancel</v-icon> Cancel request
          </v-btn>

          <v-menu v-if="moreActions.length" offset-y bottom left>
            <!-- no tooltip here: it would sit on top of the first menu item -->
            <template v-slot:activator="{ on, attrs }">
              <v-btn outlined color="green darken-2" :disabled="!!updating" v-bind="attrs" v-on="on">
                <v-icon left>mdi-dots-vertical</v-icon> More actions
              </v-btn>
            </template>
            <v-list dense>
              <v-list-item v-for="a in moreActions" :key="a.target" @click="changeStatus(a)">
                <v-list-item-icon class="mr-3">
                  <v-icon :color="a.color">{{ a.icon }}</v-icon>
                </v-list-item-icon>
                <v-list-item-content>
                  <v-list-item-title>{{ a.label }}</v-list-item-title>
                </v-list-item-content>
              </v-list-item>
            </v-list>
          </v-menu>
        </div>
      </header>

      <!-- Progress -->
      <section class="gdv-card gdv-progress" aria-label="Progress">
        <status-stepper :status="req.status" :history="history" />
      </section>

      <!-- Always shown, above everything else, so nobody has to look for it (or wonder whether there is one) -->
      <section class="gdv-card gdv-notes" aria-label="Doctor's notes">
        <header class="gdv-card__head">
          <v-icon color="amber darken-3" class="mr-2">mdi-note-text-outline</v-icon>
          <h2 class="gdv-card__title">Doctor's notes</h2>
          <v-spacer></v-spacer>
          <v-btn v-if="!noteOpen" text small color="green darken-2" class="no-print" @click="noteOpen = true">
            <v-icon left small>mdi-plus</v-icon>Add note
          </v-btn>
        </header>
        <div class="gdv-card__body">
          <div v-if="!doctorNotes.length" class="grey--text text--darken-1 body-2">No notes were written on this request.</div>
          <div v-for="n in doctorNotes" :key="n.id" class="gdv-notes__item">
            <div dir="auto">{{ n.body }}</div>
            <small v-if="n.meta" class="grey--text text--darken-1">{{ n.meta }}</small>
          </div>
          <div v-if="noteOpen" class="no-print mt-3">
            <v-textarea v-model="noteText" label="Doctor's note" rows="2" auto-grow outlined dense autofocus dir="auto" counter="5000" maxlength="5000" :error-messages="noteError"></v-textarea>
            <v-btn small depressed color="green darken-2" dark :loading="noteSaving" @click="saveNote">Save note</v-btn>
            <v-btn small text :disabled="noteSaving" @click="noteOpen = false">Cancel</v-btn>
          </div>
        </div>
      </section>

      <div class="gdv-grid">
        <!-- Side column: people + delivery -->
        <aside class="gdv-aside">
          <div class="gdv-aside__sticky">
            <section class="gdv-card" aria-label="Patient">
              <header class="gdv-card__head">
                <v-icon color="green darken-2" class="mr-2">mdi-account-circle-outline</v-icon>
                <h2 class="gdv-card__title">Patient</h2>
              </header>
              <div class="gdv-card__body">
                <div class="gdv-person">
                  <v-avatar color="green lighten-5" size="48" class="gdv-person__avatar">
                    <span class="green--text text--darken-3 font-weight-bold">{{ patientInitials }}</span>
                  </v-avatar>
                  <div class="gdv-person__main">
                    <component
                      :is="patientLink ? 'router-link' : 'div'"
                      :to="patientLink || undefined"
                      class="gdv-person__name"
                    >
                      <span dir="auto">{{ patient.main || "Unknown patient" }}</span>
                    </component>
                    <div v-if="patient.other" class="gdv-person__ar">{{ patient.other }}</div>
                    <div v-if="patientCode" class="gdv-person__code" dir="ltr">{{ patientCode }}</div>
                  </div>
                </div>
                <ul class="gdv-contact">
                  <li v-if="patientPhone">
                    <v-icon x-small>mdi-phone</v-icon>
                    <a :href="'tel:' + patientPhone" dir="ltr">{{ patientPhone }}</a>
                  </li>
                  <li v-if="patientEmail">
                    <v-icon x-small>mdi-email-outline</v-icon>
                    <a :href="'mailto:' + patientEmail" dir="ltr">{{ patientEmail }}</a>
                  </li>
                  <li v-if="!patientPhone && !patientEmail" class="grey--text">No contact details on file</li>
                </ul>
                <v-btn
                  v-if="patientLink"
                  small
                  text
                  color="green darken-2"
                  class="no-print ml-n2 mt-1"
                  :to="patientLink"
                >
                  <v-icon left small>mdi-account-details</v-icon> View patient profile
                </v-btn>
              </div>
            </section>

            <section class="gdv-card" aria-label="Doctor">
              <header class="gdv-card__head">
                <v-icon color="green darken-2" class="mr-2">mdi-stethoscope</v-icon>
                <h2 class="gdv-card__title">Referring doctor</h2>
              </header>
              <div class="gdv-card__body">
                <div class="gdv-person">
                  <v-avatar color="blue-grey lighten-5" size="48" class="gdv-person__avatar">
                    <span class="blue-grey--text text--darken-2 font-weight-bold">{{ doctorInitials }}</span>
                  </v-avatar>
                  <div class="gdv-person__main">
                    <component
                      :is="doctorLink ? 'router-link' : 'div'"
                      :to="doctorLink || undefined"
                      class="gdv-person__name"
                    >
                      {{ doctorName || "Unknown doctor" }}
                    </component>
                    <div v-if="doctorCode" class="gdv-person__code" dir="ltr">{{ doctorCode }}</div>
                  </div>
                </div>
                <ul class="gdv-contact" v-if="doctorDetails && (doctorDetails.phone || doctorEmail) && isAdmin">
                  <li v-if="doctorDetails.phone">
                    <v-icon x-small>mdi-phone</v-icon>
                    <a :href="'tel:' + doctorDetails.phone" dir="ltr">{{ doctorDetails.phone }}</a>
                  </li>
                  <li v-if="doctorEmail">
                    <v-icon x-small>mdi-email-outline</v-icon>
                    <a :href="'mailto:' + doctorEmail" dir="ltr">{{ doctorEmail }}</a>
                  </li>
                </ul>
              </div>
            </section>

            <section class="gdv-card" aria-label="Delivery">
              <header class="gdv-card__head">
                <v-icon color="green darken-2" class="mr-2">mdi-package-variant-closed</v-icon>
                <h2 class="gdv-card__title">Delivery</h2>
              </header>
              <div class="gdv-card__body">
                <div v-if="deliveryItems.length" class="gdv-chips">
                  <span class="gdv-chip gdv-chip--delivery" v-for="d in deliveryItems" :key="d.key">
                    <v-icon x-small>{{ d.icon }}</v-icon> {{ d.label }}
                  </span>
                </div>
                <div v-else class="grey--text text--darken-1 body-2">No delivery preference recorded</div>

                <v-divider class="my-3"></v-divider>
                <dl class="gdv-dl">
                  <dt>Created</dt>
                  <dd>{{ createdText }}</dd>
                  <dt>Last update</dt>
                  <dd>
                    {{ updatedText }}
                    <span class="grey--text" v-if="updatedRelative">({{ updatedRelative }})</span>
                  </dd>
                </dl>
              </div>
            </section>
          </div>
        </aside>

        <!-- Main column -->
        <div class="gdv-main">
          <section class="gdv-card" aria-label="Requested services">
            <header class="gdv-card__head">
              <v-icon color="green darken-2" class="mr-2">mdi-clipboard-text-outline</v-icon>
              <h2 class="gdv-card__title">Requested services</h2>
              <v-chip x-small class="ml-2" color="green lighten-5" text-color="green darken-3" v-if="totalServices">
                {{ totalServices }}
              </v-chip>
            </header>
            <div class="gdv-card__body">
              <div v-if="!totalServices" class="gdv-empty">
                <v-icon size="40" color="grey lighten-1">mdi-clipboard-off-outline</v-icon>
                <div class="gdv-empty__title">No services were recorded for this request</div>
              </div>

              <div v-if="groupPurposes.length" class="gdv-group">
                <h3 class="gdv-group__title"><v-icon small color="green darken-2">mdi-bullseye-arrow</v-icon> Purpose</h3>
                <div class="gdv-chips">
                  <span class="gdv-chip" v-for="p in groupPurposes" :key="p.key">
                    <v-icon x-small color="green darken-3">{{ p.icon }}</v-icon> {{ p.label }}
                  </span>
                </div>
              </div>

              <div v-if="groupTwoD.length" class="gdv-group">
                <h3 class="gdv-group__title"><v-icon small color="green darken-2">mdi-scan-helper</v-icon> 2D imaging</h3>
                <div class="gdv-chips">
                  <span class="gdv-chip" v-for="i in groupTwoD" :key="i.key">
                    <v-icon x-small color="green darken-3">mdi-image-outline</v-icon> {{ i.label }}
                  </span>
                </div>
              </div>

              <div v-if="threeDCount" class="gdv-group">
                <h3 class="gdv-group__title">
                  <v-icon small color="green darken-2">mdi-cube-scan</v-icon> 3D imaging (CBCT)
                  <span class="gdv-group__count">{{ threeDCount }} {{ threeDCount === 1 ? "tooth" : "teeth" }}</span>
                </h3>
                <teeth-read-only :value="state.threeD" />
                <div class="gdv-chips mt-2">
                  <span class="gdv-chip gdv-chip--tooth" v-for="t in threeDItems" :key="t.key">{{ t.label }}</span>
                </div>
              </div>

              <div v-if="groupPhotography.length" class="gdv-group">
                <h3 class="gdv-group__title"><v-icon small color="green darken-2">mdi-camera-outline</v-icon> Photography</h3>
                <div class="gdv-chips">
                  <span class="gdv-chip" v-for="i in groupPhotography" :key="i.key">
                    <v-icon x-small color="green darken-3">mdi-camera-outline</v-icon> {{ i.label }}
                  </span>
                </div>
              </div>

              <div v-if="groupPrinting.length" class="gdv-group">
                <h3 class="gdv-group__title"><v-icon small color="green darken-2">mdi-printer-3d</v-icon> 3D printing</h3>
                <div class="gdv-chips">
                  <span class="gdv-chip" v-for="i in groupPrinting" :key="i.key">
                    <v-icon x-small color="green darken-3">mdi-printer-3d</v-icon> {{ i.label }}
                  </span>
                </div>
              </div>

              <details class="gdv-none" v-if="notRequested.length && totalServices">
                <summary>Not requested ({{ notRequested.length }})</summary>
                <ul>
                  <li v-for="n in notRequested" :key="n">{{ n }}</li>
                </ul>
              </details>
            </div>
          </section>

          <!-- notes tied to the process, payment method, patient age (feedback = the rating card below, print = header) -->
          <request-extras
            v-if="req.id"
            ref="extras"
            :key="'extras-' + req.id"
            @notes="noteRows = $event"
            :request-id="req.id"
            :show-feedback="false"
            :show-print="false"
            class="gdv-extras"
          />

          <rate-request v-if="isDoctorOnly && (statusId === 4 || statusId === 5)" :request-id="req.id" />
          <price-card v-if="req.id" :key="'price-' + req.id" :request-id="req.id" />
          <results-panel
            :results="results"
            :can-manage="isAdmin"
            :request-id="req.id"
            :rq-num="req.rqNum"
            @refresh="load(true)"
          />

          <section class="gdv-card" aria-label="Activity">
            <header class="gdv-card__head">
              <v-icon color="green darken-2" class="mr-2">mdi-history</v-icon>
              <h2 class="gdv-card__title">Activity</h2>
            </header>
            <div class="gdv-card__body">
              <v-timeline dense align-top class="gdv-timeline">
                <v-timeline-item
                  v-for="(a, i) in activity"
                  :key="i"
                  small
                  :color="a.color"
                  fill-dot
                >
                  <template v-slot:icon>
                    <v-icon x-small color="white">{{ a.icon }}</v-icon>
                  </template>
                  <div class="gdv-act">
                    <div class="gdv-act__title">{{ a.title }}</div>
                    <div class="gdv-act__sub">
                      <span v-if="a.by">by {{ a.by }} - </span>{{ a.when }}
                      <span class="grey--text" v-if="a.rel">({{ a.rel }})</span>
                    </div>
                  </div>
                </v-timeline-item>
              </v-timeline>
            </div>
          </section>
        </div>
      </div>
    </template>
    <transfer-branch-dialog
      v-if="canTransfer"
      v-model="transferOpen"
      :request-id="req ? Number(req.id) : null"
      :from-branch="req ? Number(req.branch_id) : null"
      :label="'Request ' + (req ? req.rqNum : '')"
      @done="onTransferred"
    />
  </div>
</template>

<script>
import StatusStepper from "./StatusStepper.vue";
import TeethReadOnly from "./TeethReadOnly.vue";
import ResultsPanel from "./ResultsPanel.vue";
import RateRequest from "./RateRequest.vue";
import RequestExtras from "@/components/requests/RequestExtras.vue";
import PriceCard from "./PriceCard.vue";
import TransferBranchDialog from "@/components/TransferBranchDialog.vue";
import { branchState, loadBranches, branchName } from "@/utils/branches";
import {
  PURPOSES,
  TWO_D,
  PHOTOGRAPHY,
  PRINTING,
  DELIVERY,
  buildState,
  buildSummary,
  statusMeta,
  STATUS_ACTION,
  FLOW,
  formatDateTime,
  relativeTime,
  hasAnyRole,
  apiError,
  buildPrintHtml,
} from "./viewModel";
import { myApiClient as api } from "@/services/ServicesConst";
import { nameInitials, patientName, patientOtherName, requestLabel } from "@/utils/people";
import { setTabTitle } from "@/layouts/nav/tabs";

const PURPOSE_MDI = {
  Impaction: "mdi-tooth-outline",
  threeDPrint: "mdi-printer-3d",
  EndoTTT: "mdi-tooth",
  GuidedSurgery: "mdi-crosshairs-gps",
  Implant: "mdi-pin",
  Lesion: "mdi-magnify-scan",
  Orthodontics: "mdi-emoticon-happy-outline",
  PhotoDSD: "mdi-camera-outline",
  TMJ: "mdi-head-flash",
};
const DELIVERY_MDI = { cdOnly: "mdi-disc", cdPlusFilm: "mdi-album", report: "mdi-file-document-outline" };
const ADMIN_ROLES = ["SUPER_ADMIN", "DEVELOPER", "ADMIN"];

export default {
  name: "RequestView",
  components: { StatusStepper, TeethReadOnly, ResultsPanel, RateRequest, PriceCard, RequestExtras, TransferBranchDialog },
  props: {
    // numeric id or RQ number
    requestId: { type: [Number, String], required: true },
    // optional list row used to paint the header while loading
    preview: { type: Object, default: null },
    // true when shown inside the list dialog (the dialog owns the close button)
    embedded: { type: Boolean, default: false },
    // hide every status action (pure read-only)
    readOnly: { type: Boolean, default: false },
  },
  data() {
    return {
      loading: false,
      req: null,
      viewer: { roles: [] },
      transferOpen: false,
      branches: branchState,
      error: null,
      updating: null,
      copied: false,
      copyTimer: null,
      noteRows: null, // the notes as Case details has them, so both places always agree
      noteOpen: false,
      noteText: "",
      noteSaving: false,
      noteError: "",
    };
  },
  computed: {
    roles() {
      return (this.viewer && this.viewer.roles) || [];
    },
    branchLabel() {
      return this.branches.branches.length > 1 && this.req && this.req.branch_id ? branchName(this.req.branch_id) : "";
    },
    canTransfer() {
      return this.branches.branches.filter((b) => b.active).length > 1 && !!(this.req && this.req.branch_id) && hasAnyRole(this.roles, ["SUPER_ADMIN", "DEVELOPER", "ADMIN"]);
    },
    isAdmin() {
      return hasAnyRole(this.roles, ADMIN_ROLES);
    },
    isSuper() {
      return hasAnyRole(this.roles, ["SUPER_ADMIN", "DEVELOPER"]);
    },
    isDoctorOnly() {
      return !this.isAdmin && this.roles.indexOf("DOCTOR") !== -1;
    },
    showActions() {
      return !this.readOnly;
    },
    statusId() {
      return this.req && this.req.status ? Number(this.req.status.id) : 0;
    },
    meta() {
      return statusMeta(this.statusId);
    },
    history() {
      return (this.req && this.req.history) || [];
    },
    results() {
      return (this.req && this.req.results) || [];
    },
    state() {
      return buildState(this.req || {});
    },
    summary() {
      return buildSummary(this.state);
    },
    createdText() {
      return this.req ? formatDateTime(this.req.created_at) : "";
    },
    createdRelative() {
      return this.req ? relativeTime(this.req.created_at) : "";
    },
    updatedText() {
      return this.req ? formatDateTime(this.req.updated_at) : "";
    },
    updatedRelative() {
      return this.req ? relativeTime(this.req.updated_at) : "";
    },

    /* people */
    patientDetails() {
      return (this.req && this.req.patient_details) || null;
    },
    patient() {
      const p = this.patientDetails || (this.req && this.req.patient) || (this.preview && this.preview.patient);
      return { main: patientName(p), other: patientOtherName(p) };
    },
    patientId() {
      return (
        (this.patientDetails && this.patientDetails.id) ||
        (this.req && this.req.patient && this.req.patient.id) ||
        null
      );
    },
    patientInitials() {
      return nameInitials(this.patient.main);
    },
    patientPhone() {
      return this.patientDetails && this.patientDetails.phone ? String(this.patientDetails.phone) : "";
    },
    patientEmail() {
      return this.patientDetails && this.patientDetails.email ? String(this.patientDetails.email) : "";
    },
    patientLink() {
      if (!this.patientId) return null;
      const id = this.patientCode || this.patientId;
      if (this.isAdmin) return { name: "admin-patients", params: { id } };
      if (this.roles.indexOf("DOCTOR") !== -1)
        return { name: "doctor-edit-patient", params: { id } };
      return null;
    },
    patientCode() {
      const p = this.patientDetails || (this.req && this.req.patient);
      return (p && p.code) || "";
    },
    // doctors without a login have a made-up address that nobody can write to
    doctorEmail() {
      const e = String((this.doctorDetails && this.doctorDetails.email) || "");
      return /@no-login\.invalid$/i.test(e) ? "" : e;
    },
    doctorCode() {
      return (this.doctorDetails && this.doctorDetails.code) || "";
    },
    // everything the doctor may read; internal notes stay under Case details
    doctorNotes() {
      if (!this.noteRows) return (this.req && this.req.notes) || [];
      return this.noteRows
        .filter((n) => !n.is_internal)
        .map((n) => ({ id: n.id, body: n.body, meta: [n.author && n.author.name, n.created_at && formatDateTime(n.created_at.replace(" ", "T") + "Z")].filter(Boolean).join(" · ") }));
    },
    title() {
      return this.req ? requestLabel(this.req.rqNum, this.patient.main) : "";
    },
    doctorDetails() {
      return (this.req && this.req.doctor_details) || null;
    },
    doctorName() {
      if (this.doctorDetails && this.doctorDetails.name) return this.doctorDetails.name;
      const d = this.req && this.req.doctor;
      return (d && d.name) || (this.preview && this.preview.doctor && this.preview.doctor.name) || "";
    },
    doctorInitials() {
      return nameInitials(this.doctorName);
    },
    doctorLink() {
      if (!this.doctorCode || !this.isSuper) return null;
      return { name: "admin-doctors-name", params: { id: this.doctorCode } };
    },

    /* services */
    groupPurposes() {
      const out = PURPOSES.filter((p) => this.state.purposes[p.key]).map((p) => ({
        key: p.key,
        label: p.label,
        icon: PURPOSE_MDI[p.key] || "mdi-tooth-outline",
      }));
      if (this.state.otherEnabled)
        out.push({ key: "__other", label: "Other: " + this.state.otherPurpose, icon: "mdi-text-box-outline" });
      return out;
    },
    groupTwoD() {
      const g = this.summary.find((x) => x.id === "twoD");
      return g ? g.items : [];
    },
    threeDItems() {
      const g = this.summary.find((x) => x.id === "threeD");
      return g ? g.items : [];
    },
    threeDCount() {
      return Object.keys(this.state.threeD).filter((k) => this.state.threeD[k]).length;
    },
    groupPhotography() {
      return PHOTOGRAPHY.filter((i) => this.state.photography[i.key]);
    },
    groupPrinting() {
      return PRINTING.filter((i) => this.state.printing[i.key]);
    },
    deliveryItems() {
      return DELIVERY.filter((i) => this.state.delivery[i.key]).map((i) => ({
        key: i.key,
        label: i.label,
        icon: DELIVERY_MDI[i.key] || "mdi-package-variant-closed",
      }));
    },
    totalServices() {
      return (
        this.groupPurposes.length +
        this.groupTwoD.length +
        this.threeDCount +
        this.groupPhotography.length +
        this.groupPrinting.length
      );
    },
    notRequested() {
      const out = [];
      if (!this.groupPurposes.length) out.push("No purpose selected");
      if (!this.groupTwoD.length) out.push("No 2D imaging requested");
      if (!this.threeDCount) out.push("No 3D imaging requested");
      if (!this.groupPhotography.length) out.push("No photography requested");
      if (!this.groupPrinting.length) out.push("No 3D printing requested");
      return out;
    },

    /* actions */
    actionDefs() {
      const mk = (target, label, icon, color) => ({ target, label, icon, color });
      return {
        2: mk(2, "Accept request", "mdi-check-circle-outline", "#00897b"),
        3: mk(3, "Start processing", "mdi-progress-clock", "#fb8c00"),
        4: mk(4, "Mark as done", "mdi-check-all", "#43a047"),
        5: mk(5, "Mark as delivered", "mdi-truck-delivery", "#1b5e20"),
        9: mk(9, "Reject request", "mdi-close-circle-outline", "#e53935"),
        10: mk(10, "Cancel request", "mdi-cancel", "#757575"),
        1: mk(1, "Reopen request", "mdi-restore", "#1e88e5"),
      };
    },
    cancelAction() {
      return this.actionDefs[10];
    },
    primaryAction() {
      if (!this.isAdmin) return null;
      const next = { 1: 2, 2: 3, 3: 4, 4: 5 }[this.statusId];
      return next ? this.actionDefs[next] : null;
    },
    doctorCancel() {
      return this.isDoctorOnly && (this.statusId === 1 || this.statusId === 2);
    },
    moreActions() {
      if (!this.isAdmin) return [];
      const out = [];
      const cur = this.statusId;
      const primary = this.primaryAction ? this.primaryAction.target : null;
      if (cur === 9 || cur === 10) {
        out.push(this.actionDefs[1]);
        return out;
      }
      FLOW.forEach((id) => {
        if (id !== 1 && id !== cur && id !== primary) out.push(this.actionDefs[id]);
      });
      if (cur <= 3) {
        out.push(this.actionDefs[9]);
        out.push(this.actionDefs[10]);
      }
      return out;
    },
    hasActions() {
      return !!(this.primaryAction || this.doctorCancel || this.moreActions.length);
    },

    /* activity */
    activity() {
      const items = [];
      this.history.forEach((h) => {
        const m = statusMeta(h.id);
        items.push({
          ts: h.at,
          title: h.id === 1 ? "Request dispatched" : "Status changed to " + m.label,
          by: h.by,
          color: m.color,
          icon: m.icon,
        });
      });
      this.results.forEach((r) => {
        items.push({
          ts: r.uploaded_at,
          title: "Result file added: " + r.file_name,
          by: r.uploaded_by,
          color: "#5c6bc0",
          icon: "mdi-file-upload-outline",
        });
      });
      items.sort((a, b) => String(b.ts || "").localeCompare(String(a.ts || "")));
      return items.map((i) => ({
        title: i.title,
        by: i.by,
        color: i.color,
        icon: i.icon,
        when: formatDateTime(i.ts),
        rel: relativeTime(i.ts),
      }));
    },
  },
  watch: {
    requestId() {
      this.load();
    },
  },
  created() {
    loadBranches();
    this.load();
  },
  beforeDestroy() {
    if (this.copyTimer) clearTimeout(this.copyTimer);
  },
  methods: {
    saveNote() {
      const body = this.noteText.trim();
      if (!body) {
        this.noteError = "Write the note first.";
        return;
      }
      this.noteSaving = true;
      this.noteError = "";
      api
        .post("/scanrequest/" + this.req.id + "/notes", { body, is_internal: false })
        .then(() => {
          this.noteText = "";
          this.noteOpen = false;
          return this.$refs.extras && this.$refs.extras.load();
        })
        .catch((e) => {
          this.noteError = (e.response && e.response.data && e.response.data.message) || "Could not save the note. Please try again.";
        })
        .finally(() => (this.noteSaving = false));
    },
    onTransferred(d) {
      this.$emit("transferred", d);
      this.$store.dispatch("notifications/pushSuccessNotify", d.message);
      // a branch user can no longer see the request once it is in another branch
      if (this.branches.restricted && !this.embedded) this.$router.back();
      else this.load();
    },
    load(silent) {
      if (!silent) {
        this.loading = true;
        this.error = null;
      }
      return this.$store
        .dispatch("scanRequest/getRequestsListById", this.requestId)
        .then((res) => {
          const item = res && res.data && res.data[0];
          if (!item) {
            this.req = null;
            this.error = {
              code: 404,
              title: "Request not found",
              message:
                "This request does not exist, was removed, or is not one of your requests. Check the link and try again.",
            };
            return;
          }
          if (!this.req || this.req.id !== item.id) this.noteRows = null;
          this.req = item;
          this.error = null;
          this.viewer = res.viewer || { roles: [] };
          if (!this.embedded) setTabTitle(this.$route.path, this.title);
          this.$emit("loaded", item, this.title);
        })
        .catch((err) => {
          const code = err && err.response ? err.response.status : 0;
          if (silent && this.req) {
            this.$toasted.error(apiError(err), { position: "top-center" }).goAway(4000);
            return;
          }
          this.req = null;
          this.error = {
            code,
            title:
              code === 403
                ? "You do not have access to this request"
                : code === 404
                ? "Request not found"
                : "We could not load this request",
            message:
              code === 403
                ? "Your account is not allowed to view this request. If you think this is a mistake, contact an administrator."
                : code === 404
                ? "This request does not exist or was removed."
                : apiError(err),
          };
        })
        .then(() => {
          this.loading = false;
        });
    },

    changeStatus(action) {
      if (!this.req || this.updating) return;
      const danger = action.target === 9 || action.target === 10;
      this.$swal
        .fire({
          title: action.label + "?",
          text: "Request " + this.title + " will be set to " + statusMeta(action.target).label + ".",
          icon: danger ? "warning" : "question",
          showCancelButton: true,
          confirmButtonText: "Yes, " + action.label.charAt(0).toLowerCase() + action.label.slice(1),
          cancelButtonText: "Keep as is",
          confirmButtonColor: danger ? "#d33" : "#138012",
        })
        .then((r) => {
          if (!r.isConfirmed) return null;
          this.updating = action.target;
          return this.$store
            .dispatch("scanRequest/acceptRequest", { id: this.req.id, action: STATUS_ACTION[action.target] })
            .then((res) => {
              const st = res && res[0] && res[0].status ? res[0].status : { id: action.target, text: STATUS_ACTION[action.target] };
              this.req = Object.assign({}, this.req, { status: st });
              this.$toasted
                .success((res && res.message) || "Status updated", { position: "top-center" })
                .goAway(3000);
              this.$emit("status-changed", { id: this.req.id, status: st });
              return this.load(true);
            })
            .catch((err) => {
              this.$swal.fire({
                title: "Could not change the status",
                text: apiError(err),
                icon: "error",
                confirmButtonColor: "#138012",
              });
            });
        })
        .then(() => {
          this.updating = null;
        });
    },

    requestUrl() {
      let href = "";
      try {
        const doctorOnly = this.isDoctorOnly;
        const route = doctorOnly
          ? { name: "doctor-request-view", params: { rqNum: this.req.rqNum, id: this.req.id } }
          : { name: "request-view", params: { id: this.req.id } };
        href = this.$router.resolve(route).href;
      } catch (e) {
        href = window.location.pathname;
      }
      return window.location.origin + href;
    },
    copyLink() {
      if (!this.req) return;
      const url = this.requestUrl();
      const done = (ok) => {
        this.copied = ok;
        if (ok) {
          this.$toasted.success("Link copied", { position: "top-center" }).goAway(2000);
          if (this.copyTimer) clearTimeout(this.copyTimer);
          this.copyTimer = setTimeout(() => (this.copied = false), 2000);
        } else {
          this.$toasted.error("Could not copy. Copy it manually: " + url, { position: "top-center" }).goAway(5000);
        }
      };
      try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(url).then(() => done(true), () => this.fallbackCopy(url, done));
          return;
        }
      } catch (e) {
        /* fall through */
      }
      this.fallbackCopy(url, done);
    },
    fallbackCopy(text, done) {
      try {
        const ta = document.createElement("textarea");
        ta.value = text;
        ta.setAttribute("readonly", "");
        ta.style.position = "fixed";
        ta.style.opacity = "0";
        document.body.appendChild(ta);
        ta.select();
        const ok = document.execCommand("copy");
        document.body.removeChild(ta);
        done(!!ok);
      } catch (e) {
        done(false);
      }
    },

    printSheet() {
      if (!this.req) return;
      const html = buildPrintHtml(this.req, this.state);
      let w = null;
      try {
        w = window.open("", "_blank", "width=900,height=900,scrollbars=yes");
      } catch (e) {
        w = null;
      }
      if (!w) {
        this.$toasted.error("Please allow pop-ups to print this request.", { position: "top-center" }).goAway(4000);
        return;
      }
      w.document.open();
      w.document.write(html);
      w.document.close();
      w.focus();
      setTimeout(() => {
        try {
          w.print();
        } catch (e) {
          /* user can print manually */
        }
      }, 300);
    },
  },
};
</script>

<style>
.gdv-hero__patient {
  margin-inline-start: 10px;
  font-weight: 600;
  color: var(--gds-text, #263238);
}
.gdv-person__code {
  font-size: 0.8125rem;
  color: #138012;
}
.gdv-notes__item {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.gdv-notes__item + .gdv-notes__item {
  margin-top: 8px;
}
.gdv {
  --gdv-green: #138012;
  max-width: none;
  margin: 0 auto;
  color: #263238;
}
.gdv--dialog {
  max-width: none;
}
.gdv-card {
  background: var(--gds-surface);
  border: 1px solid #e3ebe4;
  border-radius: 16px;
  box-shadow: 0 1px 3px rgba(19, 128, 18, 0.06);
  margin-bottom: 14px;
  overflow: hidden;
}
.gdv-card__head {
  display: flex;
  flex-wrap: wrap;
  row-gap: 6px;
  align-items: center;
  padding: 12px 16px;
  background: #f4faf4;
  border-bottom: 1px solid #e3ebe4;
}
.gdv-card__title {
  font-size: 15px;
  font-weight: 600;
  margin: 0;
  color: #1b5e20;
}
.gdv-card__body {
  padding: 14px 16px;
}

/* hero */
.gdv-hero {
  border-top: 5px solid var(--sc, #138012);
  padding: 14px 16px 14px;
}
.gdv-hero__top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 8px;
}
.gdv-hero__label {
  font-size: 11px;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: #78909c;
}
.gdv-hero__rq {
  font-size: 28px;
  line-height: 1.15;
  font-weight: 700;
  margin: 0 0 8px;
  color: #138012;
  word-break: break-all;
}
.gdv-hero__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 14px;
  font-size: 13px;
}
.gdv-hero__tools {
  display: flex;
  flex: none;
}
.gdv-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 14px;
  padding-top: 12px;
  border-top: 1px dashed #dbe7dc;
}
.gdv-progress {
  padding: 18px 8px 14px;
}

/* grid */
.gdv-grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0 16px;
}
@media (min-width: 960px) {
  .gdv-grid {
    grid-template-columns: minmax(0, 1fr) 340px;
  }
  .gdv-main {
    grid-column: 1;
    grid-row: 1;
  }
  .gdv-aside {
    grid-column: 2;
    grid-row: 1;
  }
  .gdv-aside__sticky {
    position: sticky;
    top: 72px;
  }
  .gdv--dialog .gdv-aside__sticky {
    top: 8px;
  }
}

/* people */
.gdv-person {
  display: flex;
  align-items: center;
  gap: 12px;
}
.gdv-person__avatar {
  flex: none;
}
.gdv-person__main {
  min-width: 0;
}
.gdv-person__name {
  font-weight: 600;
  font-size: 16px;
  color: #1b5e20 !important;
  text-decoration: none;
  display: block;
  word-break: break-word;
}
a.gdv-person__name:hover {
  text-decoration: underline;
}
.gdv-person__ar {
  font-size: 15px;
  color: #455a64;
}
.gdv-contact {
  list-style: none;
  margin: 12px 0 0;
  padding: 0;
  font-size: 13px;
}
.gdv-contact li {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 3px 0;
  word-break: break-all;
}
.gdv-dl {
  display: grid;
  grid-template-columns: auto 1fr;
  gap: 4px 12px;
  margin: 0;
  font-size: 13px;
}
.gdv-dl dt {
  color: #78909c;
}
.gdv-dl dd {
  margin: 0;
}

/* services */
.gdv-group + .gdv-group {
  margin-top: 16px;
  padding-top: 14px;
  border-top: 1px solid #eef3ee;
}
.gdv-group__title {
  font-size: 13px;
  font-weight: 600;
  margin: 0 0 8px;
  color: #37474f;
  display: flex;
  align-items: center;
  gap: 6px;
}
.gdv-group__count {
  margin-inline-start: auto;
  font-weight: 500;
  font-size: 12px;
  color: #138012;
}
.gdv-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.gdv-chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  background: #e8f5e9;
  color: #1b5e20;
  border: 1px solid #c8e6c9;
  border-radius: 999px;
  padding: 5px 12px;
  font-size: 13px;
  line-height: 1.2;
}
.gdv-chip--tooth {
  padding: 2px 9px;
  font-size: 12px;
  background: var(--gds-surface);
  font-weight: 600;
}
.gdv-chip--delivery {
  background: var(--gds-surface);
  border-color: #81c784;
}
.gdv-none {
  margin-top: 14px;
  font-size: 12.5px;
  color: #78909c;
}
.gdv-none summary {
  cursor: pointer;
  outline: none;
}
.gdv-none ul {
  margin: 6px 0 0;
  padding-inline-start: 18px;
}

/* empty / error */
.gdv-empty {
  text-align: center;
  padding: 18px 8px;
}
.gdv-empty__title {
  font-weight: 600;
  margin-top: 6px;
}
.gdv-state {
  text-align: center;
  padding: 48px 16px;
}
.gdv-state__title {
  font-size: 20px;
  margin: 12px 0 6px;
}
.gdv-state__text {
  color: #607d8b;
  max-width: 460px;
  margin: 0 auto 18px;
}

/* activity */
.gdv-timeline.v-timeline {
  padding-top: 0;
}
.gdv-act__title {
  font-size: 14px;
  font-weight: 600;
  word-break: break-word;
}
.gdv-act__sub {
  font-size: 12px;
  color: #607d8b;
}

@media (max-width: 599px) {
  .gdv-hero__rq {
    font-size: 23px;
  }
  .gdv-actions .v-btn {
    flex: 1 1 100%;
  }
  .gdv-card__body {
    padding: 12px;
  }
}
@media print {
  .no-print {
    display: none !important;
  }
}
</style>
