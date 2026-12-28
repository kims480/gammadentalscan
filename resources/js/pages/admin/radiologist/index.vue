<template>
  <div class="gds-page rad">
    <gds-page-header title="Scan room" subtitle="Call patients, see what to scan, and finish the case" icon="mdi-radiology-box-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Scan room' }]">
      <template #actions>
        <v-select v-model="room" :items="rooms" label="My room" dense outlined hide-details style="max-width: 190px" @change="pickRoom"></v-select>
        <v-btn v-if="canManage" outlined @click="roomsDialog = true"><v-icon left>mdi-cog-outline</v-icon>Rooms</v-btn>
        <v-btn v-if="displayUrl" outlined :href="displayUrl" target="_blank"><v-icon left>mdi-monitor</v-icon>Waiting-room screen</v-btn>
      </template>
    </gds-page-header>

    <div v-if="!room" class="gds-card pa-8 text-center">
      <v-icon size="48" color="grey lighten-1">mdi-door-open</v-icon>
      <div class="gds-h2 mt-2">Choose your room to begin</div>
      <div class="gds-caption">Patients are assigned to a room. Whoever is working in the room calls the next patient.</div>
    </div>

    <v-row v-else>
      <!-- Current case -->
      <v-col cols="12" md="8">
        <div v-if="board.current" class="gds-card pa-4 rad-current" :class="'rad-current--' + board.current.status">
          <div class="d-flex align-center flex-wrap" style="gap: 10px">
            <span class="rad-code">{{ board.current.code }}</span>
            <div class="flex-grow-1">
              <div class="rad-name">{{ patientName }}</div>
              <div class="gds-caption">
                <template v-if="cs.patient && cs.patient.code">{{ cs.patient.code }} &middot; </template>
                <template v-if="cs.patient && cs.patient.age">{{ cs.patient.age }} y &middot; </template>
                <template v-if="cs.patient && cs.patient.gender && cs.patient.gender !== 'NA'">{{ cs.patient.gender }} &middot; </template>
                <template v-if="cs.patient && cs.patient.telephone">{{ cs.patient.telephone }} &middot; </template>
                <template v-if="cs.doctor">Referred by {{ cs.doctor.name }}</template>
              </div>
            </div>
            <v-chip :color="board.current.status === 'serving' ? 'blue darken-2' : 'orange darken-2'" dark label>
              {{ board.current.status === "serving" ? "Scanning" : "Called" }}
            </v-chip>
            <v-chip v-if="board.current.attempts > 1" color="red lighten-4" text-color="red darken-3" label>Attempt {{ board.current.attempts }}</v-chip>
          </div>

          <div class="d-flex flex-wrap mt-3" style="gap: 8px">
            <v-btn v-if="board.current.status === 'called'" color="blue darken-2" dark depressed large :loading="busy" @click="act('start')">
              <v-icon left>mdi-play</v-icon>Start scan
            </v-btn>
            <v-btn v-if="board.current.status === 'serving'" color="green darken-2" dark depressed large :loading="busy" @click="completeDialog = true">
              <v-icon left>mdi-check-bold</v-icon>Complete
            </v-btn>
            <v-btn outlined :disabled="busy" @click="act('skip')"><v-icon left>mdi-account-off-outline</v-icon>No show</v-btn>
            <v-btn outlined :disabled="busy" @click="act('release')"><v-icon left>mdi-undo-variant</v-icon>Back to queue</v-btn>
            <v-btn v-if="branchCount > 1" outlined :disabled="busy" @click="transferOpen = true"><v-icon left>mdi-swap-horizontal</v-icon>Transfer</v-btn>
          </div>

          <div v-if="cs.request" class="rad-req mt-4">
            <div class="d-flex align-center mb-2">
              <v-icon color="green darken-2" class="mr-2">mdi-clipboard-text-outline</v-icon>
              <div class="gds-h2">Scan requirements</div>
              <span class="gds-caption ml-3">Request {{ cs.request.rqNum }} &middot; <span dir="auto">{{ patientName }}</span></span>
            </div>

            <div v-if="!totalServices" class="gds-caption">No services were recorded for this request.</div>

            <div v-if="groupPurposes.length" class="rad-group">
              <h3><v-icon small color="green darken-2">mdi-bullseye-arrow</v-icon> Purpose</h3>
              <span class="rad-chip" v-for="p in groupPurposes" :key="p.key">{{ p.label }}</span>
            </div>
            <div v-if="groupTwoD.length" class="rad-group">
              <h3><v-icon small color="green darken-2">mdi-scan-helper</v-icon> 2D imaging</h3>
              <span class="rad-chip" v-for="i in groupTwoD" :key="i.key">{{ i.label }}</span>
            </div>
            <div v-if="threeDCount" class="rad-group">
              <h3><v-icon small color="green darken-2">mdi-cube-scan</v-icon> 3D imaging (CBCT)
                <span class="gds-caption ml-1">{{ threeDCount }} {{ threeDCount === 1 ? "tooth" : "teeth" }}</span></h3>
              <teeth-read-only :value="state.threeD" />
              <div class="mt-2">
                <span class="rad-chip rad-chip--tooth" v-for="t in threeDItems" :key="t.key">{{ t.label }}</span>
              </div>
            </div>
            <div v-if="groupPhotography.length" class="rad-group">
              <h3><v-icon small color="green darken-2">mdi-camera-outline</v-icon> Photography</h3>
              <span class="rad-chip" v-for="i in groupPhotography" :key="i.key">{{ i.label }}</span>
            </div>
            <div v-if="groupPrinting.length" class="rad-group">
              <h3><v-icon small color="green darken-2">mdi-printer-3d</v-icon> 3D printing</h3>
              <span class="rad-chip" v-for="i in groupPrinting" :key="i.key">{{ i.label }}</span>
            </div>
            <div v-if="groupDelivery.length" class="rad-group">
              <h3><v-icon small color="green darken-2">mdi-package-variant-closed</v-icon> Delivery</h3>
              <span class="rad-chip" v-for="i in groupDelivery" :key="i.key">{{ i.label }}</span>
            </div>

            <div v-if="cs.request.details" class="rad-note mt-3"><b>Doctor's details:</b> {{ cs.request.details }}</div>
            <div v-if="board.current.notes" class="rad-note mt-2"><b>Reception note:</b> {{ board.current.notes }}</div>
            <div v-for="n in cs.notes" :key="n.id" class="rad-note mt-2">
              <b>{{ n.by || "Note" }}<template v-if="n.is_internal"> (internal)</template>:</b> {{ n.body }}
            </div>
          </div>
          <div v-else class="gds-caption mt-4">This token has no linked request, so there are no requirements on file.</div>
        </div>

        <div v-else class="gds-card pa-8 text-center">
          <v-icon size="56" color="green lighten-2">mdi-account-clock-outline</v-icon>
          <div class="gds-h2 mt-2">{{ board.counts.waiting ? "Ready for the next patient" : "Nobody is waiting" }}</div>
          <div class="gds-caption mb-4">{{ room }} &middot; {{ board.counts.done }} finished today</div>
          <v-btn large depressed color="green darken-2" dark :disabled="!board.counts.waiting" :loading="busy" @click="next">
            <v-icon left>mdi-bullhorn-outline</v-icon>Next patient
          </v-btn>
        </div>

        <div class="gds-card pa-3 mt-3" v-if="board.current && board.counts.waiting">
          <v-btn text color="grey darken-2" disabled><v-icon left>mdi-information-outline</v-icon>Finish or release this patient before calling the next one.</v-btn>
        </div>
      </v-col>

      <!-- Queue -->
      <v-col cols="12" md="4">
        <div class="gds-card pa-3">
          <div class="gds-h2 mb-2">Waiting <span class="gds-caption">{{ board.waiting.length }}</span>
            <span v-if="board.counts.other_rooms" class="gds-caption ml-2">&middot; {{ board.counts.other_rooms }} in other rooms</span></div>
          <div v-if="!board.waiting.length" class="gds-caption text-center py-4">Nobody is waiting for {{ room }}.</div>
          <div v-for="t in board.waiting" :key="t.id" class="rad-token">
            <span class="rad-token__code">{{ t.code }}</span>
            <span class="flex-grow-1 rad-token__who">
              <b>{{ t.name }}</b> <v-icon v-if="t.priority" x-small color="red">mdi-flag</v-icon>
              <small>{{ t.scheduled_at }}<template v-if="t.service"> &middot; {{ t.service }}</template><template v-if="!t.room"> &middot; any room</template></small>
            </span>
            <v-btn x-small outlined :disabled="busy" @click="callSpecific(t)">Call</v-btn>
          </div>
        </div>
        <div class="gds-card pa-3 mt-3">
          <div class="gds-h2 mb-2">Finished <span class="gds-caption">{{ board.finished.length }}</span></div>
          <div v-if="!board.finished.length" class="gds-caption text-center py-4">No scans finished yet.</div>
          <div v-for="t in board.finished" :key="t.id" class="rad-token rad-token--done">
            <span class="rad-token__code">{{ t.code }}</span>
            <span class="flex-grow-1 rad-token__who">
              <b>{{ t.name }}</b>
              <small>{{ t.status === "no_show" ? "No show" : "Done" }}<template v-if="t.attempts > 1"> &middot; {{ t.attempts }} attempts</template></small>
            </span>
            <v-btn x-small outlined :disabled="busy || !!board.current" title="Call again, e.g. to rescan" @click="callSpecific(t)">Rescan</v-btn>
          </div>
        </div>
      </v-col>
    </v-row>

    <!-- Complete -->
    <v-dialog v-model="completeDialog" max-width="460">
      <v-card>
        <v-card-title>Mark {{ board.current && board.current.code }} as completed</v-card-title>
        <v-card-text>
          <v-textarea v-model="completeNotes" label="Notes (optional)" rows="3" outlined hide-details counter="300" maxlength="300"></v-textarea>
        </v-card-text>
        <v-card-actions>
          <v-spacer></v-spacer>
          <v-btn text @click="completeDialog = false">Cancel</v-btn>
          <v-btn color="green darken-2" dark depressed :loading="busy" @click="complete"><v-icon left>mdi-check-bold</v-icon>Complete</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Rooms (managers) -->
    <v-dialog v-model="roomsDialog" max-width="420">
      <v-card>
        <v-card-title>Scan rooms</v-card-title>
        <v-card-text>
          <v-combobox v-model="roomsEdit" multiple chips deletable-chips outlined hide-details label="Rooms (type a name and press Enter)"></v-combobox>
        </v-card-text>
        <v-card-actions>
          <v-spacer></v-spacer>
          <v-btn text @click="roomsDialog = false">Cancel</v-btn>
          <v-btn color="primary" depressed :loading="busy" @click="saveRooms">Save</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <transfer-branch-dialog
      v-if="board.current"
      v-model="transferOpen"
      :request-id="cs.request ? Number(cs.request.id) : null"
      :token-id="cs.request ? null : board.current.id"
      :from-branch="board.current.branch_id"
      :label="board.current.code + ' ' + patientName"
      @done="onTransferred"
    />

    <v-snackbar v-model="snack.open" :color="snack.error ? 'red darken-2' : 'green darken-2'" timeout="4000">{{ snack.text }}</v-snackbar>
  </div>
</template>

<script>
import api from "@/services/ServicesConst";
import TeethReadOnly from "@/components/requests/view/TeethReadOnly.vue";
import TransferBranchDialog from "@/components/TransferBranchDialog.vue";
import { branchState, loadBranches } from "@/utils/branches";
import { PURPOSES, PHOTOGRAPHY, PRINTING, DELIVERY, buildState, buildSummary } from "@/components/requests/view/viewModel";

const KEY = "gds.radiologist.room";
const EMPTY = () => ({
  room: null, current: null, case: null, waiting: [], finished: [],
  counts: { waiting: 0, done: 0, other_rooms: 0 }, rooms: [],
});

export default {
  name: "RadiologistScreen",
  components: { TeethReadOnly, TransferBranchDialog },
  data() {
    return {
      room: localStorage.getItem(KEY) || "",
      rooms: [],
      board: EMPTY(),
      busy: false,
      timer: null,
      displayUrl: "",
      completeDialog: false,
      completeNotes: "",
      roomsDialog: false,
      transferOpen: false,
      roomsEdit: [],
      snack: { open: false, text: "", error: false },
    };
  },
  computed: {
    canManage() {
      return ["SUPER_ADMIN", "DEVELOPER", "ADMIN"].some((r) => this.$store.getters.checkPermission(r));
    },
    branchCount() {
      return branchState.branches.filter((b) => b.active).length;
    },
    cs() {
      return this.board.case || {};
    },
    patientName() {
      const p = this.cs.patient;
      return (p && p.display_name) || (this.board.current && this.board.current.name) || "";
    },
    state() {
      return buildState(this.cs.request || {});
    },
    summary() {
      return buildSummary(this.state);
    },
    groupPurposes() {
      const out = PURPOSES.filter((p) => this.state.purposes[p.key]).map((p) => ({ key: p.key, label: p.label }));
      if (this.state.otherEnabled) out.push({ key: "__other", label: "Other: " + this.state.otherPurpose });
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
    groupDelivery() {
      return DELIVERY.filter((i) => this.state.delivery[i.key]);
    },
    totalServices() {
      return this.groupPurposes.length + this.groupTwoD.length + this.threeDCount + this.groupPhotography.length + this.groupPrinting.length;
    },
  },
  created() {
    loadBranches();
    this.loadRooms().then(() => this.load());
    this.timer = setInterval(() => { if (!document.hidden && !this.busy) this.load(); }, 5000);
  },
  beforeDestroy() {
    clearInterval(this.timer);
  },
  methods: {
    say(text, error = false) {
      this.snack = { open: true, text, error };
    },
    err(e) {
      const d = e && e.response && e.response.data;
      this.say((d && d.message) || "Something went wrong. Please try again.", true);
      return this.load();
    },
    loadRooms() {
      return api.myApiClient.get("radiologist/rooms").then((r) => {
        this.rooms = r.data.rooms || [];
        this.displayUrl = r.data.display_url || "";
        if (this.room && this.rooms.indexOf(this.room) < 0) this.room = "";
      }).catch(() => {});
    },
    pickRoom() {
      localStorage.setItem(KEY, this.room || "");
      this.board = EMPTY();
      this.load();
    },
    load() {
      if (!this.room) return Promise.resolve();
      const asked = this.room;
      return api.myApiClient.get("radiologist/board", { params: { room: asked } }).then((r) => {
        if (asked === this.room) this.board = { ...EMPTY(), ...r.data };
      }).catch(() => {});
    },
    run(call, ok) {
      this.busy = true;
      return call.then((r) => { if (ok) this.say(ok(r)); return this.load(); }).catch((e) => this.err(e)).then(() => { this.busy = false; });
    },
    next() {
      return this.run(api.myApiClient.post("radiologist/next", { room: this.room }), (r) => "Called " + r.data.token.code);
    },
    act(what) {
      const t = this.board.current;
      if (!t) return null;
      return this.run(api.myApiClient.post("radiologist/tokens/" + t.id + "/" + what), null);
    },
    complete() {
      const t = this.board.current;
      if (!t) return null;
      return this.run(api.myApiClient.post("radiologist/tokens/" + t.id + "/complete", { notes: this.completeNotes || null }), () => t.code + " completed")
        .then(() => { this.completeDialog = false; this.completeNotes = ""; });
    },
    callSpecific(t) {
      const park = !!this.board.current && this.board.current.id !== t.id;
      if (park && !window.confirm("Send " + this.board.current.code + " back to the queue and call " + t.code + "?")) return null;
      return this.run(api.myApiClient.post("radiologist/tokens/" + t.id + "/call", { room: this.room, park }), () => "Called " + t.code);
    },
    onTransferred(d) {
      this.say(d.message);
      this.load();
    },
    saveRooms() {
      const rooms = this.roomsEdit.map((r) => String(r).trim()).filter(Boolean);
      return this.run(api.myApiClient.put("radiologist/rooms", { rooms }), () => "Rooms saved").then(() => { this.roomsDialog = false; return this.loadRooms(); });
    },
  },
  watch: {
    roomsDialog(v) {
      if (v) this.roomsEdit = this.rooms.slice();
    },
  },
};
</script>

<style scoped>
.rad-code { font-size: 34px; font-weight: 800; letter-spacing: 1px; color: #2e7d32; min-width: 92px; }
.rad-name { font-size: 20px; font-weight: 700; }
.rad-current { border-left: 6px solid #fb8c00; }
.rad-current--serving { border-left-color: #1565c0; }
.rad-group { margin-top: 12px; }
.rad-group h3 { font-size: 13px; font-weight: 700; margin-bottom: 6px; color: #37474f; }
.rad-chip { display: inline-block; background: #e8f5e9; color: #1b5e20; border-radius: 14px; padding: 3px 11px; margin: 0 6px 6px 0; font-size: 13px; }
.rad-chip--tooth { background: #e3f2fd; color: #0d47a1; }
.rad-note { background: #fff8e1; border-radius: 6px; padding: 8px 10px; font-size: 13px; }
.rad-token { display: flex; align-items: center; gap: 8px; padding: 7px 0; border-bottom: 1px solid #eceff1; }
.rad-token:last-child { border-bottom: 0; }
.rad-token__code { font-weight: 800; color: #2e7d32; min-width: 56px; }
.rad-token__who small { display: block; color: #78909c; }
.rad-token--done .rad-token__code { color: #90a4ae; }
</style>
