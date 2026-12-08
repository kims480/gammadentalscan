<template>
  <v-dialog :value="value" max-width="560" scrollable @input="$emit('input', $event)">
    <v-card class="rounded-lg">
      <v-card-title class="subtitle-1 font-weight-bold">
        <v-icon left color="green darken-2">mdi-share-variant-outline</v-icon>
        Share result files
        <v-spacer></v-spacer>
        <v-btn icon small aria-label="Close share" @click="$emit('input', false)"><v-icon small>mdi-close</v-icon></v-btn>
      </v-card-title>
      <v-divider></v-divider>

      <v-card-text class="pt-3" style="max-height: 70vh">
        <template v-if="!result">
          <div class="caption grey--text text--darken-1">Files</div>
          <v-checkbox
            v-for="f in files"
            :key="f.id"
            v-model="picked"
            :value="f.id"
            :label="f.file_name"
            dense
            hide-details
            class="mt-1"
          ></v-checkbox>

          <div class="caption grey--text text--darken-1 mt-4">Send by</div>
          <div class="d-flex flex-wrap">
            <v-checkbox v-for="c in channelList" :key="c.id" v-model="channels" :value="c.id" dense hide-details class="mt-1 mr-5">
              <template v-slot:label>
                <v-icon small :color="c.color" class="mr-1">{{ c.icon }}</v-icon>{{ c.label }}
              </template>
            </v-checkbox>
          </div>

          <div v-if="people.length" class="mt-4">
            <v-chip-group v-model="who" column active-class="green lighten-4">
              <v-chip v-for="p in people" :key="p.label" small outlined>{{ p.label }}: {{ p.name }}</v-chip>
              <v-chip small outlined>Someone else</v-chip>
            </v-chip-group>
          </div>
          <v-text-field
            v-if="channels.indexOf('email') !== -1"
            v-model.trim="email"
            label="Email address"
            type="email"
            dense
            outlined
            hide-details
            class="mt-2"
          ></v-text-field>
          <v-text-field
            v-if="channels.indexOf('whatsapp') !== -1 || channels.indexOf('sms') !== -1"
            v-model.trim="phone"
            label="Phone number with country code"
            dense
            outlined
            hide-details
            class="mt-2"
          ></v-text-field>
          <v-textarea v-model="message" label="Message (optional)" rows="2" maxlength="500" dense outlined hide-details class="mt-2"></v-textarea>
          <div class="caption grey--text mt-2">
            The recipient gets a private link that works for {{ days }} days. {{ howText }}
          </div>
          <v-alert v-if="error" type="error" text dense class="mt-3 mb-0">{{ error }}</v-alert>
        </template>

        <template v-else>
          <v-alert v-for="c in result.sent" :key="c" type="success" text dense>Sent by {{ labelOf(c) }}.</v-alert>
          <v-alert v-for="(m, c) in result.errors" :key="'e' + c" type="warning" text dense>
            {{ labelOf(c) }} could not be sent from the server: {{ m }}
          </v-alert>
          <div v-if="Object.keys(result.links).length" class="mb-2">
            <div class="mb-2">Finish in your own app. The message is already written:</div>
            <v-btn v-for="(href, c) in result.links" :key="c" :href="href" target="_blank" rel="noopener" depressed dark :color="colorOf(c)" class="mr-2 mb-2">
              <v-icon left small>{{ iconOf(c) }}</v-icon>Open {{ labelOf(c) }}
            </v-btn>
          </div>
          <v-text-field :value="result.url" label="Private link" readonly dense outlined hide-details append-icon="mdi-content-copy" @click:append="copy"></v-text-field>
        </template>
      </v-card-text>

      <v-divider></v-divider>
      <v-card-actions>
        <v-spacer></v-spacer>
        <v-btn v-if="result" text @click="result = null">Share again</v-btn>
        <v-btn v-if="result" color="green darken-2" dark depressed @click="$emit('input', false)">Done</v-btn>
        <v-btn v-else color="green darken-2" dark depressed :loading="busy" :disabled="!picked.length || !channels.length" @click="send">
          <v-icon left small>mdi-send</v-icon>Share
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script>
import ServicesConst from "@/services/ServicesConst";
import { apiError } from "./viewModel";

const CHANNELS = [
  { id: "email", label: "Email", icon: "mdi-email-outline", color: "blue darken-2" },
  { id: "whatsapp", label: "WhatsApp", icon: "mdi-whatsapp", color: "green darken-1" },
  { id: "sms", label: "SMS", icon: "mdi-message-text-outline", color: "deep-purple" },
];

export default {
  name: "ShareDialog",
  props: {
    value: { type: Boolean, default: false },
    requestId: { type: [Number, String], required: true },
    files: { type: Array, default: () => [] },
    initial: { type: Array, default: () => [] },
  },
  data() {
    return {
      channelList: CHANNELS,
      channels: ["email"],
      picked: [],
      people: [],
      direct: {},
      who: 0,
      days: 7,
      email: "",
      phone: "",
      message: "",
      busy: false,
      error: "",
      result: null,
    };
  },
  computed: {
    howText() {
      const own = this.channels.filter((c) => !this.direct[c]).map((c) => this.labelOf(c));
      return own.length ? own.join(" and ") + " will open on this device for you to press send." : "";
    },
  },
  watch: {
    value(open) {
      if (open) this.reset();
    },
    who() {
      this.fillRecipient();
    },
  },
  methods: {
    reset() {
      this.channels = ["email"];
      this.picked = this.initial.length ? this.initial.slice() : this.files.map((f) => f.id);
      this.message = "";
      this.error = "";
      this.result = null;
      this.who = 0;
      ServicesConst.myApiClient
        .get("results/share-info", { params: { request_id: this.requestId } })
        .then((res) => {
          this.people = res.data.people || [];
          this.direct = res.data.direct || {};
          this.days = res.data.days || 7;
          this.fillRecipient();
        })
        .catch((e) => {
          this.error = apiError(e);
        });
    },
    fillRecipient() {
      const p = this.people[this.who];
      this.email = p ? p.email : "";
      this.phone = p ? p.whatsapp || p.phone : "";
    },
    find(c) {
      return CHANNELS.find((x) => x.id === c) || {};
    },
    labelOf(c) {
      return this.find(c).label;
    },
    iconOf(c) {
      return this.find(c).icon;
    },
    colorOf(c) {
      return this.find(c).color;
    },
    send() {
      this.busy = true;
      this.error = "";
      ServicesConst.myApiClient
        .post("results/share", {
          request_id: this.requestId,
          file_ids: this.picked,
          channels: this.channels,
          email: this.channels.indexOf("email") !== -1 ? this.email : null,
          phone: this.phone,
          message: this.message,
        })
        .then((res) => {
          const d = res.data;
          // PHP sends empty maps as [], keep them objects
          this.result = { url: d.url, sent: d.sent || [], links: Object.assign({}, d.links), errors: Object.assign({}, d.errors) };
        })
        .catch((e) => {
          this.error = apiError(e);
        })
        .finally(() => {
          this.busy = false;
        });
    },
    copy() {
      if (navigator.clipboard) navigator.clipboard.writeText(this.result.url);
      this.$toasted.success("Link copied", { position: "top-center" }).goAway(2000);
    },
  },
};
</script>
