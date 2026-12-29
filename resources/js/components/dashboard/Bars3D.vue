<template>
  <ul class="b3d">
    <li v-for="it in items" :key="it.key" class="b3d__row d-pick" :class="{ 'is-dim': active.length && active.indexOf(it.key) < 0, 'is-on': active.indexOf(it.key) > -1 }"
      :title="it.label + ': ' + it.value" role="button" tabindex="0" :aria-pressed="String(active.indexOf(it.key) > -1)"
      @click="$emit('pick', it.key, $event)" @keydown.enter.prevent="$emit('pick', it.key, $event)" @keydown.space.prevent="$emit('pick', it.key, $event)">
      <span class="b3d__name">{{ it.label }}</span>
      <span class="b3d__track">
        <span class="b3d__bar" :class="'b3d__bar--' + (it.key % 5)" :style="{ width: width(it) }"></span>
      </span>
      <b class="b3d__value">{{ it.value }}</b>
    </li>
  </ul>
</template>

<script>
/** Horizontal 3D bars: items = [{ key, label, value }]; a click emits "pick" with the key. */
export default {
  name: "Bars3D",
  props: {
    items: { type: Array, default: () => [] },
    /** keys of the chosen entries; the others are dimmed */
    active: { type: Array, default: () => [] },
  },
  methods: {
    width(it) {
      const max = Math.max(1, ...this.items.map((x) => x.value));
      return (it.value ? Math.max(4, (it.value / max) * 100) : 0) + "%";
    },
  },
};
</script>

<style lang="scss">
// shared by the three charts
.d-pick {
  cursor: pointer;
  transition: opacity 0.2s;
  &.is-dim {
    opacity: 0.3;
  }
  &.is-dim:hover {
    opacity: 0.7;
  }
  &.is-on {
    font-weight: 700;
  }
  &:focus-visible {
    outline: 2px solid #2e9160;
    outline-offset: 1px;
  }
}
.b3d {
  list-style: none;
  margin: 0;
  padding: 4px 0 0 !important;
  display: flex;
  flex-direction: column;
  justify-content: space-around;
  height: 100%;
  min-height: 0;
  overflow: auto;
}
.b3d__row {
  display: grid;
  grid-template-columns: minmax(70px, 38%) 1fr 28px;
  align-items: center;
  gap: 8px;
  min-height: 24px;
  font-size: 12px;
}
.b3d__name {
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
  color: #33473b;
  font-weight: 500;
}
.b3d__track {
  display: block;
  padding-inline-end: 8px;
}
// front face, with a lighter top face and a darker end cap
.b3d__bar {
  --face: #2e9160;
  --top: #8fdcb0;
  --side: #1b6340;
  position: relative;
  display: block;
  height: 13px;
  margin-top: 5px;
  transition: width 0.3s;
  border-radius: 1px;
  background: linear-gradient(180deg, var(--top) -40%, var(--face) 70%);
  &::before {
    content: "";
    position: absolute;
    left: 0;
    right: 0;
    bottom: 100%;
    height: 5px;
    background: var(--top);
    transform-origin: bottom;
    transform: skewX(-45deg);
    left: 2.5px;
    right: -2.5px;
  }
  &::after {
    content: "";
    position: absolute;
    top: 0;
    bottom: 0;
    left: 100%;
    width: 5px;
    background: var(--side);
    transform-origin: left;
    transform: skewY(-45deg);
  }
}
.b3d__bar--1 {
  --face: #1e88a8;
  --top: #8ad3e6;
  --side: #145d73;
}
.b3d__bar--2 {
  --face: #4a72c4;
  --top: #a9bff0;
  --side: #2f4c8a;
}
.b3d__bar--3 {
  --face: #c9882b;
  --top: #f2cd8b;
  --side: #8c5d18;
}
.b3d__bar--4 {
  --face: #7d62b8;
  --top: #c3b2ea;
  --side: #554183;
}
.b3d__value {
  text-align: end;
  color: var(--gds-text);
}
</style>
