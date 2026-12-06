<template>
    <div class="gds-list" :class="{ 'gds-list--mobile': !isDesktop }">
        <!-- search + toolbar -->
        <div v-if="searchable || $scopedSlots.toolbar || (!isDesktop && sortables.length)" class="gds-list__bar">
            <v-text-field
                v-if="searchable"
                v-model="q"
                class="gds-list__search"
                outlined
                dense
                hide-details
                clearable
                prepend-inner-icon="mdi-magnify"
                :placeholder="searchPlaceholder"
                :aria-label="searchPlaceholder"
                @keyup.enter="flushSearch"
                @click:clear="flushSearch"
            />
            <div v-if="!isDesktop && sortables.length" class="gds-list__sort">
                <v-select
                    :value="sortKey"
                    :items="sortables"
                    item-text="text"
                    item-value="value"
                    outlined
                    dense
                    hide-details
                    clearable
                    :placeholder="sortLabel"
                    :aria-label="sortLabel"
                    prepend-inner-icon="mdi-sort"
                    @change="setSort"
                />
                <v-btn icon :disabled="!sortKey" :aria-label="sortLabel" :title="sortLabel" @click="toggleDir">
                    <v-icon>{{ sortDesc ? "mdi-sort-descending" : "mdi-sort-ascending" }}</v-icon>
                </v-btn>
            </div>
            <div v-if="$scopedSlots.toolbar" class="gds-list__toolbar"><slot name="toolbar" /></div>
        </div>

        <div v-if="$scopedSlots.filters" class="gds-list__filters"><slot name="filters" /></div>

        <div v-if="!error && countText" class="gds-list__count" aria-live="polite">{{ countText }}</div>

        <gds-error-state v-if="error" :error="error" :loading="loading" @retry="$emit('retry')" />

        <template v-else>
            <!-- desktop: modern data table -->
            <v-data-table
                v-if="isDesktop"
                v-bind="$attrs"
                class="gds-table"
                :class="{ 'gds-table--clickable': clickable }"
                :headers="tableHeaders"
                :items="items"
                :item-key="itemKey"
                :loading="loading"
                :options="opts"
                :search="serverSide ? undefined : term"
                :server-items-length="serverSide ? serverItemsLength : undefined"
                :show-select="selectable"
                :value="selected"
                :fixed-header="stickyHeader"
                :height="stickyHeader ? height : undefined"
                :hide-default-footer="hideFooter"
                :footer-props="footer"
                @update:options="onOptions"
                @pagination="p => (pagination = p)"
                @input="onSelect"
                @click:row="onRow"
            >
                <template v-for="name in forwardedSlots" v-slot:[name]="slotProps">
                    <slot :name="name" v-bind="slotProps" />
                </template>
                <template v-if="$scopedSlots.actions" v-slot:item._actions="{ item }">
                    <div class="gds-table__actions"><slot name="actions" :item="item" /></div>
                </template>
                <template v-slot:loading><gds-skeleton type="table" :rows="6" :cols="Math.min(tableHeaders.length, 5)" /></template>
                <template v-slot:no-data><gds-empty-state :icon="emptyIcon" :title="emptyTitle" :text="emptyText" /></template>
                <template v-slot:no-results><gds-empty-state icon="mdi-magnify-close" :title="noResultsTitle" :text="term" /></template>
            </v-data-table>

            <!-- phones / tablets: cards -->
            <v-data-iterator
                v-else
                v-bind="$attrs"
                :items="items"
                :item-key="itemKey"
                :loading="loading"
                :options="opts"
                :search="serverSide ? undefined : term"
                :server-items-length="serverSide ? serverItemsLength : undefined"
                :hide-default-footer="hideFooter"
                :footer-props="footer"
                @update:options="onOptions"
                @pagination="p => (pagination = p)"
            >
                <template v-slot:default="{ items: rows }">
                    <div class="gds-cards" role="list">
                        <article
                            v-for="(item, idx) in rows"
                            :key="keyOf(item, idx)"
                            class="gds-mcard"
                            role="listitem"
                            :class="{ 'is-clickable': clickable, 'is-selected': isSelected(item) }"
                            :tabindex="clickable ? 0 : undefined"
                            @click="onCardClick($event, item)"
                            @keyup.enter="clickable && onRow(item)"
                        >
                            <div class="gds-mcard__top">
                                <v-checkbox
                                    v-if="selectable"
                                    class="gds-mcard__check mt-0 pt-0"
                                    hide-details
                                    dense
                                    :input-value="isSelected(item)"
                                    :aria-label="'Select'"
                                    @click.stop
                                    @change="toggleSelect(item)"
                                />
                                <div class="gds-mcard__title">
                                    <slot name="card-title" :item="item">
                                        <div v-for="h in titleHeaders" :key="h.value" class="gds-mcard__titleline">
                                            <slot :name="'item.' + h.value" v-bind="cellProps(item, h, idx)">{{ show(cellValue(item, h)) }}</slot>
                                        </div>
                                    </slot>
                                </div>
                                <div v-if="chipHeaders.length || $scopedSlots['card-chip']" class="gds-mcard__chip">
                                    <slot name="card-chip" :item="item">
                                        <slot v-for="h in chipHeaders" :name="'item.' + h.value" v-bind="cellProps(item, h, idx)">{{ show(cellValue(item, h)) }}</slot>
                                    </slot>
                                </div>
                            </div>
                            <dl v-if="metaHeaders.length || $scopedSlots['card-meta']" class="gds-mcard__meta">
                                <slot name="card-meta" :item="item">
                                    <div v-for="h in metaHeaders" :key="h.value" class="gds-mcard__row">
                                        <dt v-if="h.mobileLabel !== false">{{ h.text }}</dt>
                                        <dd>
                                            <slot :name="'item.' + h.value" v-bind="cellProps(item, h, idx)">{{ show(cellValue(item, h)) }}</slot>
                                        </dd>
                                    </div>
                                </slot>
                            </dl>
                            <div v-if="$scopedSlots.actions" class="gds-mcard__actions"><slot name="actions" :item="item" /></div>
                        </article>
                    </div>
                </template>
                <template v-slot:loading><gds-skeleton type="cards" :rows="4" /></template>
                <template v-slot:no-data><gds-empty-state :icon="emptyIcon" :title="emptyTitle" :text="emptyText" /></template>
                <template v-slot:no-results><gds-empty-state icon="mdi-magnify-close" :title="noResultsTitle" :text="term" /></template>
            </v-data-iterator>
        </template>
    </div>
</template>

<script>
import GdsEmptyState from "./GdsEmptyState.vue";
import GdsErrorState from "./GdsErrorState.vue";
import GdsSkeleton from "./GdsSkeleton.vue";

const SKIP = ["actions", "_actions", "data-table-select"];
const getPath = (o, p) => (o && p ? (p in o ? o[p] : String(p).split(".").reduce((a, k) => (a == null ? a : a[k]), o)) : undefined);

export default {
    name: "GdsDataList",
    components: { GdsEmptyState, GdsErrorState, GdsSkeleton },
    inheritAttrs: false, // extra attrs (multi-sort, group-by, must-sort...) go to v-data-table / v-data-iterator
    props: {
        headers: { type: Array, default: () => [] }, // Vuetify headers + { mobile: 'title'|'meta'|'chip'|'hide', mobileLabel: false }
        items: { type: Array, default: () => [] },
        loading: Boolean,
        error: { default: null }, // truthy -> error state with retry (emits `retry`)
        itemKey: { type: String, default: "id" },
        // search
        searchable: { type: Boolean, default: true },
        search: { type: String, default: "" }, // .sync-able (debounced)
        searchPlaceholder: { type: String, default: "Search..." },
        searchDebounce: { type: Number, default: 350 },
        // pagination / sorting
        serverSide: Boolean,
        options: { type: Object, default: () => ({}) }, // .sync-able v-data-table options { page, itemsPerPage, sortBy, sortDesc }
        serverItemsLength: { type: Number, default: 0 },
        itemsPerPage: { type: Number, default: 10 },
        footerProps: { type: Object, default: () => ({}) },
        hideFooter: Boolean,
        // selection
        selectable: Boolean,
        value: { type: Array, default: () => [] }, // v-model: selected items
        // look
        stickyHeader: Boolean,
        height: { type: String, default: "calc(100vh - 320px)" }, // used with stickyHeader
        actionsText: { type: String, default: "Actions" },
        actionsWidth: { type: [String, Number], default: 130 },
        emptyTitle: { type: String, default: "Nothing here yet" },
        emptyText: { type: String, default: "" },
        emptyIcon: { type: String, default: "mdi-tray-remove" },
        noResultsTitle: { type: String, default: "No matching results" },
        rowClick: { type: Function, default: null } // alternative to @row-click
    },
    data() {
        return {
            q: this.search || "",
            term: this.search || "",
            timer: null,
            opts: Object.assign({ page: 1, itemsPerPage: this.itemsPerPage }, this.options),
            pagination: null,
            selected: this.value
        };
    },
    computed: {
        isDesktop() {
            return this.$vuetify.breakpoint.mdAndUp;
        },
        clickable() {
            return !!(this.rowClick || (this.$listeners && this.$listeners["row-click"]));
        },
        footer() {
            return Object.assign(
                {
                    itemsPerPageOptions: this.isDesktop ? [10, 25, 50, 100] : [10, 25, 50],
                    showFirstLastPage: this.isDesktop,
                    itemsPerPageText: this.$vuetify.rtl ? "صفوف" : "Rows per page"
                },
                this.footerProps
            );
        },
        forwardedSlots() {
            return Object.keys(this.$scopedSlots).filter(n => n.indexOf("item.") === 0 || n.indexOf("header.") === 0);
        },
        tableHeaders() {
            const hs = this.headers.slice();
            if (this.$scopedSlots.actions && !hs.some(h => SKIP.indexOf(h.value) > -1)) {
                hs.push({ text: this.actionsText, value: "_actions", sortable: false, align: "end", width: this.actionsWidth });
            }
            return hs;
        },
        // ---- mobile mapping ----
        cardHeaders() {
            return this.headers.filter(h => h.value && SKIP.indexOf(h.value) === -1 && h.mobile !== "hide");
        },
        titleHeaders() {
            const t = this.cardHeaders.filter(h => h.mobile === "title");
            if (t.length) return t;
            const first = this.cardHeaders.find(h => !h.mobile);
            return first ? [first] : [];
        },
        chipHeaders() {
            return this.cardHeaders.filter(h => h.mobile === "chip");
        },
        metaHeaders() {
            return this.cardHeaders.filter(h => this.titleHeaders.indexOf(h) === -1 && h.mobile !== "chip");
        },
        sortables() {
            return this.headers.filter(h => h.value && h.sortable !== false && SKIP.indexOf(h.value) === -1).map(h => ({ text: h.text, value: h.value }));
        },
        sortKey() {
            return (this.opts.sortBy && this.opts.sortBy[0]) || null;
        },
        sortDesc() {
            return !!(this.opts.sortDesc && this.opts.sortDesc[0]);
        },
        sortLabel() {
            return this.$vuetify.rtl ? "ترتيب" : "Sort";
        },
        total() {
            if (this.serverSide) return this.serverItemsLength;
            return this.pagination ? this.pagination.itemsLength : this.items.length;
        },
        countText() {
            if (this.loading && !this.total) return "";
            const n = this.total;
            if (!n && !this.term) return "";
            if (this.$vuetify.rtl) return n + " نتيجة";
            return n + (n === 1 ? " result" : " results");
        }
    },
    watch: {
        q(v) {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.applySearch(v), this.searchDebounce);
        },
        search(v) {
            if ((v || "") !== this.term) {
                clearTimeout(this.timer);
                this.q = v || "";
                this.term = v || "";
            }
        },
        options: {
            deep: true,
            handler(v) {
                if (JSON.stringify(v) !== JSON.stringify(this.opts)) this.opts = Object.assign({}, this.opts, v);
            }
        },
        value(v) {
            this.selected = v;
        }
    },
    beforeDestroy() {
        clearTimeout(this.timer);
    },
    methods: {
        applySearch(v) {
            v = v || "";
            if (v === this.term) return;
            this.term = v;
            this.$emit("update:search", v);
            if (this.serverSide && this.opts.page !== 1) this.onOptions(Object.assign({}, this.opts, { page: 1 }));
        },
        flushSearch() {
            clearTimeout(this.timer);
            this.$nextTick(() => this.applySearch(this.q));
        },
        onOptions(o) {
            this.opts = o;
            this.$emit("update:options", o);
        },
        setSort(v) {
            this.onOptions(Object.assign({}, this.opts, { sortBy: v ? [v] : [], sortDesc: [this.sortDesc], page: 1 }));
        },
        toggleDir() {
            this.onOptions(Object.assign({}, this.opts, { sortDesc: [!this.sortDesc], page: 1 }));
        },
        keyOf(item, idx) {
            const k = getPath(item, this.itemKey);
            return k === undefined || k === null ? idx : k;
        },
        cellValue(item, h) {
            return getPath(item, h.value);
        },
        show(v) {
            return v === null || v === undefined || v === "" ? "—" : v;
        },
        cellProps(item, header, index) {
            return { item, header, index, value: this.cellValue(item, header), isSelected: this.isSelected(item), select: () => this.toggleSelect(item) };
        },
        // selection (mobile cards; desktop is handled by v-data-table)
        isSelected(item) {
            const k = this.keyOf(item);
            return this.selected.some(s => this.keyOf(s) === k);
        },
        toggleSelect(item) {
            const k = this.keyOf(item);
            this.onSelect(this.isSelected(item) ? this.selected.filter(s => this.keyOf(s) !== k) : this.selected.concat([item]));
        },
        onSelect(v) {
            this.selected = v;
            this.$emit("input", v);
        },
        onRow(item) {
            this.$emit("row-click", item);
            if (this.rowClick) this.rowClick(item);
        },
        onCardClick(e, item) {
            if (!this.clickable) return;
            if (e.target.closest && e.target.closest("button, a, input, .v-input, .gds-row-actions, .v-chip--link")) return;
            this.onRow(item);
        }
    }
};
</script>
