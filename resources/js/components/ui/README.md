# Gamma Dental Scan UI kit (`Gds*`)

Shared, mobile-first building blocks for every dashboard page. Vue 2.6 + Vuetify 2.3, no extra packages.
All components are **globally registered** (`plugins/uiKit.js`) so you just use the tags - no imports needed.
Styles live in `resources/sass/globals/_ui-kit.scss` (all `gds-` prefixed, safe for legacy pages).

Rules of thumb for page agents
- Wrap a page in `<div class="gds-page">` (16px gutter on phones, 24px desktop, max-width 1280, centred).
- Start with `<gds-page-header>`; do NOT add the old gray breadcrumb box / black card title / tab bar.
- Lists: `<gds-data-list>` + `<gds-row-actions>` + `<gds-status-chip>`/`<gds-chip>`. Never hand-roll `v-data-table` with 40px icon buttons.
- Forms: `<gds-form-card>` > `<gds-form-section>` > `<v-col>` + outlined dense inputs.
- Errors/confirm/toasts: `this.$gds.*` (below), never raw `alert()`/`$swal` colours.
- Text props default to English: pass translated strings (`$t(...)`) for titles/labels. RTL: use logical helpers (`ms-/me-`, not `ml-/mr-`); the kit is RTL-safe already.
- Always give icon-only buttons an `aria-label`/`title`.

---------------------------------------------------------------------------------------------------

## `this.$gds` helpers (`gds.js`)

```js
const ok = await this.$gds.confirm({ title: "Delete patient?", text: "This cannot be undone.", confirmText: "Delete", danger: true });
if (!ok) return;
this.$gds.toast("Saved", "success");        // "success" (default) | "error" | "info"
this.$gds.error(err);                       // error toast with friendlyError(err)
this.$gds.friendlyError(err)                // plain string
```
`confirm` resolves `true/false` (never rejects), brand colours, RTL button order and Arabic default labels.
Toasts go through the store (`notifications/pushSuccessNotify | pushErrorNotify | pushNotif`).

## `<gds-page-header>`
Props: `title`, `subtitle`, `icon` (mdi), `breadcrumbs` `[{text, to}]` (last item without `to` = current page), `back` (`true` = router back, or a route target), `backLabel`, `sticky` (sticks under the app bar, offset `--gds-app-bar-height`), `collapse` (default true).
Slots: `title`/`subtitle` (override), `primary` (always visible, e.g. the main "Add" button), `actions` (secondary buttons: inline on >=600px, collapsed into a "..." menu on phones), `tabs` (place `<v-tabs>` here). Event: `back`.
```vue
<gds-page-header title="Patients" subtitle="All registered patients" icon="mdi-account-multiple"
  :breadcrumbs="[{text:'Home',to:'/'},{text:'Patients'}]">
  <template #primary><v-btn color="primary" depressed to="/patients/new"><v-icon left>mdi-plus</v-icon>New</v-btn></template>
  <template #actions><v-btn outlined @click="exportCsv">Export</v-btn><v-btn outlined @click="print">Print</v-btn></template>
  <template #tabs><v-tabs v-model="tab"><v-tab>Active</v-tab><v-tab>Archived</v-tab></v-tabs></template>
</gds-page-header>
```

## `<gds-data-list>` (the list/table workhorse)
Desktop (>= 960px): clean `v-data-table` (light header, uppercase labels, green bottom border, hover highlight, 52px rows, rows-per-page footer).
Phones/tablets (< 960px): one **card per item**, "N results" count, sort select, search on its own row, footer paging.

Props
- `headers` Vuetify format + extra keys `mobile: 'title'|'meta'|'chip'|'hide'` and `mobileLabel: false` (hide the label of a meta line).
- `items`, `itemKey` (default `id`), `loading`, `error` (truthy = error state; emits `retry`).
- `searchable` (default true), `search` (`.sync`, debounced `searchDebounce` 350ms), `searchPlaceholder`. Client mode filters locally; server mode: listen to `update:search`.
- `serverSide`, `serverItemsLength`, `options` (`.sync`: `{page, itemsPerPage, sortBy, sortDesc}`), `itemsPerPage` (10), `footerProps`, `hideFooter`.
- `selectable` + `v-model` (array of selected items; checkboxes on cards too).
- `stickyHeader` + `height`, `actionsText`, `actionsWidth`, `emptyTitle/emptyText/emptyIcon`, `noResultsTitle`.
- Any other attr (`multi-sort`, `must-sort`, `group-by`...) is passed to the underlying Vuetify component.
Events: `update:search`, `update:options`, `retry`, `row-click(item)`, `input` (selection). Row click is enabled only if you listen to `@row-click` (or pass `rowClick` function); inner buttons/links/inputs do not trigger it (add `@click.stop` on custom controls inside cells).
Slots (same in both modes)
- `item.<field>` = `{item, header, value, index, isSelected, select}` (identical to `v-data-table`; on cards it fills that field's line).
- `actions` = `{item}`: put a `<gds-row-actions>` here. Desktop: auto-appended right-aligned "Actions" column (don't add an actions header). Cards: bottom action row.
- `filters` (chips/selects row, wraps), `toolbar` (right of the search, e.g. Add/Refresh buttons), `card-title`/`card-meta`/`card-chip` `{item}` to fully override a card region.

**Mobile card mapping rules**: `mobile:'title'` headers = title line(s) (first bold, next ones muted); if none is marked, the first header becomes the title. `mobile:'chip'` = top-right chip area (status, active flag). `mobile:'meta'` (or unmarked) = `Label  value` lines. `mobile:'hide'` = desktop only. Headers whose value is `actions` are ignored; empty values show an em dash.
```vue
<gds-data-list
  :headers="headers" :items="items" :loading="loading" :error="error" :search.sync="search"
  empty-title="No patients yet" @retry="load" @row-click="open">
  <template #filters><v-chip-group v-model="status" mandatory><v-chip filter>All</v-chip><v-chip filter>Active</v-chip></v-chip-group></template>
  <template #toolbar><v-btn depressed color="primary" to="/patients/new"><v-icon left>mdi-plus</v-icon>Add</v-btn></template>
  <template #item.active="{ value }"><gds-chip :variant="value ? 'success' : 'neutral'" :label="value ? 'Active' : 'Inactive'" /></template>
  <template #item.status="{ value }"><gds-status-chip :status="value" /></template>
  <template #actions="{ item }">
    <gds-row-actions :item="item" :actions="rowActions(item)" @action="onAction" />
  </template>
</gds-data-list>
<script>
headers: [
  { text: "Name", value: "name", mobile: "title" },
  { text: "Phone", value: "phone", mobile: "meta" },
  { text: "Status", value: "status", mobile: "chip" },
  { text: "Created", value: "created_at", mobile: "hide" }
]
</script>
```
Server side:
```vue
<gds-data-list server-side :server-items-length="total" :options.sync="options" :search.sync="search" :loading="loading" ... />
<script>
watch: { options: { deep: true, handler: "load" }, search: "load" }
// load(): axios.get(url, { params: { page: options.page, per_page: options.itemsPerPage, sort: options.sortBy[0], desc: options.sortDesc[0], q: search } })
</script>
```
Changing the search resets to page 1 automatically. Note the list emits `update:options` once on mount; do not also call `load()` in `mounted` if your options watcher already loads.

## `<gds-row-actions>`
Props: `actions` `[{key, icon, label, color, show (bool|fn(item)), disabled, divider, danger, confirm, confirmTitle, confirmText}]`, `item` (echoed back), `max` (desktop controls incl. "..." menu, default 3), `mobile` (`"auto"`|true|false). Event: `action(key, item)`; or default slot for custom content.
Desktop: 36px icon buttons with tooltips; the rest in a "..." menu (`divider:true` draws a rule above). Phones: all actions as a labelled icon row. Default colours by key: view blue, edit green, approve/accept/activate teal, reject/cancel/deactivate orange, delete/remove red. `key: 'delete'|'remove'` or `danger:true` asks for confirmation (`$gds.confirm`) before emitting.
```vue
<gds-row-actions :item="item" @action="(k, it) => onAction(k, it)" :actions="[
  { key: 'view', icon: 'mdi-eye-outline', label: 'View' },
  { key: 'edit', icon: 'mdi-pencil-outline', label: 'Edit' },
  { key: 'approve', icon: 'mdi-check-circle-outline', label: 'Approve', show: item.status === 1 },
  { key: 'delete', icon: 'mdi-trash-can-outline', label: 'Delete', divider: true, confirmText: 'This cannot be undone.' }
]" />
```

## `<gds-status-chip>` and `<gds-chip>`
`<gds-status-chip :status="'Done'|4" label="" show-icon large />` - accepts a name (incl. "On-Process") or scan_status id (1,2,3,4,5,9,10); colours from `dashboard/statusMeta.js`. `label` overrides the text (translations).
`<gds-chip variant="success|warn|danger|info|neutral" label="Active" icon="" outlined large />` (default slot also works).

## `<gds-empty-state>` / `<gds-error-state>` / `<gds-skeleton>`
- `<gds-empty-state icon title text compact>` + default slot for an action button.
- `<gds-error-state :error="err" message="" title retry retry-text loading compact @retry>` - text comes from `friendlyError(error)` unless `message` is set.
- `<gds-skeleton type="lines|table|cards|stat" :rows="4" :cols="4" />` shimmering placeholders (animation off with reduced motion).

## `<gds-form-card>` / `<gds-form-section>` / `<gds-form-actions>`
`gds-form-card` props: `title`, `subtitle`, `icon`, `loading`, `disabled`, `error` (string or axios error -> inline alert), `showActions` (default true), `saveText`, `cancelText`, `watchDirty` (pass the form model), `guardLeave`. Slots: default, `header`, `error`, `actions` (replace the default bar). Events: `submit` (only after `v-form` validation passes; scrolls to first invalid field otherwise), `cancel`, `dirty(bool)`. Methods (via `ref`): `reset()` (mark clean after save/load), `validate()`.
`gds-form-section` props: `title`, `description`, `step` (numbered badge) or `icon`; wraps content in a `v-row dense`: use `<v-col cols="12" sm="6">` (2 columns from 600px, 1 on phones), `md="4"` for 3 columns, `cols="12"` for full width.
`gds-form-actions` (used by the card): `loading`, `disabled`, `sticky` (sticky bottom bar on phones), `saveText`, `cancelText`, slot `start` (e.g. a Delete link on the left), events `save`, `cancel`.
```vue
<gds-form-card title="New doctor" icon="mdi-doctor" :loading="saving" :error="error" :watch-dirty="form"
  ref="card" @submit="save" @cancel="$router.back()" @dirty="d => (dirty = d)">
  <gds-form-section title="Basic info" :step="1">
    <v-col cols="12" sm="6"><v-text-field v-model="form.name" label="Name" outlined dense :rules="[v => !!v || 'Required']" /></v-col>
    <v-col cols="12" sm="6"><v-text-field v-model="form.phone" label="Phone" outlined dense /></v-col>
  </gds-form-section>
  <gds-form-section title="Account" :step="2">
    <v-col cols="12"><v-text-field v-model="form.email" label="Email" outlined dense /></v-col>
  </gds-form-section>
</gds-form-card>
<script>
// after a successful save: this.$refs.card.reset()
// leave guard: beforeRouteLeave(to, from, next) { this.dirty ? this.$gds.confirm({ title: "Discard changes?", danger: true }).then(ok => next(ok)) : next(); }
</script>
```

## `<gds-stat-card>` / `<gds-section>`
`gds-stat-card` props: `label`, `value` (numbers are localised), `icon`, `color`, `trend` (percent, +/-), `trendLabel`, `hint`, `to` (makes the card a link), `loading`. Visual style of the dashboard `KpiCard`.
`gds-section` props: `title`, `subtitle`, `icon`, `flush` (no body padding - for tables); slots default, `title`, `actions`. Also use the class `gds-card` on any element for the white rounded card.
```vue
<v-row><v-col cols="6" md="3"><gds-stat-card label="Patients" :value="120" icon="mdi-account-group" :trend="8" to="/patients" /></v-col></v-row>
<gds-section title="Recent requests" icon="mdi-clipboard-text-outline" flush><template #actions><v-btn text small to="/requests">All</v-btn></template> ... </gds-section>
```

## CSS helpers
Classes: `gds-page`, `gds-card`, `gds-h1/h2/h3`, `gds-caption`. Tokens: `--gds-primary #138012`, `--gds-primary-dark`, `--gds-accent #4caf50`, `--gds-bg #e8f5e9`, `--gds-surface`, `--gds-radius 14px`, `--gds-shadow`, `--gds-gutter`, `--gds-app-bar-height` (set it if the shell's app bar differs from 56/64px, used by `sticky` header).
Button/field polish (10px radius, `letter-spacing .02em`, focus ring) applies only inside kit containers (`.gds-page`, `.gds-card`, `.gds-list`, `.gds-header`, `.gds-form`).
