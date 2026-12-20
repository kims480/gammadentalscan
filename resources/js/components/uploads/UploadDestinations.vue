<template>
  <div class="upl-dest">
    <div v-if="!dest.loaded && !dest.error" class="caption grey--text mb-2">
      <v-progress-circular indeterminate size="14" width="2" class="mr-1"></v-progress-circular> Checking where files can be saved...
    </div>

    <template v-if="dest.loaded">
      <div class="upl-dest__label">
        <v-icon small class="mr-1">mdi-folder-upload-outline</v-icon>{{ dest.clinic ? "Save to" : "Send to" }}
        <span v-if="!dest.clinic && saveItems.length > 1" class="grey--text">(tap one or more)</span>
      </div>
      <div class="upl-tiles" role="group" aria-label="Where to send the files" data-test="save-to">
        <button
          v-for="o in saveItems"
          :key="o.value"
          type="button"
          role="checkbox"
          class="upl-tile"
          :class="{ 'is-on': isOn(o.value), 'is-off': !avail(o.value).ok }"
          :style="{ '--c': hex(o.value) }"
          :aria-checked="isOn(o.value) ? 'true' : 'false'"
          :disabled="disabled || saveItems.length < 2"
          :data-test="'dest-' + o.value"
          @click="toggle(o.value)"
        >
          <span class="upl-tile__check"><v-icon x-small color="white">mdi-check</v-icon></span>
          <span class="upl-tile__ico"><v-icon :color="hex(o.value)">{{ icon(o.value).icon }}</v-icon></span>
          <span class="upl-tile__name">{{ o.label }}</span>
          <span class="upl-tile__state"><i class="upl-dot"></i>{{ avail(o.value).text }}</span>
        </button>
      </div>
      <div class="upl-dest__hint">{{ saveHint }}</div>

      <template v-if="dest.clinic">
        <div class="upl-dest__label mt-3">
          <v-icon small class="mr-1">mdi-cloud-upload-outline</v-icon>Then copy to the cloud when the internet is back
        </div>
        <div class="upl-tiles" role="radiogroup" aria-label="Copy to the cloud" data-test="copy-to">
          <button
            v-for="o in copyItems"
            :key="o.value"
            type="button"
            role="radio"
            class="upl-tile"
            :class="{ 'is-on': dest.copyTo === o.value }"
            :style="{ '--c': hex(o.value) }"
            :aria-checked="dest.copyTo === o.value ? 'true' : 'false'"
            :disabled="disabled"
            :data-test="'copy-' + o.value"
            @click="pickCopy(o.value)"
          >
            <span class="upl-tile__check"><v-icon x-small color="white">mdi-check</v-icon></span>
            <span class="upl-tile__ico"><v-icon :color="hex(o.value)">{{ icon(o.value).icon }}</v-icon></span>
            <span class="upl-tile__name">{{ o.label }}</span>
          </button>
        </div>
        <div class="upl-dest__hint">{{ copyHint }}</div>
      </template>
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

const HEX = { clinic: "#00796B", gdrive: "#2E7D32", s3: "#E65100", server: "#1565C0", onprem: "#00695C", cloud: "#455A64", none: "#757575" };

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
      if (!many.length) return "Tap at least one place to send the files to.";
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
    // one fixed colour per destination, so a place always looks the same wherever it appears
    hex(v) {
      return HEX[v] || "#607D8B";
    },
    isOn(v) {
      return this.dest.saveMany.indexOf(v) !== -1;
    },
    toggle(v) {
      const on = this.isOn(v);
      this.dest.saveMany = on ? this.dest.saveMany.filter((x) => x !== v) : this.dest.saveMany.concat([v]);
      this.picked();
    },
    pickCopy(v) {
      this.dest.copyTo = v;
      this.remember(v);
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

<style scoped>
.upl-dest__label { font-size: 13px; font-weight: 600; margin-bottom: 6px; display: flex; align-items: center; flex-wrap: wrap; gap: 4px; }
.upl-dest__hint { font-size: 12px; color: rgba(0, 0, 0, 0.6); margin: 6px 0 4px; line-height: 1.4; }
.upl-tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(132px, 1fr)); gap: 8px; }
.upl-tile {
  position: relative; display: flex; flex-direction: column; align-items: center; gap: 4px; text-align: center;
  padding: 12px 8px 10px; border-radius: 12px; cursor: pointer; font: inherit; color: inherit;
  background: #fff; border: 2px solid rgba(0, 0, 0, 0.12); transition: border-color 0.15s, background 0.15s, box-shadow 0.15s;
}
.upl-tile:hover:not(:disabled) { border-color: var(--c); }
.upl-tile:focus-visible { outline: 3px solid var(--c); outline-offset: 2px; }
.upl-tile:disabled { cursor: default; }
.upl-tile.is-on { border-color: var(--c); background: #f3f8f5; box-shadow: 0 1px 6px rgba(0, 0, 0, 0.18); background: color-mix(in srgb, var(--c) 9%, #fff); box-shadow: 0 1px 6px color-mix(in srgb, var(--c) 28%, transparent); }
.upl-tile__ico { width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #eef2f1; background: color-mix(in srgb, var(--c) 12%, #fff); }
.upl-tile.is-on .upl-tile__ico { background: #e3ece8; background: color-mix(in srgb, var(--c) 20%, #fff); }
.upl-tile__name { font-size: 13px; font-weight: 600; line-height: 1.2; }
.upl-tile__state { font-size: 11px; display: flex; align-items: center; gap: 4px; color: #2e7d32; }
.upl-tile.is-off .upl-tile__state { color: #e65100; }
.upl-dot { width: 8px; height: 8px; border-radius: 50%; background: currentColor; display: inline-block; }
.upl-tile__check { position: absolute; top: 6px; right: 6px; width: 18px; height: 18px; border-radius: 50%; background: var(--c); display: none; align-items: center; justify-content: center; }
.upl-tile.is-on .upl-tile__check { display: flex; }
@media (max-width: 480px) { .upl-tiles { grid-template-columns: repeat(2, 1fr); } }
</style>
