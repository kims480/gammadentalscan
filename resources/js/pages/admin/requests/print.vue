<template>
  <div class="gds-page gds-print-page">
    <gds-page-header
      title="Print forms"
      subtitle="Print a blank request form, or the sheet of an existing request"
      icon="mdi-printer"
      :breadcrumbs="[{ text: 'Requests', to: { name: 'request-list' } }, { text: 'Print forms' }]"
    >
      <template #primary>
        <v-btn color="primary" depressed class="gds-btn44" :disabled="loadingReq" @click="print">
          <v-icon left>mdi-printer</v-icon>Print
        </v-btn>
      </template>
    </gds-page-header>

    <section class="gds-card gds-print-controls">
      <v-autocomplete
        v-model="selectedId"
        :items="requestItems"
        item-text="text"
        item-value="id"
        label="Fill from an existing request (optional)"
        placeholder="Leave empty for a blank form"
        outlined
        dense
        clearable
        hide-details
        :loading="loadingList"
        no-data-text="No requests found"
        prepend-inner-icon="mdi-clipboard-text-outline"
      />
      <div class="gds-caption mt-2">
        {{
          selectedId
            ? "Showing the saved sheet of the selected request."
            : "Showing a blank form that can be filled in by hand."
        }}
      </div>
    </section>

    <gds-error-state v-if="listError" :error="listError" compact @retry="loadList" />
    <gds-error-state v-if="reqError" :error="reqError" compact @retry="loadRequest" />

    <component :is="'style'">{{ sheetCss }}</component>

    <div class="gds-sheet-wrap">
      <article ref="sheet" class="gds-sheet" :class="{ 'gds-sheet--loading': loadingReq }">
        <header class="gds-sheet__head">
          <div>
            <div class="gds-sheet__brand">Gamma Dental Scan</div>
            <div class="gds-sheet__sub">Radiology request form</div>
          </div>
          <div class="gds-sheet__rq">
            <div class="gds-sheet__label">Request no.</div>
            <div class="gds-sheet__rqno">{{ req ? req.rqNum : "" }}</div>
            <div v-if="req" class="gds-sheet__date" dir="auto">{{ mainName }}</div>
            <div class="gds-sheet__label">Date</div>
            <div class="gds-sheet__date">{{ dateText }}</div>
          </div>
        </header>

        <section class="gds-sheet__sec">
          <h3>Patient and doctor</h3>
          <div class="gds-sheet__grid">
            <div class="gds-field"><span>Patient</span><b dir="auto">{{ patientName }}</b></div>
            <div class="gds-field"><span>Patient ID</span><b dir="ltr">{{ patient.code }}</b></div>
            <div class="gds-field"><span>Phone</span><b dir="ltr">{{ patientPhone }}</b></div>
            <div class="gds-field"><span>Referring doctor</span><b dir="auto">{{ doctorName }}</b></div>
            <div class="gds-field"><span>Doctor ID</span><b dir="ltr">{{ doctorCode }}</b></div>
            <div class="gds-field"><span>Email</span><b dir="ltr">{{ patientEmail }}</b></div>
          </div>
        </section>

        <section class="gds-sheet__sec">
          <h3>Purpose</h3>
          <div class="gds-sheet__opts">
            <label v-for="p in purposes" :key="p.key" class="gds-opt">
              <i class="gds-box" :class="{ on: state.purposes[p.key] }"></i>{{ p.label }}
            </label>
            <label class="gds-opt gds-opt--wide">
              <i class="gds-box" :class="{ on: state.otherEnabled }"></i>Other:
              <u>{{ state.otherPurpose }}</u>
            </label>
          </div>
        </section>

        <section class="gds-sheet__sec">
          <h3>2D imaging</h3>
          <div class="gds-sheet__opts">
            <label v-for="i in twoD" :key="i.key" class="gds-opt">
              <i class="gds-box" :class="{ on: state.twoD[i.key] }"></i>{{ i.label }}
            </label>
            <label class="gds-opt">
              <i class="gds-box" :class="{ on: state.twoD.TMJright || state.twoD.TMJboth }"></i>TMJ right
            </label>
            <label class="gds-opt">
              <i class="gds-box" :class="{ on: state.twoD.TMJleft || state.twoD.TMJboth }"></i>TMJ left
            </label>
          </div>
        </section>

        <section class="gds-sheet__sec">
          <h3>3D imaging (CBCT) - select teeth</h3>
          <dental-chart :value="state.threeD" class="gds-teeth" />
        </section>

        <section class="gds-sheet__sec gds-sheet__cols">
          <div>
            <h3>Photography</h3>
            <label v-for="i in photography" :key="i.key" class="gds-opt gds-opt--block">
              <i class="gds-box" :class="{ on: state.photography[i.key] }"></i>{{ i.label }}
            </label>
          </div>
          <div>
            <h3>3D printing</h3>
            <label v-for="i in printing" :key="i.key" class="gds-opt gds-opt--block">
              <i class="gds-box" :class="{ on: state.printing[i.key] }"></i>{{ i.label }}
            </label>
            <h3 class="gds-mt">Delivery</h3>
            <label v-for="i in delivery" :key="i.key" class="gds-opt gds-opt--block">
              <i class="gds-box" :class="{ on: state.delivery[i.key] }"></i>{{ i.label }}
            </label>
          </div>
        </section>

        <section class="gds-sheet__sec">
          <h3>Notes</h3>
          <div v-if="notes.length">
            <p v-for="n in notes" :key="n.id" class="gds-note" dir="auto">{{ n.body }}</p>
          </div>
          <div v-else class="gds-lines"><i></i><i></i><i></i></div>
        </section>

        <footer class="gds-sheet__foot">
          <div class="gds-sign"><span>Doctor signature</span></div>
          <div class="gds-sign"><span>Received by (Gamma Dental Scan)</span></div>
        </footer>
      </article>
    </div>
  </div>
</template>

<script>
import { patientName, patientOtherName } from "@/utils/people";
import DentalChart from "@/components/requests/DentalChart.vue";
import {
  PURPOSES,
  TWO_D,
  PHOTOGRAPHY,
  PRINTING,
  DELIVERY,
  QUADRANTS,
  toothKey,
  buildState,
  formatDateTime,
} from "@/components/requests/view/viewModel";

const SHEET_CSS = `
.gds-sheet-wrap{display:flex;justify-content:center}
.gds-sheet{box-sizing:border-box;width:100%;max-width:210mm;background:#fff;color:#1b1b1b;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.45;padding:12mm 12mm 10mm;border-radius:6px;box-shadow:0 2px 14px rgba(0,0,0,.14)}
.gds-sheet *{box-sizing:border-box}
.gds-sheet--loading{opacity:.5}
.gds-sheet__head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;border-bottom:3px solid #138012;padding-bottom:10px;margin-bottom:6px}
.gds-sheet__brand{font-size:22px;font-weight:700;color:#138012}
.gds-sheet__sub{color:#555}
.gds-sheet__rq{text-align:end;min-width:120px}
.gds-sheet__label{font-size:10px;text-transform:uppercase;letter-spacing:.06em;color:#777}
.gds-sheet__rqno{font-size:18px;font-weight:700;min-height:24px}
.gds-sheet__date{font-weight:600;min-height:20px}
.gds-sheet__sec{margin-top:10px;break-inside:avoid;page-break-inside:avoid}
.gds-sheet__sec h3{font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:#138012;margin:0 0 6px;padding-bottom:3px;border-bottom:1px solid #c8e6c9}
.gds-sheet__grid{display:grid;grid-template-columns:1fr 1fr;gap:6px 18px}
.gds-field{display:flex;flex-direction:column;border-bottom:1px solid #999;min-height:34px}
.gds-field span{font-size:10px;text-transform:uppercase;color:#777}
.gds-field b{font-weight:600;overflow-wrap:anywhere;min-height:16px}
.gds-sheet__opts{display:grid;grid-template-columns:repeat(3,1fr);gap:6px 12px}
.gds-opt{display:flex;align-items:center;gap:7px}
.gds-opt--wide{grid-column:1/-1}
.gds-opt--block{margin-bottom:6px}
.gds-opt u{flex:1;min-height:16px;text-decoration:none;border-bottom:1px solid #999}
.gds-box{flex:0 0 14px;width:14px;height:14px;border:1.5px solid #333;border-radius:3px;position:relative;display:inline-block}
.gds-box.on{background:#138012;border-color:#138012}
.gds-box.on::after{content:"";position:absolute;left:3px;top:0;width:4px;height:8px;border:solid #fff;border-width:0 2px 2px 0;transform:rotate(45deg)}
.gds-teeth{border:1px solid #bbb;border-radius:6px;padding:8px;break-inside:avoid}
.gds-teeth__row{display:flex}
.gds-teeth__row:first-child{border-bottom:1px solid #bbb;padding-bottom:6px;margin-bottom:6px}
.gds-teeth__quad{flex:1;display:flex;justify-content:center;gap:3px}
.gds-teeth__quad:first-child{border-inline-end:1px solid #bbb}
.gds-tooth{width:26px;height:26px;border:1.5px solid #555;border-radius:50%;font-size:10px;display:flex;align-items:center;justify-content:center}
.gds-tooth.on{background:#138012;border-color:#138012;color:#fff;font-weight:700}
.gds-sheet__cols{display:grid;grid-template-columns:1fr 1fr;gap:18px}
.gds-mt{margin-top:12px!important}
.gds-note{white-space:pre-wrap;overflow-wrap:anywhere;margin:0 0 6px}
.gds-lines i{display:block;height:26px;border-bottom:1px solid #999}
.gds-sheet__foot{display:grid;grid-template-columns:1fr 1fr;gap:30px;margin-top:26px}
.gds-sign{border-top:1px solid #333;padding-top:4px;text-align:center;font-size:11px;color:#555}
@media (max-width:600px){.gds-sheet{padding:14px}.gds-sheet__grid,.gds-sheet__cols,.gds-sheet__foot{grid-template-columns:1fr}.gds-sheet__opts{grid-template-columns:1fr 1fr}.gds-tooth{width:22px;height:22px;font-size:9px}}
`;

export default {
  components: { DentalChart },
  name: "RequestPrintForms",
  head() {
    return { title: "Print forms" };
  },
  data() {
    return {
      sheetCss: SHEET_CSS,
      selectedId: null,
      list: [],
      loadingList: false,
      listError: null,
      req: null,
      loadingReq: false,
      reqError: null,
      purposes: PURPOSES,
      twoD: TWO_D,
      photography: PHOTOGRAPHY,
      printing: PRINTING,
      delivery: DELIVERY,
      toothKey,
    };
  },
  computed: {
    requestItems() {
      return this.list.map((r) => ({
        id: r.id,
        text: (r.rqNum || "#" + r.id) + " - " + ((r.patient && r.patient.name) || "no patient"),
      }));
    },
    state() {
      return buildState(this.req || {});
    },
    toothRows() {
      const q = (c) => QUADRANTS.find((x) => x.code === c);
      return [
        { id: "u", quads: [q("UR"), q("UL")] },
        { id: "l", quads: [q("LR"), q("LL")] },
      ];
    },
    patient() {
      return (this.req && this.req.patient_details) || {};
    },
    patientName() {
      if (!this.req) return "";
      return [this.mainName, patientOtherName(this.patient)].filter(Boolean).join(" / ");
    },
    mainName() {
      return this.req ? patientName(this.req.patient_details || this.req.patient) : "";
    },
    doctorCode() {
      return ((this.req && this.req.doctor_details) || {}).code || "";
    },
    notes() {
      return (this.req && this.req.notes) || [];
    },
    patientPhone() {
      return this.patient.phone || this.patient.telephone || "";
    },
    patientEmail() {
      return this.patient.email || "";
    },
    doctorName() {
      if (!this.req) return "";
      const d = this.req.doctor_details || {};
      return d.name || (this.req.doctor && this.req.doctor.name) || "";
    },
    dateText() {
      return this.req ? formatDateTime(this.req.created_at) : "";
    },
  },
  watch: {
    selectedId() {
      this.loadRequest();
    },
  },
  created() {
    const q = this.$route.query || {};
    if (q.id) this.selectedId = Number(q.id) || null;
    this.loadList();
  },
  methods: {
    loadList() {
      this.loadingList = true;
      this.listError = null;
      this.$store
        .dispatch("scanRequest/getRequestsList")
        .then((res) => {
          this.list = (res && res.requests) || [];
        })
        .catch((err) => {
          this.listError = err;
        })
        .then(() => {
          this.loadingList = false;
        });
    },
    loadRequest() {
      this.reqError = null;
      if (!this.selectedId) {
        this.req = null;
        return Promise.resolve();
      }
      this.loadingReq = true;
      const id = this.selectedId;
      return this.$store
        .dispatch("scanRequest/getRequestsListById", id)
        .then((res) => {
          if (id !== this.selectedId) return;
          const item = res && res.data && res.data[0];
          if (!item) throw new Error("Request not found");
          this.req = item;
        })
        .catch((err) => {
          if (id !== this.selectedId) return;
          this.req = null;
          this.reqError = err;
        })
        .then(() => {
          this.loadingReq = false;
        });
    },
    // prints the sheet alone (in a hidden frame) so the app shell never ends up on paper
    print() {
      const sheet = this.$refs.sheet;
      if (!sheet) return;
      const frame = document.createElement("iframe");
      frame.setAttribute("aria-hidden", "true");
      frame.style.cssText = "position:fixed;inset-inline-end:0;bottom:0;width:0;height:0;border:0";
      document.body.appendChild(frame);
      const doc = frame.contentWindow.document;
      doc.open();
      doc.write(
        '<!doctype html><html dir="' +
          (this.$vuetify.rtl ? "rtl" : "ltr") +
          '"><head><meta charset="utf-8"><title>' +
          (this.req ? this.req.rqNum + " - " + this.mainName.replace(/[<>&]/g, "") : "Request form") +
          "</title><style>@page{size:A4;margin:0}body{margin:0}" +
          SHEET_CSS +
          ".gds-sheet{box-shadow:none;border-radius:0;max-width:none;width:210mm;min-height:297mm}" +
          "</style></head><body>" +
          sheet.outerHTML +
          "</body></html>"
      );
      doc.close();
      const done = () => setTimeout(() => frame.parentNode && frame.parentNode.removeChild(frame), 1500);
      setTimeout(() => {
        try {
          frame.contentWindow.focus();
          frame.contentWindow.print();
        } catch (e) {
          this.$gds.toast("Could not open the print dialog.", "error");
        }
        done();
      }, 250);
    },
  },
};
</script>

<style lang="scss" scoped>
.gds-btn44 {
  min-height: 44px;
}
.gds-print-controls {
  padding: 16px;
  margin-block-end: 16px;
}
.gds-sheet-wrap {
  overflow-x: hidden;
}
</style>
