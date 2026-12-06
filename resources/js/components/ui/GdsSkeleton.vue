<template>
    <div class="gds-skeleton" aria-busy="true" aria-live="polite">
        <template v-if="type === 'cards'">
            <div v-for="n in rows" :key="n" class="gds-skel-card">
                <span class="gds-skel gds-skel--line" style="width:55%" />
                <span class="gds-skel gds-skel--line gds-skel--sm" style="width:80%" />
                <span class="gds-skel gds-skel--line gds-skel--sm" style="width:40%" />
            </div>
        </template>
        <template v-else-if="type === 'table'">
            <div v-for="n in rows" :key="n" class="gds-skel-row">
                <span v-for="c in cols" :key="c" class="gds-skel gds-skel--line" :style="{ width: 60 + ((n * c * 7) % 35) + '%' }" />
            </div>
        </template>
        <template v-else-if="type === 'stat'">
            <div class="gds-skel-card d-flex align-center">
                <span class="gds-skel gds-skel--circle" />
                <div class="flex-grow-1 ms-3"><span class="gds-skel gds-skel--line gds-skel--sm" style="width:40%" /><span class="gds-skel gds-skel--line" style="width:60%" /></div>
            </div>
        </template>
        <template v-else>
            <span v-for="n in rows" :key="n" class="gds-skel gds-skel--line" :style="{ width: n === rows ? '60%' : '100%' }" />
        </template>
    </div>
</template>

<script>
export default {
    name: "GdsSkeleton",
    props: {
        type: { type: String, default: "lines" }, // lines | table | cards | stat
        rows: { type: Number, default: 4 },
        cols: { type: Number, default: 4 }
    }
};
</script>
