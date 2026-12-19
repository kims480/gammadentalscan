<template>
  <div class="upl-dest">
    <div v-if="!dest.loaded && !dest.error" class="caption grey--text mb-2">
      <v-progress-circular indeterminate size="14" width="2" class="mr-1"></v-progress-circular> Checking where files can be saved...
    </div>

    <template v-if="dest.loaded">
      <v-select
        v-model="dest.saveMany"
        :items="saveItems"
        item-text="label"
        item-value="value"
        :label="dest.clinic ? 'Save to' : 'Send to (tick one or more)'"
        multiple
        chips
        small-chips
        deletable-chips
        dense
        outlined
        hide-details="auto"
        :disabled="disabled || saveItems.length < 2"
        :hint="saveHint"
        persistent-hint
        class="mb-3"
        prepend-inner-icon="mdi-folder-upload-outline"
        data-test="save-to"
        @change="picked"
      >
        <template v-slot:selection="{ item }">
          <v-chip small label class="ma-1" :color="avail(item.value).ok ? 'green lighten-5' : 'orange lighten-5'">
            <v-icon small left :color="icon(item.value).color">{{ icon(item.value).icon }}</v-icon>{{ item.label }}
            <span v-if="!avail(item.value).ok" class="ml-1 caption orange--text text--darken-3">({{ avail(item.value).text }})</span>
          </v-chip>
        </template>
        <template v-slot:item="{ item, attrs, on }">
          <v-list-item v-bind="attrs" v-on="on">
            <v-list-item-action class="mr-2"><v-checkbox :input-value="attrs['aria-selected'] === 'true'" dense hide-details readonly></v-checkbox></v-list-item-action>
            <v-list-item-icon class="mr-3 my-2"><v-icon :color="icon(item.value).color">{{ icon(item.value).icon }}</v-icon></v-list-item-icon>
            <v-list-item-content>
              <v-list-item-title>{{ item.label }}</v-list-item-title>
              <v-list-item-subtitle class="text-wrap">{{ item.hint }}</v-list-item-subtitle>
            </v-list-item-content>
            <v-list-item-action>
              <v-chip x-small label :color="avail(item.value).ok ? 'green' : 'orange'" text-color="white">{{ avail(item.value).text }}</v-chip>
            </v-list-item-action>
          </v-list-item>
        </template>
      </v-select>

      <v-select
        v-if="dest.clinic"
        v-model="dest.copyTo"
        :items="copyItems"
        item-text="label"
        item-value="value"
        label="Then copy to the cloud when the internet is back"
        dense
        outlined
        hide-details="auto"
        :disabled="disabled"
        :hint="copyHint"
        persistent-hint
        class="mb-3"
        prepend-inner-icon="mdi-cloud-upload-outline"
        data-test="copy-to"
        @change="remember"
      >
        <template v-slot:selection="{ item }">
          <v-icon small left :color="icon(item.value).color">{{ icon(item.value).icon }}</v-icon>{{ item.label }}
        </template>
        <template v-slot:item="{ item }">
          <v-list-item-icon class="mr-3 my-2"><v-icon :color="icon(item.value).color">{{ icon(item.value).icon }}</v-icon></v-list-item-icon>
          <v-list-item-content>
            <v-list-item-title>{{ item.label }}</v-list-item-title>
            <v-list-item-subtitle v-if="item.hint" class="text-wrap">{{ item.hint }}</v-list-item-subtitle>
          </v-list-item-content>
        </template>
      </v-select>
    </template>

    <v-alert v-if="note" :type="note.type" text dense border="left" class="mb-3 caption" data-test="net-note">{{ note.text }}</v-alert>
    <v-alert v-if="dest.error && dest.error !== 'offline'" type="warning" text dense class="mb-3 caption">
      {{ dest.error }}
      <v-btn x-small text color="primary" @click="reload">Try again</v-btn>
    </v-alert>
  </div>
</template>

<script>
import { dest, DESTINATIONS, loadDestinations, availability, syncPrimary } from "@/services/uploads";
import ServicesConst from "@/services/ServicesConst";

// "Save to" (where the browser sends the file) and, on a branch PC, "Then copy to the cloud" (where the clinic server
// sends a copy later). The offline notes are honest: a page opened from the online address cannot reach the branch PC.
export default {
  name: "UploadDestinations",
  props: { disabled: { type: Boolean, default: false } },
  data() {
    return { dest };
  },
  computed: {
    saveItems() {
      // an offline destination can still be ticked: its upload waits and starts by itself when it can be reached
      return this.dest.saveOptions;
    },
    copyItems() {
      return this.dest.copyOptions.map((o) => ({ ...o, hint: o.hint && o.verified === false ? o.hint + " (not confirmed: the online server could not be asked)" : o.hint }));
    },
    // what will happen to the files, in plain words
    saveHint() {
      const many = this.dest.saveMany;
      if (!many.length) return "Tick at least one place to send the files to.";
      const label = (v) => (this.dest.saveOptions.find((o) => o.value === v) || {}).label || v;
      const now = many.filter((v) => this.avail(v).ok).map(label);
      const later = many.filter((v) => !this.avail(v).ok).map(label);
      if (!this.dest.clinic && many.length === 1 && !later.length) {
        const o = this.dest.saveOptions.find((x) => x.value === many[0]);
        return o ? o.hint : "";
      }
      const parts = [];
      if (now.length) parts.push("Sent now to: " + now.join(", ") + ".");
      if (later.length) parts.push("Waiting for: " + later.join(", ") + ". Each starts by itself, and you get a message, when it can be reached (keep this page open).");
      if (!now.length) parts.push("Nothing can be reached right now.");
      return parts.join(" ");
    },
    copyHint() {
      if (this.dest.copyTo === "none") return "The file stays on this clinic PC only. You can still send it later from the Upload monitor.";
      return "Saved here first. The copy is sent automatically, and retried if the internet is down.";
    },
    note() {
      if (!this.dest.online || this.dest.error === "offline") {
        return this.dest.clinic
          ? { type: "info", text: "You are offline. Files are still saved on the clinic file server. The copy to the cloud waits and is sent automatically when the internet is back." }
          : { type: "warning", text: "You are offline. Open this system from the branch PC address to save files on the clinic file server, then they are copied online automatically." };
      }
      if (this.dest.clinic && !this.dest.cloudReachable && this.dest.copyTo !== "none") {
        return { type: "info", text: "The online server cannot be reached right now. The file is saved here and the cloud copy waits for the internet." };
      }
      return null;
    },
  },
  created() {
    loadDestinations();
  },
  methods: {
    icon(v) {
      return DESTINATIONS[v] || { icon: "mdi-cloud", color: "grey" };
    },
    reload() {
      loadDestinations(true);
    },
    avail(v) {
      return availability(v);
    },
    // the person chose by hand: keep that choice from now on, whatever the connection does
    picked() {
      this.dest.manual = true;
      syncPrimary();
    },
    // remember the choice as the default for next time (managers only; the box is a manager tool anyway)
    remember(v) {
      this.dest.copyTouched = true;
      ServicesConst.myApiClient.put("clinic-files/default", { target: v }, { localLoading: true, silent: true }).catch(() => {});
    },
  },
};
</script>
