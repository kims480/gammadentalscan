<template>
  <div class="d3d">
    <div ref="box" class="d3d__chart">
      <svg v-if="w > 0 && h > 0" :width="w" :height="h" role="img" :aria-label="'Total ' + total">
        <path v-for="(s, i) in innerWalls" :key="'i' + i" :d="s.d" :fill="s.color" style="filter: brightness(0.62)" />
        <path v-for="(s, i) in outerWalls" :key="'o' + i" :d="s.d" :fill="s.color" style="filter: brightness(0.74)" />
        <path v-for="(s, i) in tops" :key="'t' + i" :d="s.d" :fill="s.color" stroke="#fff" stroke-width="1">
          <title>{{ s.label }}: {{ s.value }}</title>
        </path>
        <text :x="cx" :y="cy + 2" text-anchor="middle" class="d3d__total">{{ total }}</text>
        <text :x="cx" :y="cy + 16" text-anchor="middle" class="d3d__caption">total</text>
      </svg>
    </div>
    <ul class="d3d__legend">
      <li v-for="s in items" :key="s.label" :class="{ 'is-zero': !s.value }">
        <component :is="s.to ? 'router-link' : 'span'" :to="s.to" class="d3d__item">
          <i :style="{ background: s.color }"></i>
          <span class="d3d__name">{{ s.label }}</span>
          <b>{{ s.value }}</b>
        </component>
      </li>
    </ul>
  </div>
</template>

<script>
import autoSize from "./autoSize";

const TAU = Math.PI * 2;

/** Tilted, extruded donut: items = [{ label, value, color, to? }]. */
export default {
  name: "Donut3D",
  mixins: [autoSize],
  props: { items: { type: Array, default: () => [] } },
  computed: {
    total() {
      return this.items.reduce((a, i) => a + (i.value || 0), 0);
    },
    depth() {
      return Math.max(8, Math.min(22, this.h * 0.11));
    },
    rx() {
      return Math.max(20, Math.min(this.w / 2 - 6, (this.h - this.depth - 8) / 2 / 0.64));
    },
    ry() {
      return this.rx * 0.64;
    },
    cx() {
      return this.w / 2;
    },
    cy() {
      return (this.h - this.depth) / 2;
    },
    // slices cut at 0, 180 and 360 degrees, so each piece is wholly on the front or the back
    slices() {
      let from = -Math.PI / 2;
      const out = [];
      const list = this.total ? this.items.filter((i) => i.value) : [{ label: "No data", value: 1, color: "#dfe7e2" }];
      const sum = list.reduce((a, i) => a + i.value, 0);
      list.forEach((i) => {
        const to = from + (i.value / sum) * TAU;
        let a = from;
        [0, Math.PI, TAU].forEach((cut) => {
          if (cut > a && cut < to) {
            out.push({ ...i, a, b: cut });
            a = cut;
          }
        });
        out.push({ ...i, a, b: to });
        from = to;
      });
      return out;
    },
    tops() {
      return this.slices.map((s) => ({ ...s, d: this.ring(s.a, s.b) }));
    },
    // the front of the outer side (0..180 degrees) is visible ...
    outerWalls() {
      return this.slices.filter((s) => this.front(s)).map((s) => ({ ...s, d: this.wall(s.a, s.b, 1) }));
    },
    // ... and, through the hole, the back of the inner side
    innerWalls() {
      return this.slices.filter((s) => !this.front(s)).map((s) => ({ ...s, d: this.wall(s.a, s.b, 0.56) }));
    },
  },
  methods: {
    front(s) {
      const mid = (((s.a + s.b) / 2) % TAU + TAU) % TAU;
      return mid < Math.PI;
    },
    pt(angle, k, dy = 0) {
      return `${this.cx + Math.cos(angle) * this.rx * k},${this.cy + Math.sin(angle) * this.ry * k + dy}`;
    },
    arc(k, to, sweep, large, dy = 0) {
      return `A${this.rx * k},${this.ry * k} 0 ${large} ${sweep} ${this.pt(to, k, dy)}`;
    },
    ring(a, b) {
      const large = b - a > Math.PI ? 1 : 0;
      return `M${this.pt(a, 1)} ${this.arc(1, b, 1, large)} L${this.pt(b, 0.56)} ${this.arc(0.56, a, 0, large)} Z`;
    },
    wall(a, b, k) {
      const large = b - a > Math.PI ? 1 : 0;
      return `M${this.pt(a, k)} ${this.arc(k, b, 1, large)} L${this.pt(b, k, this.depth)} ${this.arc(k, a, 0, large, this.depth)} Z`;
    },
  },
};
</script>

<style>
.d3d {
  overflow: hidden;
  display: flex;
  align-items: stretch;
  gap: 8px;
  height: 100%;
  min-height: 0;
}
.d3d__chart {
  position: relative;
  flex: 1 1 auto;
  min-width: 0;
  min-height: 90px;
  overflow: hidden;
  direction: ltr;
}
.d3d__chart svg {
  position: absolute;
  inset: 0;
  filter: drop-shadow(0 8px 8px rgba(20, 60, 40, 0.14));
}
.d3d__total {
  font-size: 22px;
  font-weight: 800;
  fill: var(--gds-text);
}
.d3d__caption {
  font-size: 10px;
  fill: var(--gds-muted);
}
.d3d__legend {
  flex: 0 0 auto;
  align-self: center;
  list-style: none;
  margin: 0;
  padding: 0 !important;
  font-size: 12px;
  max-height: 100%;
  overflow: auto;
}
.d3d__item {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 1px 4px;
  border-radius: 6px;
  color: #33473b !important;
  text-decoration: none !important;
}
a.d3d__item:hover {
  background: #eef5f0;
}
.d3d__item i {
  width: 9px;
  height: 9px;
  border-radius: 3px;
}
.d3d__name {
  flex: 1 1 auto;
  min-width: 62px;
  font-weight: 500;
}
</style>
