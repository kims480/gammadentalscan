<template>
  <!-- wide screens: list on top, the selected record below, the divider can be dragged.
       Small screens: just the list (clicking a row opens the full page, as before). -->
  <div v-if="split" ref="box" class="gds-split" :style="{ height: height + 'px' }">
    <div class="gds-split__top" :style="{ flexBasis: ratio * 100 + '%' }"><slot name="list" /></div>
    <div
      class="gds-split__bar"
      role="separator"
      aria-orientation="horizontal"
      aria-label="Resize the two parts"
      :aria-valuenow="Math.round(ratio * 100)"
      tabindex="0"
      @pointerdown="startDrag"
      @keydown.up.prevent="nudge(-0.05)"
      @keydown.down.prevent="nudge(0.05)"
    >
      <span></span>
    </div>
    <div class="gds-split__bottom"><slot name="detail" /></div>
  </div>
  <div v-else><slot name="list" /></div>
</template>

<script>
const KEY = "gds.splitRatio";
const clamp = (v) => Math.min(0.75, Math.max(0.25, v));

export default {
  name: "GdsSplit",
  data() {
    return { ratio: clamp(Number(localStorage.getItem(KEY)) || 0.5), height: 600 };
  },
  computed: {
    split() {
      return this.$vuetify.breakpoint.mdAndUp;
    },
  },
  watch: {
    split() {
      this.$nextTick(this.measure);
    },
  },
  mounted() {
    window.addEventListener("resize", this.measure);
    this.$nextTick(this.measure);
    // the page header above settles after its data arrives
    this.timer = setTimeout(this.measure, 600);
  },
  updated() {
    this.measure();
  },
  beforeDestroy() {
    window.removeEventListener("resize", this.measure);
    clearTimeout(this.timer);
    this.stopDrag();
  },
  methods: {
    // fills the window from where it starts, so the page itself does not scroll
    measure() {
      const box = this.$refs.box;
      if (!box || !box.offsetParent) return;
      const top = box.getBoundingClientRect().top + window.pageYOffset;
      const footer = document.querySelector(".gds-footer");
      const below = (footer ? footer.offsetHeight : 0) + 14; // what follows the page: footer and spacing
      const height = Math.max(420, Math.floor(window.innerHeight - top - below));
      if (height !== this.height) this.height = height;
    },
    set(ratio) {
      this.ratio = clamp(ratio);
      localStorage.setItem(KEY, this.ratio.toFixed(2));
    },
    nudge(step) {
      this.set(this.ratio + step);
    },
    startDrag(e) {
      e.preventDefault();
      this.move = (ev) => {
        const r = this.$refs.box.getBoundingClientRect();
        this.set((ev.clientY - r.top) / r.height);
      };
      window.addEventListener("pointermove", this.move);
      window.addEventListener("pointerup", this.stopDrag);
    },
    stopDrag() {
      if (!this.move) return;
      window.removeEventListener("pointermove", this.move);
      window.removeEventListener("pointerup", this.stopDrag);
      this.move = null;
    },
  },
};
</script>

<style lang="scss">
.gds-split {
  display: flex;
  flex-direction: column;
  min-height: 0;
}
.gds-split__top {
  flex: 0 0 auto;
  min-height: 0;
  overflow: auto;
}
.gds-split__bottom {
  flex: 1 1 0;
  min-height: 0;
  overflow: auto;
}
.gds-split__bar {
  flex: 0 0 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: row-resize;
  touch-action: none;
  span {
    width: 56px;
    height: 4px;
    border-radius: 4px;
    background: #cbd5ce;
  }
  &:hover span,
  &:focus-visible span {
    background: #2e7d50;
  }
}
// compact rows inside the split, so more of the list is visible
.v-application .gds-split {
  .v-data-table > .v-data-table__wrapper > table {
    > thead > tr > th {
      height: 36px !important;
    }
    > tbody > tr > td {
      height: 40px !important;
      padding-block: 2px;
    }
    > tbody > tr.is-picked {
      background: var(--gds-picked) !important;
      box-shadow: inset 3px 0 0 #1e6b3f;
    }
  }
  .gds-list__bar,
  .gds-list__filters {
    padding-block-end: 6px;
  }
  .gds-list__count {
    display: none;
  }
}
</style>
