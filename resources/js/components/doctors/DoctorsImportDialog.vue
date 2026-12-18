<template>
  <v-dialog :value="value" @input="$emit('input', $event)" max-width="900px" persistent scrollable>
    <v-card>
      <v-card-title>
        <span class="headline">Import doctors from Excel</span>
        <v-spacer></v-spacer>
        <v-btn small text color="primary" @click="template">
          <v-icon left small>mdi-download</v-icon>Download template
        </v-btn>
      </v-card-title>

      <v-card-text>
        <v-alert type="info" text dense>
          Doctors already in the system (same phone, email or name) are <strong>never overwritten</strong>:
          only their empty fields are filled in. Everything else is added as a new doctor without a login.
        </v-alert>

        <v-file-input
          v-model="file"
          label="Excel or CSV file (.xlsx, .xls, .csv)"
          accept=".xlsx,.xls,.csv"
          prepend-icon="mdi-file-excel"
          show-size
          :disabled="busy"
          @change="onFile"
        ></v-file-input>

        <v-alert v-if="error" type="error" text dense>{{ error }}</v-alert>

        <template v-if="headers.length">
          <div class="subtitle-1 font-weight-medium mb-2">
            1. Check the columns
            <span class="grey--text text--darken-1 body-2">
              ({{ rows.length }} rows in sheet "{{ sheet }}")
            </span>
          </div>
          <v-simple-table dense class="mb-4">
            <thead>
              <tr>
                <th>Column in your file</th>
                <th>Example</th>
                <th style="width: 240px">Import as</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="h in headers" :key="h">
                <td>{{ h }}</td>
                <td class="grey--text text--darken-1">{{ example(h) }}</td>
                <td>
                  <v-select
                    v-model="map[h]"
                    :items="fieldItems"
                    dense
                    hide-details
                    :disabled="busy"
                    @change="invalidate"
                  ></v-select>
                </td>
              </tr>
            </tbody>
          </v-simple-table>
          <v-alert v-if="!hasName" type="warning" text dense>
            Choose which column holds the doctor's <strong>Name</strong>.
          </v-alert>
        </template>

        <template v-if="report">
          <div class="subtitle-1 font-weight-medium mb-2">
            {{ report.dry_run ? "2. Preview (nothing saved yet)" : "Done" }}
          </div>
          <div class="d-flex flex-wrap mb-2">
            <v-chip class="mr-2 mb-1" color="green" dark>{{ report.created }} new</v-chip>
            <v-chip class="mr-2 mb-1" color="blue" dark>{{ report.updated }} existing, filled blanks</v-chip>
            <v-chip class="mr-2 mb-1">{{ report.unchanged }} existing, nothing to add</v-chip>
            <v-chip class="mb-1" :color="report.skipped ? 'orange' : ''" :dark="!!report.skipped"
              >{{ report.skipped }} skipped</v-chip
            >
          </div>
          <v-simple-table v-if="problemRows.length" dense>
            <thead>
              <tr>
                <th>Row</th>
                <th>Problem</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="e in problemRows" :key="e.row">
                <td>{{ e.row }}</td>
                <td>{{ e.message }}</td>
              </tr>
            </tbody>
          </v-simple-table>
        </template>
      </v-card-text>

      <v-card-actions>
        <v-spacer></v-spacer>
        <v-btn text :disabled="busy" @click="close">{{ imported ? "Close" : "Cancel" }}</v-btn>
        <v-btn
          v-if="!imported"
          outlined
          color="primary"
          :disabled="!canRun"
          :loading="busy && step === 'check'"
          @click="run(true)"
          >Check</v-btn
        >
        <v-btn
          v-if="!imported"
          color="success"
          :disabled="!canRun || !checked"
          :loading="busy && step === 'import'"
          @click="run(false)"
          >Import {{ checked ? report.created + report.updated : "" }} doctors</v-btn
        >
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script>
import DoctorServices from "@/services/DoctorServices";
import { FIELDS, readFile, autoMap, toRows, downloadTemplate } from "@/utils/doctorsExcel";

const CHUNK = 500;

// kept separate from data(): the app's global mixins wrap data() and need a component instance
const initialState = () => ({
  file: null,
  headers: [],
  rows: [],
  sheet: "",
  map: {},
  report: null,
  checked: false,
  imported: false,
  busy: false,
  step: "",
  error: ""
});

export default {
  name: "DoctorsImportDialog",
  props: { value: { type: Boolean, default: false } },
  data: () => initialState(),
  computed: {
    fieldItems() {
      return [{ text: "— Do not import —", value: "" }].concat(FIELDS.map(f => ({ text: f.label, value: f.key })));
    },
    hasName() {
      return Object.values(this.map).includes("name");
    },
    canRun() {
      return this.headers.length && this.hasName && !this.busy;
    },
    problemRows() {
      return (this.report && this.report.errors) || [];
    }
  },
  watch: {
    value(open) {
      if (open) this.reset();
    }
  },
  methods: {
    reset() {
      Object.assign(this.$data, initialState());
    },
    close() {
      if (this.imported) this.$emit("imported");
      this.$emit("input", false);
    },
    template() {
      downloadTemplate();
    },
    example(h) {
      const r = this.rows.find(x => String(x[h] || "").trim() !== "");
      return r ? String(r[h]).slice(0, 40) : "";
    },
    invalidate() {
      this.checked = false;
      this.report = null;
    },
    async onFile(f) {
      this.invalidate();
      this.headers = [];
      this.rows = [];
      this.error = "";
      if (!f) return;
      this.busy = true;
      try {
        const data = await readFile(f);
        if (!data.rows.length) {
          this.error = "The file has no rows.";
          return;
        }
        this.headers = data.headers;
        this.rows = data.rows;
        this.sheet = data.sheet;
        this.map = autoMap(data.headers);
      } catch (e) {
        this.error = "Could not read this file. Is it a valid Excel or CSV file?";
      } finally {
        this.busy = false;
      }
    },
    // the server takes at most 2000 rows per call; send in chunks and add the reports up
    async run(dry) {
      this.busy = true;
      this.step = dry ? "check" : "import";
      this.error = "";
      const rows = toRows(this.rows, this.map);
      const total = { created: 0, updated: 0, unchanged: 0, skipped: 0, errors: [], dry_run: dry };
      try {
        for (let i = 0; i < rows.length; i += CHUNK) {
          const res = await DoctorServices.importDoctors(rows.slice(i, i + CHUNK), dry);
          const r = res.data;
          ["created", "updated", "unchanged", "skipped"].forEach(k => (total[k] += r[k]));
          r.errors.forEach(e => total.errors.push({ row: e.row + i, message: e.message }));
        }
        this.report = total;
        this.checked = dry;
        this.imported = !dry;
        if (!dry) this.$toasted && this.$toasted.success("Doctors imported").goAway(2500);
      } catch (err) {
        const s = err.response && err.response.status;
        this.error =
          s === 403
            ? "You are not allowed to import doctors."
            : "The import failed" + (dry ? "" : " part-way. Run Check again to see what is already in") + ".";
      } finally {
        this.busy = false;
        this.step = "";
      }
    }
  }
};
</script>

<style scoped>
/* the theme paints table headers with a dark green gradient */
th {
  color: #fff !important;
}
</style>
