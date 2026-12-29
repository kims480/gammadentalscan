<template>
  <div ref="box" class="c3d">
    <svg v-if="w > 0 && h > 0" :width="w" :height="h" role="img" :aria-label="label">
      <defs>
        <linearGradient :id="uid" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stop-color="#5cc489" />
          <stop offset="1" stop-color="#1f7a46" />
        </linearGradient>
      </defs>
      <!-- floor grid -->
      <g v-for="g in grid" :key="'g' + g.v">
        <line :x1="left" :x2="w" :y1="g.y" :y2="g.y" stroke="#e3ebe6" />
        <text :x="left - 6" :y="g.y + 3" text-anchor="end" class="c3d__axis">{{ g.v }}</text>
      </g>
      <g v-for="b in bars" :key="b.key" class="c3d__bar d-pick" :class="{ 'is-dim': active.length && active.indexOf(b.key) < 0 }" role="button" :tabindex="b.value ? 0 : -1"
        :aria-label="b.title" :aria-pressed="String(active.indexOf(b.key) > -1)" @click="$emit('pick', b.key, $event)" @keydown.enter.prevent="$emit('pick', b.key, $event)" @keydown.space.prevent="$emit('pick', b.key, $event)">
        <title>{{ b.title }}</title>
        <!-- the whole column is clickable, not only the bar -->
        <rect :x="b.hitX" y="0" :width="b.hitW" :height="h" fill="transparent" class="c3d__hit" :class="{ 'is-on': active.indexOf(b.key) > -1 }" />
        <polygon :points="b.side" fill="#17633a" />
        <polygon :points="b.top" fill="#8fdcb0" />
        <rect :x="b.x" :y="b.y" :width="b.bw" :height="b.bh" :fill="'url(#' + uid + ')'" />
        <text v-if="b.value && b.bw >= 8" :x="b.x + b.bw / 2 + depth / 2" :y="b.y - depth - 4" text-anchor="middle" class="c3d__value">{{ b.value }}</text>
        <text v-if="b.tick" :x="b.x + b.bw / 2" :y="h - 3" text-anchor="middle" class="c3d__axis">{{ b.tick }}</text>
      </g>
    </svg>
  </div>
</template>

<script>
import autoSize from "./autoSize";

let n = 0;

/** Extruded (3D) columns for a time series: items = [{ key, label, value }]; a click emits "pick" with the key. */
export default {
  name: "Column3D",
  mixins: [autoSize],
  props: {
    items: { type: Array, default: () => [] },
    /** keys of the chosen entries; the others are dimmed */
    active: { type: Array, default: () => [] },
    label: { type: String, default: "Chart" },
  },
  data() {
    n += 1;
    return { uid: "c3d-" + n, left: 26 };
  },
  computed: {
    max() {
      return Math.max(4, ...this.items.map((i) => i.value || 0));
    },
    depth() {
      const step = (this.w - this.left) / Math.max(1, this.items.length);
      return Math.max(3, Math.min(10, step * 0.3));
    },
    base() {
      return this.h - 18;
    },
    scale() {
      return (this.base - this.depth - 18) / this.max;
    },
    grid() {
      const step = Math.ceil(this.max / 4);
      const out = [];
      for (let v = 0; v <= this.max; v += step) out.push({ v, y: this.base - v * this.scale });
      return out;
    },
    bars() {
      const count = this.items.length;
      if (!count) return [];
      const step = (this.w - this.left) / count;
      const bw = Math.max(3, Math.min(46, step - this.depth - 3));
      const every = Math.ceil(34 / step);
      const d = this.depth;
      return this.items.map((it, i) => {
        const value = it.value || 0;
        const bh = Math.max(value ? 3 : 1, value * this.scale);
        const x = this.left + i * step + Math.max(1, (step - bw - d) / 2);
        const y = this.base - bh;
        return {
          key: it.key,
          hitX: this.left + i * step,
          hitW: step,
          x,
          y,
          bw,
          bh,
          value,
          tick: (count - 1 - i) % every === 0 ? it.label : "",
          title: it.label + ": " + value,
          top: `${x},${y} ${x + d},${y - d} ${x + bw + d},${y - d} ${x + bw},${y}`,
          side: `${x + bw},${y} ${x + bw + d},${y - d} ${x + bw + d},${this.base - d} ${x + bw},${this.base}`,
        };
      });
    },
  },
};
</script>

<style>
.c3d {
  position: relative;
  width: 100%;
  height: 100%;
  min-height: 0;
  overflow: hidden;
  direction: ltr;
}
.c3d svg {
  position: absolute;
  inset: 0;
}
.c3d__axis {
  font-size: 10px;
  fill: var(--gds-muted);
}
.c3d__value {
  font-size: 11px;
  font-weight: 700;
  fill: #14442a;
}
.c3d__hit:hover,
.c3d__hit.is-on {
  fill: rgba(46, 145, 96, 0.12);
}
.c3d__bar {
  transition: filter 0.15s, opacity 0.2s;
}
.c3d__bar:hover {
  filter: brightness(1.12);
}
</style>
