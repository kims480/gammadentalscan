<template>
  <div
    class="gds-nr"
    :class="{ 'gds-nr--bar': !isDesktop }"
    :dir="$vuetify.rtl ? 'rtl' : 'ltr'"
  >
    <!-- Printable sheet (used by the Print action; hidden on screen) -->
    <div id="request-form" style="display: none">
      <div id="request-logo"><Logo /></div>
      <h2 style="margin: 12px 0 4px">Scan Request</h2>
      <p style="margin: 0 0 12px; color: #555">{{ printDate }}</p>
      <p style="margin: 4px 0">
        <strong>Patient:</strong>
        <span dir="auto">{{ names(state.patient).main || "-" }}</span>
        <template v-if="names(state.patient).other"> ({{ names(state.patient).other }})</template>
        <template v-if="state.patient && state.patient.code"> - {{ state.patient.code }}</template>
      </p>
      <p v-if="showDoctor" style="margin: 4px 0">
        <strong>Doctor:</strong> {{ state.doctor ? state.doctor.name : "-" }}
        <template v-if="state.doctor && state.doctor.code"> - {{ state.doctor.code }}</template>
      </p>
      <p
        v-for="g in summary"
        v-show="g.items.length"
        :key="'p' + g.id"
        style="margin: 4px 0"
      >
        <strong>{{ g.title }}:</strong>
        {{ g.items.map((i) => i.label).join(", ") }}
      </p>
      <p v-if="state.notes.trim()" style="margin: 4px 0; white-space: pre-wrap" dir="auto"><strong>Doctor's notes:</strong> {{ state.notes.trim() }}</p>
      <div v-if="cnt.threeD" style="max-width: 640px; margin-top: 12px">
        <strong>3D imaging (CBCT)</strong>
        <dental-chart :value="state.threeD" />
      </div>
    </div>

    <!-- Page header -->
    <header class="gds-nr__head">
      <div class="gds-nr__head-text">
        <h1 class="gds-nr__title">New scan request</h1>
      </div>
      <div class="gds-nr__head-actions">
        <v-btn
          outlined
          color="green darken-2"
          class="gds-btn44"
          aria-label="Print request form"
          title="Print request form"
          @click="print"
        >
          <v-icon left>mdi-printer</v-icon>
          <span class="d-none d-sm-inline">Print</span>
        </v-btn>
        <v-btn
          outlined
          color="grey darken-1"
          class="gds-btn44"
          aria-label="Reset form"
          title="Reset form"
          :disabled="isPristine"
          @click="resetDialog = true"
        >
          <v-icon left>mdi-restore</v-icon>
          <span class="d-none d-sm-inline">Reset form</span>
        </v-btn>
      </div>
    </header>

    <nav v-if="isDesktop" class="gds-steps" aria-label="Form sections">
      <button
        v-for="t in stepTabs"
        :key="t.number"
        type="button"
        class="gds-steps__item"
        :class="{ 'is-active': step === t.number, 'is-done': t.done }"
        :aria-current="step === t.number ? 'step' : null"
        @click="step = t.number"
      >
        <span class="gds-steps__badge">
          <v-icon v-if="t.done" x-small color="white">mdi-check</v-icon>
          <template v-else>{{ t.number }}</template>
        </span>
        {{ t.title }}
      </button>
    </nav>
    <div v-else class="gds-progress" aria-live="polite">
      <div class="gds-progress__row">
        <span>{{ doneCount }} of 7 sections completed</span>
        <span class="gds-progress__pct">{{ progress }}%</span>
      </div>
      <v-progress-linear
        :value="progress"
        height="8"
        rounded
        color="green darken-1"
        background-color="green lighten-4"
        aria-label="Form completion"
      />
    </div>

    <!-- Draft restore prompt -->
    <v-alert
      v-if="draftInfo"
      text
      color="green darken-2"
      border="left"
      icon="mdi-content-save-edit-outline"
      class="gds-alert"
    >
      <div class="d-flex flex-wrap align-center">
        <div class="gds-alert__txt">
          <strong>Unfinished draft found.</strong>
          Saved {{ draftInfo.savedAtText }}. Would you like to continue where
          you left off?
        </div>
        <div class="gds-alert__btns">
          <v-btn depressed color="green darken-2" dark @click="restoreDraft"
            >Restore draft</v-btn
          >
          <v-btn text color="grey darken-1" @click="discardDraft"
            >Discard</v-btn
          >
        </div>
      </div>
    </v-alert>

    <v-alert
      v-if="listsError"
      type="error"
      text
      border="left"
      class="gds-alert"
    >
      <div class="d-flex flex-wrap align-center">
        <span class="gds-alert__txt">{{ listsError }}</span>
        <v-btn text color="error" @click="fetchLists(true)">Try again</v-btn>
      </div>
    </v-alert>

    <v-row class="gds-nr__grid" no-gutters>
      <v-col cols="12" lg="8" class="gds-nr__main">
        <!-- STEP 1: Patient -->
        <step-card
          v-show="shows(1)"
          :number="1"
          title="Patient"
          subtitle="Who is this scan for?"
          :done="!!state.patient"
          :error="patientError"
          :clearable="false"
        >
          <v-autocomplete
            ref="patientField"
            v-model="state.patient"
            :items="patientItems"
            item-text="name"
            item-value="id"
            return-object
            outlined
            clearable
            label="Patient"
            placeholder="Search by name or patient ID (PNT-...)"
            :filter="patientFilter"
            prepend-inner-icon="mdi-magnify"
            color="green darken-2"
            no-data-text="No patients found"
            :loading="listsLoading"
            :error="!!patientError"
            hide-details="auto"
            class="gds-field"
          >
            <template v-slot:item="{ item }">
              <span class="gds-avatar gds-avatar--sm mr-3 ml-0">{{
                initials(names(item).main)
              }}</span>
              <span class="gds-ac-name">
                <span dir="auto">{{ names(item).main }}</span>
                <span class="gds-ac-ar">
                  <span dir="ltr">{{ item.code }}</span>
                  <template v-if="names(item).other"> &middot; {{ names(item).other }}</template>
                </span>
              </span>
            </template>
          </v-autocomplete>

          <div class="gds-patient-row">
            <transition name="gds-fade">
              <div v-if="state.patient" class="gds-patient-card">
                <span class="gds-avatar">{{ initials(names(state.patient).main) }}</span>
                <div class="gds-patient-card__txt">
                  <strong dir="auto">{{ names(state.patient).main }}</strong>
                  <span v-if="names(state.patient).other">{{ names(state.patient).other }}</span>
                  <small v-if="state.patient.code">Patient ID {{ state.patient.code }}</small>
                </div>
              </div>
            </transition>
            <v-btn
              outlined
              color="green darken-2"
              class="gds-btn44 gds-add-patient"
              @click="addDialog = true"
            >
              <v-icon left>mdi-account-plus-outline</v-icon>
              Add new patient
            </v-btn>
          </div>

          <template v-if="showDoctor">
            <v-autocomplete
              v-model="state.doctor"
              :items="doctorItems"
              item-text="name"
              item-value="id"
              return-object
              outlined
              clearable
              label="Referring doctor"
              placeholder="Search doctors (optional)"
              prepend-inner-icon="mdi-doctor"
              color="green darken-2"
              no-data-text="No doctors found"
              :loading="listsLoading"
              hint="Leave empty to dispatch the request under your own account."
              persistent-hint
              class="gds-field gds-field--doctor"
              :filter="doctorFilter"
            >
              <template v-slot:item="{ item }">
                <v-list-item-content>
                  <v-list-item-title>{{ item.name }}</v-list-item-title>
                  <v-list-item-subtitle>{{ [item.code, item.phone].filter(Boolean).join(" · ") }}</v-list-item-subtitle>
                </v-list-item-content>
              </template>
              <template v-slot:no-data>
                <v-list-item @click="newDoctorOpen = true">
                  <v-list-item-content>
                    <v-list-item-title>
                      No doctor found. <strong class="green--text">Add a new doctor</strong>
                    </v-list-item-title>
                  </v-list-item-content>
                </v-list-item>
              </template>
            </v-autocomplete>
            <v-btn
              text
              small
              color="green darken-2"
              class="mb-3"
              @click="newDoctorOpen = true"
            >
              <v-icon left small>mdi-account-plus-outline</v-icon>New doctor (no login needed)
            </v-btn>
            <v-alert v-if="state.doctor && state.doctor.notes" text dense color="amber darken-3" icon="mdi-note-text-outline" class="gds-docnotes">
              <strong>Notes kept on {{ state.doctor.name }}</strong>
              <div class="gds-docnotes__text" dir="auto">{{ state.doctor.notes }}</div>
            </v-alert>
            <doctor-form
              v-model="newDoctorOpen"
              source="request"
              @saved="onDoctorCreated"
              @existing="onDoctorExisting"
            />
          </template>

          <v-select
            v-if="branchItems.length > 1"
            v-model="state.branchId"
            :items="branchItems"
            item-text="label"
            item-value="id"
            label="Scan branch"
            prepend-inner-icon="mdi-source-branch"
            outlined
            color="green darken-2"
            class="gds-field"
          />

          <v-select
            v-model="state.paymentMethod"
            :items="paymentItems"
            label="Payment method (optional)"
            prepend-inner-icon="mdi-cash-multiple"
            outlined
            clearable
            color="green darken-2"
            class="gds-field"
          />

          <v-textarea
            v-model="state.notes"
            label="Doctor's notes"
            placeholder="Anything the scan team should know about this case"
            prepend-inner-icon="mdi-note-text-outline"
            outlined
            auto-grow
            rows="3"
            dir="auto"
            counter="5000"
            maxlength="5000"
            color="green darken-2"
            class="gds-field gds-notes"
          />
        </step-card>

        <!-- STEP 2: Purpose -->
        <step-card
          v-show="shows(2)"
          :number="2"
          title="Purpose of scan"
          subtitle="Why is the scan needed? Select all that apply."
          :done="cnt.purposes > 0"
          :count="cnt.purposes"
          :error="selectionError"
          @clear="clear('purposes')"
        >
          <div class="gds-grid gds-grid--tiles">
            <option-tile
              v-for="p in purposes"
              :key="p.key"
              variant="tile"
              :label="p.label"
              :selected="state.purposes[p.key]"
              @toggle="state.purposes[p.key] = !state.purposes[p.key]"
            >
              <template v-slot:icon><component :is="p.icon" /></template>
            </option-tile>
            <option-tile
              variant="tile"
              label="Other purpose"
              :selected="state.otherEnabled"
              @toggle="toggleOther"
            >
              <template v-slot:icon
                ><v-icon large>mdi-pencil-plus-outline</v-icon></template
              >
            </option-tile>
          </div>
          <transition name="gds-slide">
            <v-text-field
              v-if="state.otherEnabled"
              ref="otherField"
              v-model="state.otherPurpose"
              outlined
              label="Describe the other purpose"
              counter="190"
              maxlength="190"
              color="green darken-2"
              prepend-inner-icon="mdi-text-short"
              class="gds-field gds-other"
              :rules="[otherRule]"
            />
          </transition>
        </step-card>

        <!-- STEP 3: 2D Imaging -->
        <step-card
          v-show="shows(3)"
          :number="3"
          title="2D Imaging"
          subtitle="Panoramic and cephalometric radiographs."
          :done="cnt.twoD > 0"
          :count="cnt.twoD"
          @clear="clear('twoD')"
        >
          <div class="gds-grid gds-grid--chips">
            <option-tile
              v-for="i in twoDItems"
              :key="i.key"
              :label="i.label"
              :selected="state.twoD[i.key]"
              @toggle="state.twoD[i.key] = !state.twoD[i.key]"
            />
          </div>
          <div class="gds-subfield">
            <div class="gds-subfield__label">
              <v-icon small color="green darken-2" class="mr-1"
                >mdi-tooth-outline</v-icon
              >
              TMJ views
            </div>
            <segmented-control
              :value="tmj"
              :options="tmjOptions"
              label="TMJ views"
              allow-deselect
              @input="setTmj"
            />
            <small class="gds-subfield__hint"
              >Tap the selected side again to remove it.</small
            >
          </div>
        </step-card>

        <!-- STEP 4: 3D imaging -->
        <step-card
          v-show="shows(4)"
          :number="4"
          title="3D Imaging (CBCT)"
          subtitle="Pick the region to scan: quadrants or individual teeth."
          :done="cnt.threeD > 0"
          :count="cnt.threeD"
          :clearable="false"
        >
          <teeth-chart v-model="state.threeD" />
        </step-card>

        <!-- STEP 5: Photography -->
        <step-card
          v-show="shows(5)"
          :number="5"
          title="Photography"
          subtitle="Smile design, models and simulation."
          :done="cnt.photography > 0"
          :count="cnt.photography"
          @clear="clear('photography')"
        >
          <div class="gds-grid gds-grid--chips">
            <option-tile
              v-for="i in photoItems"
              :key="i.key"
              :label="i.label"
              :selected="state.photography[i.key]"
              @toggle="state.photography[i.key] = !state.photography[i.key]"
            />
          </div>
        </step-card>

        <!-- STEP 6: 3D printing -->
        <step-card
          v-show="shows(6)"
          :number="6"
          title="3D Printing"
          subtitle="Printed guides and models."
          :done="cnt.printing > 0"
          :count="cnt.printing"
          @clear="clear('printing')"
        >
          <div class="gds-grid gds-grid--chips">
            <option-tile
              v-for="i in printItems"
              :key="i.key"
              :label="i.label"
              :selected="state.printing[i.key]"
              @toggle="state.printing[i.key] = !state.printing[i.key]"
            />
          </div>
        </step-card>

        <!-- STEP 7: Delivery -->
        <step-card
          v-show="shows(7)"
          :number="7"
          title="Delivery"
          subtitle="How would you like to receive the results?"
          optional
          :done="cnt.delivery > 0"
          :count="cnt.delivery"
          @clear="clear('delivery')"
        >
          <div class="gds-grid gds-grid--chips">
            <option-tile
              v-for="i in deliveryItems"
              :key="i.key"
              :label="i.label"
              :selected="state.delivery[i.key]"
              @toggle="state.delivery[i.key] = !state.delivery[i.key]"
            />
          </div>
        </step-card>

        <div v-if="isDesktop" class="gds-steps__nav">
          <v-btn outlined color="primary" :disabled="step === 1" @click="step--">
            <v-icon left>mdi-chevron-left</v-icon>Back
          </v-btn>
          <v-btn depressed color="primary" :disabled="step === 7" @click="step++">
            Next<v-icon right>mdi-chevron-right</v-icon>
          </v-btn>
        </div>
      </v-col>

      <!-- Desktop: sticky summary -->
      <v-col v-if="isDesktop" cols="12" lg="4" class="gds-nr__side">
        <div class="gds-sticky">
          <v-card class="gds-sumcard" elevation="0" rounded="xl">
            <div class="gds-sumcard__head">
              <h2>Request summary</h2>
              <v-chip small color="green" dark>{{ cnt.total }} selected</v-chip>
            </div>
            <request-summary
              :summary="summary"
              :patient="state.patient"
              :doctor="state.doctor"
              :show-doctor="showDoctor"
              :notes="state.notes"
              @remove="removeItem"
              @goto="scrollToStep"
            >
              <template v-slot:footer>
                <price-panel v-if="priceAllowed" v-model="calcPrice" :price="price" />
                <dispatch-button
                  :can-submit="canSubmit"
                  :missing="missingText"
                  :loading="submitting"
                  @dispatch="requestDispatch"
                />
              </template>
            </request-summary>
          </v-card>
        </div>
      </v-col>
    </v-row>

    <!-- Mobile / tablet: sticky bottom bar -->
    <div v-if="!isDesktop" class="gds-bar" role="region" aria-label="Request actions">
      <div class="gds-bar__info">
        <strong>{{ cnt.total }} selected</strong>
        <small>{{ state.patient ? names(state.patient).main : "No patient yet" }}</small>
      </div>
      <v-btn
        large
        depressed
        color="green darken-2"
        dark
        class="gds-bar__btn"
        @click="sheet = true"
      >
        Review &amp; dispatch
        <v-icon right>mdi-chevron-up</v-icon>
      </v-btn>
    </div>

    <v-bottom-sheet v-model="sheet" scrollable max-width="640" content-class="gds-sheet">
      <v-card class="gds-sheet__card">
        <div class="gds-sheet__grab" aria-hidden="true"></div>
        <div class="gds-sumcard__head gds-sheet__head">
          <h2>Request summary</h2>
          <v-btn
            icon
            aria-label="Close summary"
            title="Close summary"
            @click="sheet = false"
          >
            <v-icon>mdi-close</v-icon>
          </v-btn>
        </div>
        <v-card-text class="gds-sheet__body">
          <request-summary
            :summary="summary"
            :patient="state.patient"
            :doctor="state.doctor"
            :show-doctor="showDoctor"
            :notes="state.notes"
            @remove="removeItem"
            @goto="gotoFromSheet"
          />
          <price-panel v-if="priceAllowed" v-model="calcPrice" :price="price" class="mt-3" />
        </v-card-text>
        <div class="gds-sheet__foot">
          <dispatch-button
            :can-submit="canSubmit"
            :missing="missingText"
            :loading="submitting"
            @dispatch="requestDispatch"
          />
        </div>
      </v-card>
    </v-bottom-sheet>

    <!-- Add patient dialog -->
    <v-dialog
      v-model="addDialog"
      max-width="760"
      scrollable
      :fullscreen="$vuetify.breakpoint.xsOnly"
    >
      <v-card class="gds-dialog">
        <v-toolbar flat dark color="green darken-2" dense>
          <v-toolbar-title>Add new patient</v-toolbar-title>
          <v-spacer />
          <v-btn
            icon
            aria-label="Close"
            title="Close"
            @click="addDialog = false"
          >
            <v-icon>mdi-close</v-icon>
          </v-btn>
        </v-toolbar>
        <v-card-text class="pa-0">
          <add-patient v-if="addDialog" embedded @updated="onPatientAdded" />
        </v-card-text>
      </v-card>
    </v-dialog>

    <!-- Confirm dialog -->
    <v-dialog
      v-model="confirmDialog"
      max-width="560"
      scrollable
      :persistent="submitting"
      :fullscreen="$vuetify.breakpoint.xsOnly"
    >
      <v-card class="gds-dialog">
        <v-card-title class="gds-dialog__title">
          <v-icon color="green darken-2" class="mr-2">mdi-clipboard-check-outline</v-icon>
          Confirm dispatch
        </v-card-title>
        <v-card-text class="pt-2">
          <p class="gds-dialog__lead">
            Please check the request below. It will be sent to Gamma Dental Scan
            right away.
          </p>
          <request-summary
            :summary="summary"
            :patient="state.patient"
            :doctor="state.doctor"
            :show-doctor="showDoctor"
            :notes="state.notes"
            readonly
          />
          <price-panel v-if="priceAllowed" :value="calcPrice" :price="price" readonly class="mt-3" />
          <v-alert
            v-if="submitError"
            type="error"
            text
            border="left"
            class="mt-4 mb-0"
            role="alert"
            >{{ submitError }}</v-alert
          >
        </v-card-text>
        <v-card-actions class="gds-dialog__actions">
          <v-btn
            text
            large
            color="grey darken-2"
            :disabled="submitting"
            @click="confirmDialog = false"
            >Back to edit</v-btn
          >
          <v-spacer />
          <v-btn
            large
            depressed
            dark
            color="green darken-2"
            :loading="submitting"
            :disabled="submitting"
            @click="doDispatch"
          >
            <v-icon left>mdi-send</v-icon>
            {{ submitError ? "Try again" : "Confirm & dispatch" }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Success dialog -->
    <v-dialog v-model="successDialog" persistent max-width="480">
      <v-card class="gds-dialog gds-success">
        <v-card-text class="text-center pt-8">
          <div class="gds-success__ico">
            <v-icon size="44" color="white">mdi-check</v-icon>
          </div>
          <h2 class="gds-success__title">
            {{ successInfo.rq ? "Request dispatched" : "Request dispatched successfully" }}
          </h2>
          <p v-if="successInfo.rq" class="gds-success__rq">
            Request number
            <strong>{{ successInfo.rq }}</strong>
            <span v-if="successInfo.patient" class="gds-success__patient" dir="auto">{{ successInfo.patient }}</span>
          </p>
          <p class="gds-success__msg">
            {{
              (!successInfo.rq && successInfo.message) ||
              "Our team has been notified and will start working on it."
            }}
          </p>
        </v-card-text>
        <v-card-actions class="gds-dialog__actions gds-success__actions">
          <v-btn
            outlined
            large
            color="green darken-2"
            @click="createAnother"
          >
            <v-icon left>mdi-plus</v-icon> Create another request
          </v-btn>
          <v-btn large depressed dark color="green darken-2" @click="viewRequests">
            View requests
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Reset confirm -->
    <v-dialog v-model="resetDialog" max-width="420">
      <v-card class="gds-dialog">
        <v-card-title class="gds-dialog__title">Reset form?</v-card-title>
        <v-card-text>
          All selections, including the patient and any saved draft, will be
          cleared.
        </v-card-text>
        <v-card-actions class="gds-dialog__actions">
          <v-spacer />
          <v-btn text large @click="resetDialog = false">Cancel</v-btn>
          <v-btn
            depressed
            large
            dark
            color="red darken-1"
            @click="confirmReset"
            >Reset</v-btn
          >
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script>
import PricePanel from "./PricePanel.vue";
import DentalChart from "../DentalChart.vue";
import priceMixin from "./priceMixin";
import { mapGetters } from "vuex";
import Logo from "@/components/Logo.vue";
import StepCard from "./StepCard.vue";
import OptionTile from "./OptionTile.vue";
import SegmentedControl from "./SegmentedControl.vue";
import TeethChart from "./TeethChart.vue";
import RequestSummary from "./RequestSummary.vue";
import DispatchButton from "./DispatchButton.vue";
import { PAYMENT_METHODS } from "@/utils/paymentMethods";
import { branchState, loadBranches, defaultBranchId } from "@/utils/branches";
import {
  PURPOSES,
  PURPOSE_ICONS,
  TWO_D,
  TMJ_VIEWS,
  PHOTOGRAPHY,
  PRINTING,
  DELIVERY,
  defaultState,
  mergeState,
  tmjValue,
  counts,
  buildPayload,
  buildFormData,
  buildSummary,
  removeSummaryItem,
  clearGroup,
  patientNames,
} from "./config";
import { nameInitials } from "@/utils/people";

export default {
  name: "NewRequestForm",
  components: Object.assign(
    {
      Logo,
      StepCard,
      OptionTile,
      SegmentedControl,
      TeethChart,
      RequestSummary,
      DispatchButton,
      PricePanel,
      DentalChart,
      AddPatient: () => import("@/pages/admin/patients/add.vue"),
      DoctorForm: () => import("@/components/doctors/DoctorForm.vue"),
    },
    PURPOSE_ICONS
  ),
  mixins: [priceMixin],
  props: {
    // "admin" (referring doctor selectable) | "doctor" (own patients only)
    mode: { type: String, default: "admin" },
  },
  data() {
    return {
      state: defaultState(),
      step: 1,
      patients: [],
      doctors: [],
      listsLoading: false,
      listsError: "",
      showErrors: false,
      submitting: false,
      submitError: "",
      priceAllowed: false,
      calcPrice: false,
      price: null,
      confirmDialog: false,
      successDialog: false,
      successInfo: { rq: "", patient: "", message: "" },
      sheet: false,
      addDialog: false,
      newDoctorOpen: false,
      paymentItems: PAYMENT_METHODS,
      resetDialog: false,
      draftInfo: null,
      autosaveEnabled: true,
      saveTimer: null,
      purposes: PURPOSES,
      twoDItems: TWO_D,
      photoItems: PHOTOGRAPHY,
      printItems: PRINTING,
      deliveryItems: DELIVERY,
      tmjOptions: TMJ_VIEWS.map((v) => ({ value: v.value, label: v.label })),
    };
  },
  computed: {
    ...mapGetters({ user: ["User"] }),
    branchItems() {
      return branchState.branches.filter((b) => b.active).map((b) => ({ id: b.id, label: b.name + (b.name_ar ? " · " + b.name_ar : "") }));
    },
    // an open tab asks before closing a request that was started but not dispatched
    dirty() {
      return this.autosaveEnabled && (!!this.state.patient || this.cnt.total > 0);
    },
    isDoctor() {
      return this.mode === "doctor";
    },
    showDoctor() {
      return !this.isDoctor;
    },
    isDesktop() {
      return this.$vuetify.breakpoint.lgAndUp;
    },
    cnt() {
      return counts(this.state);
    },
    summary() {
      return buildSummary(this.state);
    },
    tmj() {
      return tmjValue(this.state.twoD);
    },
    patientItems() {
      return this.withSelected(this.patients, this.state.patient);
    },
    doctorItems() {
      return this.withSelected(this.doctors, this.state.doctor);
    },
    patientError() {
      return this.showErrors && !this.state.patient
        ? "Please select a patient to continue."
        : "";
    },
    selectionError() {
      return this.showErrors && this.cnt.total === 0
        ? "Choose at least one option: a purpose, 2D imaging, 3D imaging, photography or 3D printing."
        : "";
    },
    canSubmit() {
      return !!this.state.patient && this.cnt.total > 0 && !this.otherInvalid;
    },
    otherInvalid() {
      return this.state.otherEnabled && !this.state.otherPurpose.trim();
    },
    missingText() {
      const m = [];
      if (!this.state.patient) m.push("select a patient");
      if (this.cnt.total === 0) m.push("choose at least one scan option");
      else if (this.otherInvalid) m.push("describe the other purpose");
      if (!m.length) return "";
      const s = m.join(" and ");
      return "To dispatch, " + s + ".";
    },
    doneCount() {
      const c = this.cnt;
      return [
        !!this.state.patient,
        c.purposes > 0,
        c.twoD > 0,
        c.threeD > 0,
        c.photography > 0,
        c.printing > 0,
        c.delivery > 0,
      ].filter(Boolean).length;
    },
    stepTabs() {
      const c = this.cnt;
      return [
        ["Patient", !!this.state.patient], ["Purpose", c.purposes > 0], ["2D imaging", c.twoD > 0], ["3D (CBCT)", c.threeD > 0],
        ["Photography", c.photography > 0], ["3D printing", c.printing > 0], ["Delivery", c.delivery > 0],
      ].map(([title, done], i) => ({ number: i + 1, title, done }));
    },
    progress() {
      return Math.round((this.doneCount / 7) * 100);
    },
    isPristine() {
      return this.doneCount === 0 && !this.state.otherEnabled && !this.state.doctor && !this.state.notes.trim();
    },
    // what the price depends on; a change re-asks the server
    priceInput() {
      const d = this.doctorOverride || this.state.doctor;
      const body = buildPayload(this.state, this.doctorOverride);
      // the payment method and the notes do not change the price
      return JSON.stringify(Object.assign(body, { patient: this.state.patient ? this.state.patient.id : null, doctor: d ? d.id : null, paymentMethod: undefined, notes: undefined }));
    },
    doctorOverride() {
      // Doctors always dispatch under their own account.
      if (this.isDoctor && this.user && this.user.id)
        return { id: this.user.id, name: this.user.name };
      return null;
    },
    draftKey() {
      const uid = this.user && this.user.id ? this.user.id : 0;
      return `gds.newRequest.draft.v1.${this.mode}.${uid}`;
    },
    printDate() {
      try {
        return new Date().toLocaleString();
      } catch (e) {
        return "";
      }
    },
  },
  watch: {
    state: {
      deep: true,
      handler() {
        this.scheduleSave();
      },
    },
  },
  created() {
    document.body.classList.add('gds-nr-page'); // lets the floating action button clear the mobile bottom bar
    this.readDraft();
    this.fetchLists(false);
    loadBranches().then(() => { if (!this.state.branchId) this.state.branchId = defaultBranchId(); });
  },
  beforeDestroy() {
    document.body.classList.remove('gds-nr-page');
    if (this.saveTimer) clearTimeout(this.saveTimer);
  },
  methods: {
    shows(n) {
      return !this.isDesktop || this.step === n;
    },
    // "New request" on a patient or doctor profile arrives with ?patient= / ?doctor=
    preselect() {
      const q = (this.$route && this.$route.query) || {};
      const find = (list, id) => id && list.find((x) => String(x.id) === String(id) || x.code === String(id).toUpperCase());
      const patient = find(this.patients, q.patient);
      const doctor = this.showDoctor && find(this.doctors, q.doctor);
      if (patient) this.state.patient = patient;
      if (doctor) this.state.doctor = doctor;
    },
    initials: nameInitials,
    names: patientNames,

    /* ---------------- lists ---------------- */
    patientFilter(item, queryText) {
      const q = (queryText || "").toLowerCase().trim();
      return [item.name_ar, item.name_en, item.name, item.code].some((v) => String(v || "").toLowerCase().indexOf(q) > -1);
    },
    // search the picker by name, ID or phone number (digits, any formatting)
    doctorFilter(item, queryText, itemText) {
      const q = (queryText || "").toLowerCase().trim();
      if (!q) return true;
      if ([itemText, item.name_ar, item.code].some((v) => String(v || "").toLowerCase().indexOf(q) > -1)) return true;
      const digits = q.replace(/\D+/g, "");
      return (
        digits.length >= 3 &&
        String(item.phone || "").replace(/\D+/g, "").indexOf(digits) > -1
      );
    },
    // a doctor just created here: add to the list and pick them for this request
    onDoctorCreated(doc) {
      const item = { id: doc.user_id, code: doc.code, name: doc.name, name_ar: doc.name_ar, phone: doc.phone, notes: doc.notes };
      this.doctors.push(item);
      this.state.doctor = item;
    },
    // "use this doctor" from the duplicate warning
    onDoctorExisting(d) {
      const found = this.doctors.find((x) => x.id === d.user_id);
      if (found) this.state.doctor = found;
    },
    withSelected(list, selected) {
      const arr = Array.isArray(list) ? list.slice() : [];
      if (selected && selected.id && !arr.some((i) => i.id === selected.id))
        arr.unshift(selected);
      return arr;
    },
    fetchLists(force) {
      if (this.listsLoading) return Promise.resolve();
      if (!force && this.patients.length > 0) return Promise.resolve();
      this.listsLoading = true;
      this.listsError = "";
      return this.$store
        .dispatch("scanRequest/getPatientDoctorList", true)
        .then((res) => {
          this.patients = Array.isArray(res.patients) ? res.patients : [];
          this.doctors = Array.isArray(res.doctors) ? res.doctors : [];
          this.preselect();
        })
        .catch(() => {
          this.listsError =
            "We could not load the patients list. Please check your connection and try again.";
        })
        .then(() => {
          this.listsLoading = false;
        });
    },
    async onPatientAdded(p) {
      const before = new Set(this.patients.map((x) => x.id));
      this.addDialog = false;
      await this.fetchLists(true);
      let found = null;
      if (p && p.id) found = this.patients.find((x) => x.id === p.id);
      if (!found) {
        const fresh = this.patients.filter((x) => !before.has(x.id));
        if (fresh.length)
          found = fresh.reduce((a, b) => (b.id > a.id ? b : a));
      }
      if (found) this.state.patient = found;
    },

    /* ---------------- selection helpers ---------------- */
    clear(group) {
      clearGroup(this.state, group);
    },
    toggleOther() {
      this.state.otherEnabled = !this.state.otherEnabled;
      if (this.state.otherEnabled)
        this.$nextTick(() => {
          const f = this.$refs.otherField;
          if (f && f.focus) f.focus();
        });
    },
    otherRule(v) {
      return !!(v && v.trim()) || "Please describe the purpose";
    },
    setTmj(v) {
      const t = this.state.twoD;
      t.TMJright = false;
      t.TMJleft = false;
      t.TMJboth = false;
      const def = TMJ_VIEWS.find((x) => x.value === v);
      if (def) def.keys.forEach((k) => (t[k] = true));
    },
    removeItem(groupId, key) {
      removeSummaryItem(this.state, groupId, key);
    },

    /* ---------------- scrolling ---------------- */
    scrollToStep(n) {
      this.step = n;
      this.$nextTick(() => {
        const el = document.getElementById("gds-step-" + n);
        if (el && el.scrollIntoView)
          el.scrollIntoView({ behavior: "smooth", block: "start" });
        if (n === 1 && this.$refs.patientField && this.$refs.patientField.focus)
          setTimeout(() => this.$refs.patientField.focus(), 350);
      });
    },
    gotoFromSheet(n) {
      this.sheet = false;
      setTimeout(() => this.scrollToStep(n), 250);
    },

    /* ---------------- submit flow ---------------- */
    requestDispatch() {
      if (this.submitting) return;
      this.showErrors = true;
      this.sheet = false;
      if (!this.canSubmit) {
        const step = !this.state.patient ? 1 : 2;
        setTimeout(() => this.scrollToStep(step), 250);
        return;
      }
      this.submitError = "";
      this.confirmDialog = true;
    },
    errorMessage(err) {
      const r = err && err.response;
      const d = r && r.data;
      let msg = d && (d.message || d.Message);
      if (!msg && d && d.errors && typeof d.errors === "object") {
        const first = Object.values(d.errors)[0];
        msg = Array.isArray(first) ? first[0] : first;
      }
      if (msg) return String(msg);
      const s = r && r.status;
      if (s === 403) return "You are not allowed to dispatch scan requests.";
      if (s === 422)
        return "The request is incomplete. Please check the patient and your selections.";
      if (s === 401) return "Your session has expired. Please sign in again.";
      if (s >= 500)
        return "The server had a problem while saving the request. Please try again in a moment.";
      return "We could not reach the server. Please check your connection and try again.";
    },
    async doDispatch() {
      if (this.submitting) return; // prevent double submit
      if (!this.canSubmit) return;
      this.submitting = true;
      this.submitError = "";
      try {
        const formData = new FormData();
        buildFormData(formData, buildPayload(this.state, this.doctorOverride));
        if (this.priceAllowed && this.calcPrice) formData.append("calculatePrice", "1");
        const res = await this.$store.dispatch(
          "scanRequest/dispatchRequest",
          formData
        );
        const message = (res && (res.Message || res.message)) || "";
        if (/^error/i.test(message)) {
          this.submitError = message;
          return;
        }
        const made = (res && res.request) || {};
        const rq = made.rq_num || "";
        this.successInfo = {
          rq,
          patient: (made.patient && made.patient.name) || "",
          message,
        };
        this.confirmDialog = false;
        this.autosaveEnabled = false;
        this.clearDraft();
        this.$store.dispatch("scanRequest/initRequest");
        this.successDialog = true;
      } catch (err) {
        this.submitError = this.errorMessage(err);
      } finally {
        this.submitting = false;
      }
    },
    viewRequests() {
      const name = this.isDoctor ? "doctor-request-list" : "request-list";
      this.successDialog = false;
      this.$router.push({ name }).catch(() => {});
    },
    createAnother() {
      this.successDialog = false;
      this.resetState();
      window.scrollTo({ top: 0, behavior: "smooth" });
    },
    confirmReset() {
      this.resetDialog = false;
      this.resetState();
    },
    resetState() {
      this.state = defaultState();
      this.state.branchId = defaultBranchId();
      this.step = 1;
      this.showErrors = false;
      this.submitError = "";
      this.draftInfo = null;
      this.autosaveEnabled = true;
      this.clearDraft();
    },
    print() {
      if (this.$htmlToPaper) this.$htmlToPaper("request-form");
      else window.print();
    },

    /* ---------------- draft autosave ---------------- */
    readDraft() {
      try {
        const raw = window.localStorage.getItem(this.draftKey);
        if (!raw) return;
        const saved = JSON.parse(raw);
        if (!saved || !saved.state) return;
        const st = mergeState(saved.state);
        if (counts(st).total === 0 && !st.patient && !st.otherEnabled && !st.notes.trim()) return;
        let when = "earlier";
        try {
          when = new Date(saved.savedAt).toLocaleString();
        } catch (e) {
          /* ignore */
        }
        this.draftInfo = { savedAtText: when, state: st };
        this.autosaveEnabled = false; // do not overwrite until answered
      } catch (e) {
        /* storage unavailable or corrupt: ignore */
      }
    },
    restoreDraft() {
      if (this.draftInfo) this.state = this.draftInfo.state;
      this.draftInfo = null;
      this.autosaveEnabled = true;
    },
    discardDraft() {
      this.draftInfo = null;
      this.autosaveEnabled = true;
      this.clearDraft();
    },
    scheduleSave() {
      if (!this.autosaveEnabled) return;
      if (this.saveTimer) clearTimeout(this.saveTimer);
      this.saveTimer = setTimeout(this.saveDraft, 500);
    },
    saveDraft() {
      try {
        if (!this.autosaveEnabled) return;
        if (this.isPristine && !this.state.patient) {
          window.localStorage.removeItem(this.draftKey);
          return;
        }
        window.localStorage.setItem(
          this.draftKey,
          JSON.stringify({ savedAt: Date.now(), state: this.state })
        );
      } catch (e) {
        /* storage full / blocked: ignore */
      }
    },
    clearDraft() {
      if (this.saveTimer) clearTimeout(this.saveTimer);
      try {
        window.localStorage.removeItem(this.draftKey);
      } catch (e) {
        /* ignore */
      }
    },
  },
};
</script>

<style lang="scss">
.gds-nr,
.gds-dialog,
.gds-sheet {
  --gds-primary: #138012;
  --gds-accent: #4caf50;
  --gds-mint: #e8f5e9;
  --gds-ink: #1d2b1d;
  --gds-muted: #5d6b5d;
  --gds-line: #d3e5d3;
}
.gds-nr {
  max-width: none;
  margin: 0 auto;
  padding: 4px 0 32px;
  color: var(--gds-ink);

  &--bar {
    padding-bottom: 104px;
  }

  h1,
  h2 {
    letter-spacing: normal;
  }


  .gds-docnotes__text {
    white-space: pre-wrap;
  }
  /* ---------- header ---------- */
  &__head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
  }
  &__title {
    font-size: 1.65rem;
    font-weight: 600;
    line-height: 1.2;
    margin: 0;
    color: var(--gds-primary);
  }
  &__lead {
    margin: 4px 0 0;
    color: var(--gds-muted);
    max-width: 560px;
  }
  &__head-actions {
    display: flex;
    gap: 8px;
  }
  .gds-progress {
    margin-bottom: 16px;
    font-size: 0.85rem;
    color: var(--gds-muted);
    &__row {
      display: flex;
      justify-content: space-between;
      margin-bottom: 6px;
    }
    &__pct {
      font-weight: 600;
      color: var(--gds-primary);
    }
  }
  .gds-alert {
    border-radius: 14px;
    &__txt {
      flex: 1 1 240px;
      margin-inline-end: 12px;
    }
    &__btns {
      display: flex;
      flex-wrap: wrap;
      gap: 4px;
      margin-top: 6px;
    }
  }

  &__grid {
    align-items: flex-start;
  }
  &__main {
    min-width: 0;
  }
  &__side {
    align-self: stretch; /* full height, so the summary inside can stay on screen */
    padding-inline-start: 20px;
    min-width: 0;
  }

  /* ---------- step card ---------- */
  .gds-step {
    background: var(--gds-surface);
    border: 1px solid var(--gds-line);
    border-radius: 20px;
    padding: 20px;
    margin-bottom: 16px;
    scroll-margin-top: 84px;
    box-shadow: 0 1px 2px rgba(19, 128, 18, 0.06),
      0 8px 22px rgba(19, 128, 18, 0.05);
    transition: border-color 0.2s, box-shadow 0.2s;
    &.has-error {
      border-color: #e57373;
      box-shadow: 0 0 0 3px rgba(229, 115, 115, 0.18);
    }
    &__head {
      display: flex;
      align-items: center;
      gap: 12px;
      margin-bottom: 16px;
      flex-wrap: wrap;
    }
    &__badge {
      flex: 0 0 34px;
      width: 34px;
      height: 34px;
      border-radius: 50%;
      background: var(--gds-accent);
      color: #fff;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      transition: background 0.2s;
    }
    &.is-done .gds-step__badge {
      background: var(--gds-primary);
    }
    &__titles {
      flex: 1 1 160px;
      min-width: 0;
    }
    &__title {
      font-size: 1.1rem;
      font-weight: 600;
      line-height: 1.3;
      margin: 0;
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
    }
    &__sub {
      margin: 2px 0 0;
      color: var(--gds-muted);
      font-size: 0.875rem;
    }
    &__actions {
      display: flex;
      align-items: center;
      gap: 4px;
      margin-inline-start: auto;
    }
    &__error {
      margin: 14px 0 0;
      color: #b3261a;
      font-size: 0.875rem;
      display: flex;
      align-items: flex-start;
    }
  }

  /* ---------- fields ---------- */
  .gds-field {
    margin-top: 0;
    &--doctor {
      margin-top: 18px;
    }
  }
  .gds-patient-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    margin-top: 14px;
  }
  .gds-patient-card {
    flex: 1 1 240px;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 14px;
    background: var(--gds-mint);
    border-radius: 14px;
    min-width: 0;
    &__txt {
      display: flex;
      flex-direction: column;
      min-width: 0;
      line-height: 1.3;
      strong,
      span {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
      }
      small {
        color: var(--gds-muted);
      }
    }
  }
  .gds-add-patient {
    flex: 0 0 auto;
  }
  .gds-ac-name {
    display: flex;
    flex-direction: column;
    line-height: 1.3;
  }
  .gds-ac-ar {
    color: var(--gds-muted);
    font-size: 0.85rem;
  }
  .gds-other {
    margin-top: 16px;
  }
  .gds-subfield {
    margin-top: 22px;
    &__label {
      font-weight: 600;
      margin-bottom: 8px;
      display: flex;
      align-items: center;
    }
    &__hint {
      display: block;
      margin-top: 6px;
      color: var(--gds-muted);
    }
  }

  /* ---------- option grids ---------- */
  .gds-grid {
    display: grid;
    gap: 10px;
    &--tiles {
      grid-template-columns: repeat(auto-fill, minmax(104px, 1fr));
    }
    &--chips {
      grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
    }
  }
  .gds-ico svg {
    display: block;
    width: 100%;
    height: 100%;
  }
  .gds-ico .cls-1,
  .gds-ico .cls-2 {
    fill: currentColor;
    stroke: none;
  }
  .gds-opt {
    appearance: none;
    -webkit-appearance: none;
    font: inherit;
    color: inherit;
    cursor: pointer;
    text-align: start;
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 52px;
    padding: 10px 14px;
    background: var(--gds-surface);
    border: 1.5px solid var(--gds-line);
    border-radius: 14px;
    position: relative;
    transition: background 0.15s, border-color 0.15s, box-shadow 0.15s,
      transform 0.1s;
    -webkit-tap-highlight-color: transparent;
    &:hover {
      border-color: #8bc98b;
      background: #f7fcf7;
    }
    &:focus-visible {
      outline: 3px solid rgba(76, 175, 80, 0.55);
      outline-offset: 2px;
    }
    &:active {
      transform: scale(0.98);
    }
    &.is-on {
      background: var(--gds-mint);
      border-color: var(--gds-primary);
      box-shadow: inset 0 0 0 1px var(--gds-primary);
    }
    &__check {
      flex: 0 0 24px;
      width: 24px;
      height: 24px;
      border-radius: 50%;
      border: 2px solid #b4cfb4;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: var(--gds-surface);
      transition: all 0.15s;
    }
    &.is-on .gds-opt__check {
      background: var(--gds-primary);
      border-color: var(--gds-primary);
    }
    &__label {
      font-weight: 500;
      line-height: 1.3;
    }
    &--tile {
      flex-direction: column;
      justify-content: center;
      text-align: center;
      gap: 8px;
      min-height: 108px;
      padding: 14px 8px 12px;
      .gds-opt__icon {
        width: 56px;
        height: 40px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #55675a;
        transition: color 0.15s, transform 0.15s;
        .v-icon {
          color: inherit;
        }
      }
      &.is-on .gds-opt__icon {
        color: var(--gds-primary);
        transform: scale(1.06);
      }
      .gds-opt__label {
        font-size: 0.9rem;
      }
    }
    &__badge {
      position: absolute;
      top: 8px;
      inset-inline-end: 8px;
      width: 20px;
      height: 20px;
      border-radius: 50%;
      border: 1.5px solid #c3d8c3;
      background: var(--gds-surface);
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }
    &.is-on .gds-opt__badge {
      background: var(--gds-primary);
      border-color: var(--gds-primary);
    }
  }

  /* ---------- segmented ---------- */
  .gds-seg {
    display: flex;
    max-width: 440px;
    padding: 4px;
    gap: 4px;
    background: #f1f7f1;
    border: 1.5px solid var(--gds-line);
    border-radius: 14px;
    &__btn {
      flex: 1 1 0;
      min-height: 44px;
      border: 0;
      border-radius: 10px;
      background: transparent;
      font: inherit;
      font-weight: 500;
      cursor: pointer;
      color: var(--gds-ink);
      transition: background 0.15s, color 0.15s, box-shadow 0.15s;
      &:hover {
        background: #e3f0e3;
      }
      &:focus-visible {
        outline: 3px solid rgba(76, 175, 80, 0.55);
        outline-offset: 1px;
      }
      &.is-on {
        background: var(--gds-primary);
        color: #fff;
        box-shadow: 0 2px 6px rgba(19, 128, 18, 0.35);
      }
    }
  }

  /* ---------- teeth chart ---------- */
  .gds-chart {
    min-width: 0;
    &__bar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 6px 12px;
      margin-bottom: 12px;
    }
    &__hint {
      margin: 0;
      flex: 1 1 220px;
      font-size: 0.85rem;
      color: var(--gds-muted);
    }
    &__bar-actions {
      display: flex;
      gap: 4px;
    }
    &__arches {
      display: grid;
      gap: 12px;
      grid-template-columns: minmax(0, 1fr);
      direction: ltr;
    }
    &--mid .gds-chart__arches,
    &--wide .gds-chart__arches {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }
  .gds-quad {
    background: #f6fbf6;
    border: 1px solid var(--gds-line);
    border-radius: 16px;
    padding: 10px;
    min-width: 0;
    &__btn {
      appearance: none;
      width: 100%;
      min-height: 44px;
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 6px 12px;
      margin-bottom: 10px;
      font: inherit;
      font-weight: 600;
      color: var(--gds-primary);
      background: var(--gds-surface);
      border: 1.5px solid var(--gds-line);
      border-radius: 12px;
      cursor: pointer;
      transition: background 0.15s, border-color 0.15s, color 0.15s;
      &:hover {
        border-color: #8bc98b;
      }
      &:focus-visible {
        outline: 3px solid rgba(76, 175, 80, 0.55);
        outline-offset: 2px;
      }
      &.is-some {
        background: var(--gds-mint);
        border-color: var(--gds-accent);
      }
      &.is-all {
        background: var(--gds-primary);
        border-color: var(--gds-primary);
        color: #fff;
      }
    }
    &__name {
      flex: 1;
      text-align: start;
    }
    &__count {
      font-size: 0.8rem;
      font-weight: 500;
      opacity: 0.85;
    }
    &__teeth {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 6px;
    }
  }
  .gds-chart--wide .gds-quad__teeth {
    grid-template-columns: repeat(8, minmax(0, 1fr));
    gap: 4px;
  }
  .gds-tooth {
    appearance: none;
    font: inherit;
    cursor: pointer;
    min-height: 56px;
    min-width: 0;
    padding: 6px 2px 4px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 3px;
    background: var(--gds-surface);
    color: #66786a;
    border: 1.5px solid var(--gds-line);
    border-radius: 10px;
    transition: background 0.15s, color 0.15s, border-color 0.15s,
      transform 0.1s;
    -webkit-tap-highlight-color: transparent;
    &:hover {
      border-color: #8bc98b;
    }
    &:active {
      transform: scale(0.95);
    }
    &:focus-visible {
      outline: 3px solid rgba(76, 175, 80, 0.55);
      outline-offset: 1px;
    }
    &__icon {
      display: flex;
      align-items: center;
      justify-content: center;
      width: 100%;
      height: 24px;
      svg {
        width: auto;
        max-width: 80%;
        height: 24px;
      }
    }
    &__num {
      font-size: 0.78rem;
      font-weight: 700;
      line-height: 1;
    }
    &.is-on {
      background: var(--gds-primary);
      border-color: var(--gds-primary);
      color: #fff;
    }
  }

  /* ---------- bottom bar ---------- */
  .gds-bar {
    position: fixed;
    inset-inline: 0;
    bottom: 0;
    z-index: 6;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 16px calc(10px + env(safe-area-inset-bottom, 0px));
    background: var(--gds-surface);
    border-top: 1px solid var(--gds-line);
    box-shadow: 0 -6px 18px var(--gds-line);
    &__info {
      display: flex;
      flex-direction: column;
      min-width: 0;
      flex: 1;
      line-height: 1.25;
      small {
        color: var(--gds-muted);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
      }
    }
    &__btn {
      min-height: 48px;
      border-radius: 14px;
      text-transform: none;
      font-weight: 600;
    }
  }

  @media (max-width: 599px) {
    .gds-step {
      padding: 16px;
      border-radius: 16px;
    }
    &__title {
      font-size: 1.4rem;
    }
    .gds-patient-row .gds-add-patient {
      width: 100%;
    }
  }
}

/* shared pieces: also rendered inside dialogs / bottom sheet (outside .gds-nr) */
.gds-avatar {
  flex: 0 0 44px;
  width: 44px;
  height: 44px;
  border-radius: 50%;
  background: #c8e6c9;
  color: var(--gds-primary);
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  &--sm {
    flex-basis: 34px;
    width: 34px;
    height: 34px;
    font-size: 0.8rem;
  }
  &.is-empty {
    background: #eceff1;
    color: #90a4ae;
  }
}

/* ---------- summary ---------- */
.gds-sticky {
  position: sticky;
  top: 88px;
  max-height: calc(100vh - 104px);
  overflow: auto;
  border-radius: 20px;
}
.gds-sumcard {
  border: 1px solid var(--gds-line);
  border-radius: 20px !important;
  padding: 18px;
  box-shadow: 0 8px 22px rgba(19, 128, 18, 0.07) !important;
  &__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 14px;
    h2 {
      font-size: 1.1rem;
      font-weight: 600;
      margin: 0;
    }
  }
}
.gds-sum {
  &__row {
    display: flex;
    align-items: center;
    gap: 12px;
    &--doctor {
      margin-top: 12px;
    }
  }
  &__who {
    padding-bottom: 14px;
    border-bottom: 1px dashed var(--gds-line);
    margin-bottom: 12px;
  }
  &__who-text {
    display: flex;
    flex-direction: column;
    min-width: 0;
    flex: 1;
    line-height: 1.3;
  }
  &__doc-ico {
    width: 44px;
    flex: 0 0 44px;
  }
  &__label {
    font-size: 0.72rem;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--gds-muted);
    font-weight: 600;
  }
  &__value {
    overflow-wrap: anywhere;
  }
  &__ar {
    color: var(--gds-muted);
    font-size: 0.85rem;
  }
  &__none {
    color: #8a968a;
    font-style: italic;
  }
  &__empty {
    color: var(--gds-muted);
    font-size: 0.875rem;
    margin: 4px 0 14px;
  }
  &__group {
    margin-bottom: 14px;
  }
  &__group-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 6px;
  }
  &__n {
    font-size: 0.75rem;
    background: var(--gds-mint);
    color: var(--gds-primary);
    border-radius: 10px;
    padding: 0 8px;
    font-weight: 700;
  }
  &__chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
  }
}
.gds-dispatch {
  margin-top: 8px;
  &__wrap {
    display: block;
  }
  &__btn {
    min-height: 52px;
    border-radius: 14px;
    font-weight: 600;
    letter-spacing: 0.02em;
    text-transform: none;
  }
  &__missing {
    margin: 8px 2px 0;
    font-size: 0.8rem;
    color: var(--gds-muted);
  }
}
.gds-looks-disabled {
  opacity: 0.55;
  filter: grayscale(0.35);
}


.gds-btn44 {
  min-height: 44px;
}

.gds-ac-name {
  display: flex;
  flex-direction: column;
  line-height: 1.3;
}
.gds-ac-ar {
  color: #5d6b5d;
  font-size: 0.85rem;
}
/* bottom sheet / dialogs render outside .gds-nr (teleported) */
.gds-sheet {
  background: var(--gds-surface);
  border-radius: 20px 20px 0 0 !important;
  max-height: 88vh;
  .gds-sheet__card {
    border-radius: 20px 20px 0 0;
    display: flex;
    flex-direction: column;
    max-height: 88vh;
  }
  .gds-sheet__grab {
    width: 44px;
    height: 5px;
    border-radius: 3px;
    background: #cfd8cf;
    margin: 8px auto 0;
  }
  .gds-sheet__head {
    padding: 8px 12px 0 20px;
    margin-bottom: 4px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    h2 {
      font-size: 1.1rem;
      font-weight: 600;
      margin: 0;
    }
  }
  .gds-sheet__body {
    overflow: auto;
  }
  .gds-sheet__foot {
    padding: 8px 20px calc(16px + env(safe-area-inset-bottom, 0px));
    border-top: 1px solid #e3eee3;
  }
}
.gds-dialog {
  border-radius: 20px !important;
  .gds-dialog__title {
    font-weight: 600;
  }
  .gds-dialog__lead {
    color: #5d6b5d;
  }
  .gds-dialog__actions {
    padding: 12px 20px 16px;
    flex-wrap: wrap;
    gap: 8px;
  }
}
.gds-success {
  .gds-success__ico {
    width: 76px;
    height: 76px;
    border-radius: 50%;
    background: #138012;
    margin: 0 auto 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    animation: gds-pop 0.4s ease-out;
  }
  .gds-success__title {
    font-size: 1.35rem;
    font-weight: 600;
    margin: 0 0 8px;
  }
  .gds-success__rq {
    font-size: 1.05rem;
    margin: 0 0 6px;
    strong {
      color: #138012;
      font-size: 1.2rem;
      margin-inline-start: 6px;
    }
  }
  .gds-success__msg {
    color: #5d6b5d;
    margin: 0;
  }
  .gds-success__actions {
    justify-content: center;
    padding-bottom: 24px;
  }
}
.gds-sum__who,
.gds-sum__group {
  /* shared by dialog / sheet (rendered outside .gds-nr) */
  &:not(:first-child) {
    margin-top: 0;
  }
}
@keyframes gds-pop {
  0% {
    transform: scale(0.4);
    opacity: 0;
  }
  70% {
    transform: scale(1.1);
  }
  100% {
    transform: scale(1);
    opacity: 1;
  }
}
.gds-fade-enter-active,
.gds-fade-leave-active {
  transition: opacity 0.2s;
}
.gds-fade-enter,
.gds-fade-leave-to {
  opacity: 0;
}
.gds-slide-enter-active,
.gds-slide-leave-active {
  transition: opacity 0.2s, transform 0.2s;
}
.gds-slide-enter,
.gds-slide-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}
@media (prefers-reduced-motion: reduce) {
  .gds-nr *,
  .gds-success * {
    transition: none !important;
    animation: none !important;
  }
}
</style>

<style>
@media (max-width: 959px) {
  body.gds-nr-page .v-speed-dial--bottom {
    bottom: 88px !important;
  }
}
</style>

<style lang="scss">
.v-application .gds-nr {
  padding-block: 0;
  .gds-nr__head {
    margin-block-end: 8px;
    align-items: center;
  }
  .gds-nr__title {
    font-size: 1.25rem;
    margin: 0;
  }
  .gds-step {
    padding-block: 12px;
    margin-block-end: 8px;
  }
  .gds-step__head {
    margin-block-end: 8px;
  }
  .gds-steps {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-block-end: 10px;
  }
  .gds-steps__item {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 12px 5px 6px;
    border: 1px solid var(--gds-field-line);
    border-radius: 999px;
    background: var(--gds-surface);
    color: var(--gds-text);
    font-size: 0.8125rem;
    cursor: pointer;
    &.is-active {
      border-color: var(--gds-accent);
      background: var(--gds-soft);
      font-weight: 600;
    }
  }
  .gds-steps__badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background: var(--gds-line);
    font-size: 0.6875rem;
  }
  .gds-steps__item.is-done .gds-steps__badge {
    background: var(--gds-accent);
  }
  .gds-steps__nav {
    display: flex;
    justify-content: space-between;
  }
}
</style>
