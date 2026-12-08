<template>
  <ol class="gdv-stepper" :aria-label="'Request progress: ' + currentLabel">
    <li
      v-for="(s, i) in steps"
      :key="s.id"
      class="gdv-step"
      :class="['is-' + s.state, { 'is-last': i === steps.length - 1 }]"
      :style="{ '--c': s.color }"
    >
      <span class="gdv-step__dot">
        <v-icon v-if="s.state === 'done'" small color="white">mdi-check</v-icon>
        <v-icon v-else-if="s.state === 'current' || s.state === 'terminal'" small color="white">{{ s.icon }}</v-icon>
        <span v-else class="gdv-step__n">{{ i + 1 }}</span>
      </span>
      <span class="gdv-step__body">
        <span class="gdv-step__title">{{ s.label }}</span>
        <span class="gdv-step__when" v-if="s.at">{{ s.at }}</span>
        <span class="gdv-step__by" v-if="s.by">{{ s.by }}</span>
      </span>
    </li>
  </ol>
</template>

<script>
import { FLOW, statusMeta, formatDateTime } from "./viewModel";

export default {
  name: "StatusStepper",
  props: {
    status: { type: Object, default: null },
    history: { type: Array, default: () => [] },
  },
  computed: {
    currentId() {
      return this.status ? Number(this.status.id) : 0;
    },
    currentLabel() {
      return statusMeta(this.currentId).label;
    },
    terminal() {
      return this.currentId === 9 || this.currentId === 10;
    },
    steps() {
      const cur = this.currentId;
      const byId = {};
      (this.history || []).forEach((h) => {
        byId[h.id] = h;
      });
      const out = FLOW.map((id) => {
        const m = statusMeta(id);
        let state = "todo";
        if (this.terminal) state = byId[id] ? "done" : "todo";
        else if (id < cur) state = "done";
        else if (id === cur) state = cur === 5 ? "done" : "current";
        const h = byId[id];
        return {
          id,
          label: m.label,
          icon: m.icon,
          color: state === "todo" ? "#b0bec5" : m.color,
          state,
          at: h && state !== "todo" ? formatDateTime(h.at) : "",
          by: h && state !== "todo" ? h.by : "",
        };
      });
      if (this.terminal) {
        const m = statusMeta(cur);
        const h = byId[cur];
        out.push({
          id: cur,
          label: m.label,
          icon: m.icon,
          color: m.color,
          state: "terminal",
          at: h ? formatDateTime(h.at) : "",
          by: h ? h.by : "",
        });
      }
      return out;
    },
  },
};
</script>

<style>
.gdv-stepper {
  display: flex;
  list-style: none;
  margin: 0;
  padding: 0;
  width: 100%;
}
.gdv-step {
  flex: 1 1 0;
  min-width: 0;
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  padding: 0 2px;
}
.gdv-step::before {
  content: "";
  position: absolute;
  top: 15px;
  inset-inline-start: -50%;
  width: 100%;
  height: 3px;
  background: #cfd8dc;
  z-index: 0;
}
.gdv-step:first-child::before {
  display: none;
}
.gdv-step.is-done::before,
.gdv-step.is-current::before,
.gdv-step.is-terminal::before {
  background: var(--c);
}
.gdv-step__dot {
  position: relative;
  z-index: 1;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--c);
  color: #fff;
  font-size: 13px;
  font-weight: 600;
  border: 3px solid #fff;
  box-shadow: 0 0 0 1px var(--c);
}
.gdv-step.is-todo .gdv-step__dot {
  background: var(--gds-surface);
  color: #90a4ae;
  box-shadow: 0 0 0 1px #cfd8dc;
}
.gdv-step.is-current .gdv-step__dot {
  box-shadow: 0 0 0 4px var(--gds-line), 0 0 0 1px var(--c);
}
.gdv-step__body {
  display: flex;
  flex-direction: column;
  align-items: center;
  margin-top: 6px;
  min-width: 0;
  max-width: 100%;
}
.gdv-step__title {
  font-size: 12px;
  font-weight: 600;
  color: #37474f;
}
.gdv-step.is-todo .gdv-step__title {
  color: #90a4ae;
  font-weight: 500;
}
.gdv-step__when,
.gdv-step__by {
  font-size: 10.5px;
  color: #78909c;
  line-height: 1.25;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
@media (max-width: 599px) {
  .gdv-step__when {
    white-space: normal;
    word-break: break-word;
  }
  .gdv-step__by {
    display: none;
  }
  .gdv-step__title {
    font-size: 11px;
  }
}
</style>
