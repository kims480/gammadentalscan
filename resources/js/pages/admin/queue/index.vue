<template>
  <div class="gds-page">
    <gds-page-header title="Patient queue" :subtitle="'Tokens, appointment times and calling' + (branch ? ' · ' + branch.name : '')" icon="mdi-ticket-confirmation-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Queue' }]">
      <template #primary>
        <v-btn color="primary" depressed @click="edit()"><v-icon left>mdi-plus</v-icon>New token</v-btn>
      </template>
      <template #actions>
        <v-text-field v-model="day" type="date" dense outlined hide-details style="max-width: 170px" aria-label="Day" @change="load"></v-text-field>
        <v-btn outlined @click="printDay"><v-icon left>mdi-printer</v-icon>Print list</v-btn>
        <v-btn outlined :href="displayUrl" target="_blank"><v-icon left>mdi-monitor</v-icon>Waiting-room screen</v-btn>
      </template>
    </gds-page-header>

    <div class="gds-card pa-3 mb-3 d-flex flex-wrap align-center" style="gap: 10px">
      <v-btn large depressed color="green darken-2" :dark="isToday && !!count('waiting')" :disabled="!isToday || !count('waiting')" @click="callNext">
        <v-icon left>mdi-bullhorn-outline</v-icon>Call next
      </v-btn>
      <v-text-field v-model="room" label="My room / counter" dense outlined hide-details style="max-width: 200px" @change="saveRoom"></v-text-field>
      <v-spacer></v-spacer>
      <v-chip v-for="c in summary" :key="c.label" :color="c.color" label>{{ c.label }}: <b class="ml-1">{{ c.value }}</b></v-chip>
    </div>

    <v-row>
      <v-col v-for="col in columns" :key="col.title" cols="12" md="4">
        <div class="gds-card pa-3 queue-col">
          <div class="gds-h2 mb-2">{{ col.title }} <span class="gds-caption">{{ col.items.length }}</span></div>
          <div v-if="!col.items.length" class="gds-caption text-center py-6">{{ col.empty }}</div>
          <div v-for="t in col.items" :key="t.id" class="queue-token" :class="'queue-token--' + t.status">
            <div class="d-flex align-center">
              <span class="queue-token__code">{{ t.code }}</span>
              <span class="flex-grow-1 queue-token__who">
                <b>{{ t.name }}</b>
                <small>{{ t.scheduled_at.slice(11) }}<template v-if="t.service"> &middot; {{ t.service }}</template><template v-if="t.room"> &middot; {{ t.room }}</template></small>
              </span>
              <v-icon v-if="t.notified_at" small title="Patient was messaged" color="green">mdi-message-text-outline</v-icon>
            </div>
            <div class="d-flex flex-wrap align-center mt-1" style="gap: 2px">
              <v-btn v-if="t.status === 'waiting'" x-small depressed color="green darken-2" dark @click="set(t, 'called')">Call</v-btn>
              <v-btn v-if="t.status === 'called'" x-small depressed color="blue darken-2" dark @click="set(t, 'serving')">Start</v-btn>
              <v-btn v-if="['called', 'serving'].indexOf(t.status) !== -1" x-small depressed color="green darken-3" dark @click="set(t, 'done')">Done</v-btn>
              <v-btn v-if="t.status === 'called'" x-small text color="orange darken-3" @click="set(t, 'no_show')">No show</v-btn>
              <v-btn v-if="['no_show', 'cancelled', 'done'].indexOf(t.status) !== -1" x-small text @click="set(t, 'waiting')">Back to waiting</v-btn>
              <span v-if="['no_show', 'cancelled'].indexOf(t.status) !== -1" class="gds-caption ml-1">{{ t.status.replace("_", " ") }}</span>
              <v-spacer></v-spacer>
              <v-btn icon x-small aria-label="Message patient" title="Message the patient" @click="openNotify(t)"><v-icon x-small>mdi-send-outline</v-icon></v-btn>
              <v-btn icon x-small aria-label="Print token" title="Print the token slip" @click="slip(t)"><v-icon x-small>mdi-printer</v-icon></v-btn>
              <v-btn icon x-small aria-label="Edit token" title="Edit / reschedule" @click="edit(t)"><v-icon x-small>mdi-calendar-edit</v-icon></v-btn>
              <v-btn icon x-small aria-label="Delete token" title="Delete" @click="remove(t)"><v-icon x-small color="red">mdi-delete-outline</v-icon></v-btn>
            </div>
          </div>
        </div>
      </v-col>
    </v-row>

    <v-dialog v-model="dialog" max-width="600" scrollable>
      <v-card>
        <v-card-title class="subtitle-1 font-weight-bold">{{ form.id ? "Edit token " + form.code : "New token" }}</v-card-title>
        <v-card-text>
          <v-autocomplete v-model="form.patient_id" :items="patients" :item-text="(p) => p.display_name + (p.code ? ' · ' + p.code : '')" item-value="id" label="Registered patient (optional)" outlined dense clearable @change="pickPatient"></v-autocomplete>
          <v-row dense>
            <v-col cols="12"><v-text-field v-model="form.name" label="Name *" outlined dense></v-text-field></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.phone" label="Phone with country code" outlined dense></v-text-field></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.email" label="Email" outlined dense></v-text-field></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.date" label="Date *" type="date" outlined dense></v-text-field></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.time" label="Time *" type="time" outlined dense></v-text-field></v-col>
            <v-col cols="12" sm="8"><v-combobox v-model="form.service" :items="services" label="Service" outlined dense></v-combobox></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model="form.room" label="Room" outlined dense></v-text-field></v-col>
            <v-col cols="12"><v-text-field v-model="form.notes" label="Notes" outlined dense></v-text-field></v-col>
            <v-col cols="12" class="d-flex flex-wrap" style="gap: 20px">
              <v-switch v-model="form.priority" label="Priority" class="mt-0" hide-details></v-switch>
              <v-checkbox v-if="!form.id" v-model="form.print" label="Print the slip" class="mt-0" hide-details></v-checkbox>
              <v-checkbox v-if="!form.id" v-model="form.tell" label="Message the patient the time" class="mt-0" hide-details></v-checkbox>
            </v-col>
          </v-row>
          <v-alert v-if="error" type="error" text dense class="mt-3">{{ error }}</v-alert>
        </v-card-text>
        <v-card-actions>
          <v-spacer></v-spacer>
          <v-btn text @click="dialog = false">Cancel</v-btn>
          <v-btn color="green darken-2" dark depressed :loading="busy" @click="save">{{ form.id ? "Save" : "Create token" }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="message.open" max-width="440">
      <v-card v-if="message.token">
        <v-card-title class="subtitle-1 font-weight-bold">Message {{ message.token.name }} ({{ message.token.code }})</v-card-title>
        <v-card-text>
          <v-radio-group v-model="message.kind" row hide-details class="mt-0">
            <v-radio label="Appointment time" value="appointment"></v-radio>
            <v-radio label="It is your turn" value="turn"></v-radio>
          </v-radio-group>
          <div class="d-flex mt-2" style="gap: 18px">
            <v-checkbox v-model="message.channels" value="email" label="Email" hide-details></v-checkbox>
            <v-checkbox v-model="message.channels" value="whatsapp" label="WhatsApp" hide-details></v-checkbox>
            <v-checkbox v-model="message.channels" value="sms" label="SMS" hide-details></v-checkbox>
          </div>
          <div v-if="message.result" class="mt-4">
            <v-alert v-for="c in message.result.sent" :key="c" type="success" text dense>Sent by {{ c }}.</v-alert>
            <v-alert v-for="(m, c) in message.result.errors" :key="'e' + c" type="warning" text dense>{{ c }}: {{ m }}</v-alert>
            <v-btn v-for="(href, c) in message.result.links" :key="c" :href="href" target="_blank" rel="noopener" small depressed color="green darken-2" dark class="mr-2 mb-1">Open {{ c }}</v-btn>
          </div>
        </v-card-text>
        <v-card-actions>
          <v-spacer></v-spacer>
          <v-btn text @click="message.open = false">Close</v-btn>
          <v-btn color="green darken-2" dark depressed :disabled="!message.channels.length" @click="send">Send</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script>
import api from "@/services/ServicesConst";
import { confirmThen, errorText, toast } from "@/pages/admin/content/helpers";
import { printSlip, printList } from "./print";

const pad = (n) => String(n).padStart(2, "0");
const localDay = (d = new Date()) => d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate());

export default {
  name: "AdminQueue",
  data() {
    return {
      branch: null, day: localDay(), tokens: [], patients: [], services: [], displayUrl: "", room: this.savedRoom(),
      dialog: false, busy: false, error: "", form: {}, timer: null,
      message: { open: false, token: null, kind: "appointment", channels: ["email"], result: null },
    };
  },
  computed: {
    isToday() {
      return this.day === localDay();
    },
    columns() {
      const by = (list) => this.tokens.filter((t) => list.indexOf(t.status) !== -1);
      return [
        { title: "Waiting", items: by(["waiting"]), empty: "Nobody is waiting." },
        { title: "Now serving", items: by(["called", "serving"]), empty: "Press Call next." },
        { title: "Finished", items: by(["done", "no_show", "cancelled"]), empty: "Nothing finished yet." },
      ];
    },
    summary() {
      return [
        { label: "Total", value: this.tokens.length, color: "grey lighten-3" },
        { label: "Waiting", value: this.count("waiting"), color: "amber lighten-4" },
        { label: "Done", value: this.count("done"), color: "green lighten-4" },
        { label: "No show", value: this.count("no_show"), color: "red lighten-4" },
      ];
    },
  },
  created() {
    this.load();
    // several desks share the queue
    this.timer = setInterval(() => !document.hidden && !this.dialog && this.load(), 15000);
  },
  beforeDestroy() {
    clearInterval(this.timer);
  },
  methods: {
    savedRoom() {
      try {
        return localStorage.getItem("queueRoom") || "";
      } catch (e) {
        return "";
      }
    },
    saveRoom() {
      try {
        localStorage.setItem("queueRoom", this.room);
      } catch (e) {
        /* storage blocked */
      }
    },
    count(status) {
      return this.tokens.filter((t) => t.status === status).length;
    },
    load() {
      return api.myApiClient
        .get("queue", { params: { day: this.day } })
        .then((r) => {
          this.tokens = r.data.tokens;
          this.patients = r.data.patients;
          this.services = r.data.services;
          this.displayUrl = r.data.display_url;
          this.branch = r.data.branch;
        })
        .catch((e) => toast(this, errorText(e), true));
    },
    edit(t) {
      const soon = new Date(Date.now() + 5 * 60000);
      this.form = t
        ? { ...t, date: t.scheduled_at.slice(0, 10), time: t.scheduled_at.slice(11) }
        : { patient_id: null, name: "", phone: "", email: "", service: "", room: "", notes: "", priority: false, print: true, tell: false,
            date: this.isToday ? localDay() : this.day, time: pad(soon.getHours()) + ":" + pad(soon.getMinutes()) };
      this.error = "";
      this.dialog = true;
    },
    pickPatient(id) {
      const p = this.patients.find((x) => x.id === id);
      if (!p) return;
      this.form = { ...this.form, name: p.display_name, phone: p.telephone || "", email: p.email || "" };
    },
    save() {
      const f = this.form;
      if (!f.date || !f.time) {
        this.error = "Choose the date and the time.";
        return;
      }
      this.busy = true;
      const data = { ...f, scheduled_at: f.date + " " + f.time, service: f.service || null, email: f.email || null };
      const call = f.id ? api.myApiClient.put("queue/" + f.id, data) : api.myApiClient.post("queue", data);
      call
        .then((r) => {
          this.dialog = false;
          toast(this, r.data.message);
          this.day = f.date;
          this.load();
          if (!f.id && f.print) this.slip(r.data.token);
          if (!f.id && f.tell) {
            this.openNotify(r.data.token);
            this.message.channels = r.data.token.email ? ["email"] : ["whatsapp"];
          }
        })
        .catch((e) => (this.error = errorText(e)))
        .finally(() => (this.busy = false));
    },
    set(t, status) {
      api.myApiClient.put("queue/" + t.id + "/status", { status, room: this.room || null }).then(() => this.load()).catch((e) => toast(this, errorText(e), true));
    },
    callNext() {
      api.myApiClient.post("queue/next", { room: this.room || null }).then((r) => { toast(this, r.data.message); this.load(); }).catch((e) => toast(this, errorText(e), true));
    },
    remove(t) {
      confirmThen(this, "Delete token " + t.code + "?", t.name, () => api.myApiClient.delete("queue/" + t.id).then(() => this.load()));
    },
    slip(t) {
      printSlip(t);
    },
    printDay() {
      printList(this.day, this.tokens);
    },
    openNotify(t) {
      this.message = { open: true, token: t, kind: t.status === "called" ? "turn" : "appointment", channels: ["email"], result: null };
    },
    send() {
      const m = this.message;
      api.myApiClient
        .post("queue/" + m.token.id + "/notify", { channels: m.channels, kind: m.kind })
        .then((r) => {
          m.result = { sent: r.data.sent, links: Object.assign({}, r.data.links), errors: Object.assign({}, r.data.errors) };
          this.load();
        })
        .catch((e) => toast(this, errorText(e), true));
    },
  },
};
</script>

<style>
.queue-col {
  height: 100%;
  min-height: 260px;
}
.queue-token {
  border: 1px solid var(--gds-line);
  border-left: 4px solid #ffb300;
  border-radius: 10px;
  padding: 8px 10px;
  margin-bottom: 8px;
}
.queue-token--called,
.queue-token--serving {
  border-left-color: #1e88e5;
  background: rgba(30, 136, 229, 0.1);
}
.queue-token--done {
  border-left-color: #2e7d32;
}
.queue-token--no_show,
.queue-token--cancelled {
  border-left-color: #c62828;
  opacity: 0.8;
}
.queue-token__code {
  font-size: 22px;
  font-weight: 800;
  color: var(--gds-text);
  margin-right: 12px;
}
.queue-token__who b,
.queue-token__who small {
  display: block;
  line-height: 1.3;
}
.queue-token__who small {
  color: var(--gds-muted);
}
</style>
