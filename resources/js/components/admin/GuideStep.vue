<template>
  <section class="gstep">
    <div class="gstep__n" aria-hidden="true">{{ n }}</div>
    <div class="gstep__body">
      <h3 class="gstep__title">{{ title }}</h3>
      <div class="gstep__main"><slot /></div>
      <div v-if="$slots.expect" class="gstep__note gstep__expect">
        <v-icon small color="green darken-2">mdi-check-circle-outline</v-icon>
        <div><strong>You should see:</strong> <slot name="expect" /></div>
      </div>
      <div v-if="$slots.ifnot" class="gstep__note gstep__ifnot">
        <v-icon small color="orange darken-3">mdi-alert-outline</v-icon>
        <div><strong>If not:</strong> <slot name="ifnot" /></div>
      </div>
    </div>
  </section>
</template>

<script>
export default {
  name: "GuideStep",
  props: { n: { type: [String, Number], required: true }, title: { type: String, required: true } },
};
</script>

<style scoped>
.gstep { display: flex; gap: 14px; padding: 4px 0 18px; position: relative; }
.gstep:not(:last-child)::before { content: ""; position: absolute; left: 15px; top: 36px; bottom: 0; width: 2px; background: rgba(31, 122, 63, 0.25); }
[dir="rtl"] .gstep:not(:last-child)::before { left: auto; right: 15px; }
.gstep__n { flex: 0 0 32px; height: 32px; border-radius: 50%; background: #1f7a3f; color: #fff; font-weight: 700; font-size: 13px; display: flex; align-items: center; justify-content: center; z-index: 1; }
.gstep__body { flex: 1 1 auto; min-width: 0; }
.gstep__title { font-size: 16px; font-weight: 700; margin: 4px 0 6px; line-height: 1.3; }
.gstep__main { font-size: 14.5px; line-height: 1.55; }
.gstep__main ::v-deep p { margin: 0 0 8px; }
.gstep__main ::v-deep ul, .gstep__main ::v-deep ol { margin: 4px 0 8px; padding-inline-start: 22px; }
.gstep__main ::v-deep li { margin: 3px 0; }
.gstep__main ::v-deep code { background: rgba(31, 122, 63, 0.1); padding: 1px 6px; border-radius: 5px; font-size: 0.9em; box-shadow: none; color: inherit; }
.gstep__note { display: flex; gap: 8px; align-items: flex-start; font-size: 13.5px; border-radius: 8px; padding: 8px 12px; margin-top: 8px; }
.gstep__expect { background: rgba(31, 122, 63, 0.09); }
.gstep__ifnot { background: rgba(178, 106, 0, 0.11); }
.gstep__note ::v-deep code { background: rgba(0, 0, 0, 0.07); padding: 1px 5px; border-radius: 4px; box-shadow: none; color: inherit; font-size: 0.92em; }
</style>
