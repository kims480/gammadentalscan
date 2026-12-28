<template>
  <div class="fx" data-test="file-explorer">
    <!-- which storage -->
    <div class="d-flex flex-wrap align-center fx-bar gds-card pa-2 mb-3">
      <v-btn-toggle v-model="storageIdx" mandatory dense color="green darken-2" class="fx-storages" data-test="fx-storages">
        <v-btn v-for="s in storages" :key="s.storage" small text :disabled="!s.configured" :data-test="'fx-storage-' + s.storage">
          <v-icon left small>{{ icon(s.storage) }}</v-icon>{{ s.label }}
        </v-btn>
      </v-btn-toggle>
      <v-spacer />
      <v-text-field
        v-model="q"
        prepend-inner-icon="mdi-magnify"
        label="Search a request number or a file name"
        dense
        outlined
        hide-details
        clearable
        class="fx-search"
        data-test="fx-search"
        @input="onSearch"
      ></v-text-field>
    </div>

    <v-alert v-if="error" type="error" text dense class="mb-3" data-test="fx-error">{{ error }}</v-alert>

    <v-alert v-if="owner && hasLegacy" type="info" text dense border="left" class="mb-3" data-test="fx-legacy">
      <div class="d-flex flex-wrap align-center" style="gap: 10px">
        <div style="flex: 1 1 260px">Some files are still in the older folders (<b>scan-results</b>, <b>dicom</b>). Move them into <b>{{ root }}/&lt;request number&gt;</b> so every storage has the same layout.</div>
        <v-btn small color="primary" outlined :loading="moving" data-test="fx-reorganize" @click="reorganize"><v-icon left small>mdi-folder-move-outline</v-icon>Move older files</v-btn>
      </div>
    </v-alert>

    <div class="fx-body gds-card">
      <!-- left: the folder tree -->
      <div class="fx-tree" data-test="fx-tree">
        <div v-if="loadingTree" class="pa-4 text-center"><v-progress-circular indeterminate size="22" color="green darken-2"></v-progress-circular></div>
        <div v-else-if="!folders.length" class="pa-4 gds-caption">No folders yet. A folder is created for each request as soon as its first file is stored here.</div>
        <ul v-else class="fx-list" role="tree">
          <li
            v-for="n in visible"
            :key="n.path"
            role="treeitem"
            :aria-expanded="n.hasKids ? String(!!open[n.path]) : undefined"
            :aria-selected="String(!searching && path === n.path)"
            class="fx-node"
            :class="{ 'fx-node--on': !searching && path === n.path }"
            :style="{ paddingLeft: 6 + n.depth * 16 + 'px' }"
            :data-test="'fx-node'"
            :title="n.path"
            tabindex="0"
            @click="go(n.path)"
            @keydown.enter.prevent="go(n.path)"
            @keydown.right.prevent="expand(n, true)"
            @keydown.left.prevent="expand(n, false)"
          >
            <v-icon small class="fx-chev" :class="{ 'fx-chev--none': !n.hasKids }" @click.stop="expand(n)">{{ open[n.path] ? "mdi-chevron-down" : "mdi-chevron-right" }}</v-icon>
            <v-icon small :color="open[n.path] || path === n.path ? 'amber darken-2' : 'amber darken-3'" class="mr-1">{{ open[n.path] ? "mdi-folder-open" : "mdi-folder" }}</v-icon>
            <span class="fx-node__name">{{ n.title || n.name }}</span>
            <span class="fx-node__count">{{ n.files }}</span>
          </li>
        </ul>
      </div>

      <!-- right: what is in the selected folder -->
      <div class="fx-main">
        <div class="fx-head d-flex flex-wrap align-center">
          <div class="fx-crumbs" data-test="fx-crumbs">
            <template v-if="searching">
              <v-icon small class="mr-1">mdi-magnify</v-icon>Search results for <b>"{{ q }}"</b> in {{ storageLabel }}
              <a href="#" class="ml-2" data-test="fx-clear" @click.prevent="clearSearch">Clear</a>
            </template>
            <template v-else>
              <a href="#" @click.prevent="go('')"><v-icon small>mdi-harddisk</v-icon> {{ storageLabel }}</a>
              <template v-for="(c, i) in crumbs">
                <v-icon :key="'s' + c.path" x-small class="mx-1">mdi-chevron-right</v-icon>
                <a :key="c.path" href="#" :class="{ 'fx-crumb--last': i === crumbs.length - 1 }" @click.prevent="go(c.path)">{{ c.name }}</a>
              </template>
            </template>
          </div>
          <v-spacer />
          <v-select v-model="sort" :items="sortItems" dense outlined hide-details label="Sort" class="fx-sort" data-test="fx-sort" @change="loadContents(1)"></v-select>
        </div>

        <div v-if="loading" class="pa-6 text-center"><v-progress-circular indeterminate size="26" color="green darken-2"></v-progress-circular></div>
        <template v-else>
          <!-- folders -->
          <div v-if="subfolders.length" class="fx-folders" data-test="fx-folders">
            <button v-for="d in subfolders" :key="d.path" type="button" class="fx-folder" :title="d.path" data-test="fx-folder" @click="open_(d)">
              <v-icon color="amber darken-2" class="mr-2">mdi-folder</v-icon>
              <span class="fx-folder__name">{{ d.title || d.name }}</span>
              <span class="fx-folder__meta">{{ d.files }} file{{ d.files === 1 ? "" : "s" }} · {{ size(d.bytes) }}</span>
            </button>
          </div>

          <!-- files -->
          <div v-if="files.length" class="fx-table-wrap">
            <table class="fx-table" data-test="fx-files">
              <thead>
                <tr>
                  <th>Name</th>
                  <th v-if="searching || wide">Folder</th>
                  <th class="text-right">Size</th>
                  <th>Added</th>
                  <th>By</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="f in files" :key="f.id" data-test="fx-file">
                  <td class="fx-name">
                    <v-icon small class="mr-1" color="grey darken-1">{{ fileIcon(f) }}</v-icon>
                    <span :title="f.stored_name || f.file_name">{{ f.file_name }}</span>
                    <div v-if="f.comment" class="gds-caption">{{ f.comment }}</div>
                  </td>
                  <td v-if="searching || wide"><a href="#" :title="f.folder" @click.prevent="go(f.folder)">{{ f.rq_num || f.folder }}</a><div v-if="f.patient" class="gds-caption"><bdi>{{ f.patient }}</bdi></div></td>
                  <td class="text-right text-no-wrap">{{ size(f.size) }}</td>
                  <td class="text-no-wrap">{{ when(f.created_at) }}</td>
                  <td>{{ f.uploaded_by || "-" }}</td>
                  <td class="text-no-wrap text-right">
                    <v-btn v-if="f.view_link" icon x-small title="Open" data-test="fx-open" :href="f.view_link" target="_blank" rel="noopener"><v-icon small>mdi-open-in-new</v-icon></v-btn>
                    <v-btn v-if="f.download_link" icon x-small title="Download" :href="f.download_link"><v-icon small>mdi-download-outline</v-icon></v-btn>
                    <v-btn v-if="storage !== 'gdrive'" icon x-small title="Delete for good from this storage" data-test="fx-delete" @click="erase(f)"><v-icon small color="red darken-1">mdi-delete-forever-outline</v-icon></v-btn>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-if="!files.length && !subfolders.length" class="pa-8 text-center gds-caption" data-test="fx-empty">
            <v-icon large color="grey lighten-1">{{ searching ? "mdi-file-search-outline" : "mdi-folder-open-outline" }}</v-icon>
            <div class="mt-2">{{ searching ? "Nothing matches that search." : "This folder is empty." }}</div>
          </div>

          <div v-if="meta.last_page > 1" class="pa-2 d-flex justify-center">
            <v-pagination v-model="page" :length="meta.last_page" :total-visible="7" circle color="green darken-2" @input="loadContents"></v-pagination>
          </div>
          <div v-if="files.length" class="gds-caption pa-2 text-right">{{ meta.total }} file{{ meta.total === 1 ? "" : "s" }}</div>
        </template>
      </div>
    </div>
    <div class="gds-caption mt-2">
      Every storage keeps one folder per request, named with the request number, inside <b>{{ root }}</b>. The same layout is used on Google Drive.
      <span v-if="storage === 'onprem'">The on-premises file server is shown from the records of this system.</span>
    </div>
  </div>
</template>

<script>
import { requestLabel } from "@/utils/people";
import ServicesConst from "@/services/ServicesConst";
import { bytes, apiMessage } from "@/services/uploads";
import { formatDateTime } from "@/components/requests/view/viewModel";

const quiet = { localLoading: true, silent: true };
const api = () => ServicesConst.myApiClient;
const ICONS = { server: "mdi-server", s3: "mdi-aws", onprem: "mdi-nas", gdrive: "mdi-google-drive" };

// File manager: a folder tree on the left, the selected folder on the right, and a search across the whole storage.
export default {
  name: "FileExplorer",
  props: { owner: { type: Boolean, default: false } },
  data() {
    return {
      storages: [{ storage: "server", label: "Hosting server", configured: true }, { storage: "s3", label: "Amazon S3", configured: false }, { storage: "onprem", label: "On-premises file server", configured: false }, { storage: "gdrive", label: "Google Drive", configured: true }],
      storageIdx: 0,
      root: "Gamma-Dental",
      folders: [],
      open: {},
      path: "",
      q: "",
      searching: false,
      sort: "name",
      page: 1,
      files: [],
      subfolders: [],
      meta: { total: 0, last_page: 1 },
      loadingTree: false,
      loading: false,
      error: "",
      timer: null,
      seq: 0,
      wide: false,
      moving: false,
    };
  },
  computed: {
    storage() {
      return (this.storages[this.storageIdx] || this.storages[0]).storage;
    },
    storageLabel() {
      return (this.storages[this.storageIdx] || this.storages[0]).label;
    },
    sortItems() {
      return [{ text: "Name A-Z", value: "name" }, { text: "Newest first", value: "date:desc" }, { text: "Oldest first", value: "date:asc" }, { text: "Largest first", value: "size:desc" }];
    },
    hasLegacy() {
      return ["server", "s3"].includes(this.storage) && this.folders.some((f) => f.legacy && f.parent === "");
    },
    kids() {
      const m = {};
      this.folders.forEach((f) => (m[f.parent] = m[f.parent] || []).push(f));
      return m;
    },
    visible() {
      const out = [];
      const walk = (parent, depth) =>
        (this.kids[parent] || []).forEach((f) => {
          const hasKids = !!(this.kids[f.path] || []).length;
          out.push({ ...f, depth, hasKids });
          if (hasKids && this.open[f.path]) walk(f.path, depth + 1);
        });
      walk("", 0);
      return out;
    },
    crumbs() {
      const parts = this.path ? this.path.split("/") : [];
      return parts.map((p, i) => ({ name: p, path: parts.slice(0, i + 1).join("/") }));
    },
  },
  watch: {
    storageIdx() {
      this.path = "";
      this.q = "";
      this.searching = false;
      this.open = {};
      this.loadTree();
    },
  },
  created() {
    this.loadTree();
  },
  beforeDestroy() {
    clearTimeout(this.timer);
  },
  methods: {
    size: (n) => bytes(n),
    when: (v) => (v ? formatDateTime(v) : "-"),
    icon: (s) => ICONS[s] || "mdi-database",
    fileIcon(f) {
      const e = String(f.ext || "").toLowerCase();
      if (["jpg", "jpeg", "png", "gif", "bmp", "webp"].includes(e)) return "mdi-file-image-outline";
      if (["mp4", "mov", "avi", "mkv", "webm"].includes(e)) return "mdi-file-video-outline";
      if (e === "pdf") return "mdi-file-pdf-box";
      if (["zip", "rar", "7z"].includes(e)) return "mdi-folder-zip-outline";
      return "mdi-file-outline";
    },
    sortParams() {
      const [s, d] = String(this.sort).split(":");
      return { sort: s, dir: d || "asc" };
    },
    async loadTree() {
      this.loadingTree = true;
      this.error = "";
      try {
        const r = await api().get("file-manager/tree", { params: { storage: this.storage }, ...quiet });
        this.folders = r.data.folders || [];
        this.root = r.data.root || this.root;
        if (r.data.storages) this.storages = r.data.storages;
        // open the top folder so the request folders show at once
        const top = this.folders.filter((f) => f.parent === "");
        top.forEach((f) => this.$set(this.open, f.path, true));
        if (this.path && !this.folders.some((f) => f.path === this.path)) this.path = "";
      } catch (e) {
        this.folders = [];
        this.error = apiMessage(e, "The folders could not be loaded.");
      }
      this.loadingTree = false;
      this.loadContents(1);
    },
    async loadContents(page) {
      const my = ++this.seq;
      this.page = typeof page === "number" ? page : this.page;
      this.loading = true;
      try {
        const r = await api().get("file-manager/contents", { params: { storage: this.storage, path: this.path, q: this.searching ? this.q : "", page: this.page, per_page: 50, ...this.sortParams() }, ...quiet });
        if (my !== this.seq) return;
        this.files = r.data.files || [];
        this.subfolders = r.data.folders || [];
        this.meta = r.data.meta || { total: 0, last_page: 1 };
        this.error = "";
      } catch (e) {
        if (my !== this.seq) return;
        this.files = [];
        this.subfolders = [];
        this.error = apiMessage(e, "The files could not be loaded.");
      }
      if (my === this.seq) this.loading = false;
    },
    go(path) {
      this.searching = false;
      this.q = "";
      this.path = path;
      if (path) {
        // open every parent so the selected folder shows in the tree
        const parts = path.split("/");
        for (let i = 1; i < parts.length; i++) this.$set(this.open, parts.slice(0, i).join("/"), true);
        this.$set(this.open, path, true);
      }
      this.loadContents(1);
    },
    open_(d) {
      this.go(d.path);
    },
    expand(n, force) {
      if (!n.hasKids) return;
      this.$set(this.open, n.path, typeof force === "boolean" ? force : !this.open[n.path]);
    },
    onSearch() {
      clearTimeout(this.timer);
      this.timer = setTimeout(() => {
        const t = String(this.q || "").trim();
        this.searching = t.length > 0;
        this.loadContents(1);
      }, 300);
    },
    clearSearch() {
      this.q = "";
      this.searching = false;
      this.loadContents(1);
    },
    async reorganize() {
      this.moving = true;
      try {
        const plan = (await api().post("storage-files/reorganize", { storage: this.storage, dry_run: true }, quiet)).data;
        if (!plan.to_move) {
          this.$toasted.info("Nothing to move" + (plan.skipped ? ": " + plan.skipped + " file(s) belong to uploads still running or to another layout." : "."), { position: "top-center" }).goAway(5000);
          return;
        }
        const esc = (t) => String(t == null ? "" : t).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
        const eg = (plan.examples || []).slice(0, 5).map((e) => "<div style='font-size:12px;overflow-wrap:anywhere'>" + esc(e.from) + " &rarr; <b>" + esc(e.to) + "</b></div>").join("");
        const r = await this.$swal.fire({
          title: "Move " + plan.to_move + " file" + (plan.to_move === 1 ? "" : "s") + "?",
          html: "They are moved on " + esc(this.storageLabel) + " into their request folders and keep working everywhere. Each move is logged." + '<div style="text-align:left;margin-top:10px">' + eg + "</div>",
          icon: "question",
          showCancelButton: true,
          confirmButtonText: "Move files",
        });
        if (!r.isConfirmed) return;
        const done = (await api().post("storage-files/reorganize", { storage: this.storage, dry_run: false }, quiet)).data;
        const bad = (done.failed || []).length;
        (bad ? this.$toasted.error : this.$toasted.success)(done.moved + " file(s) moved" + (bad ? ", " + bad + " could not be moved (see the Activity log)." : "."), { position: "top-center" }).goAway(6000);
        this.$emit("changed");
        await this.loadTree();
      } catch (e) {
        this.$toasted.error(apiMessage(e, "The files could not be moved."), { position: "top-center" }).goAway(6000);
      } finally {
        this.moving = false;
      }
    },
    async erase(f) {
      const esc = (t) => String(t == null ? "" : t).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
      const r = await this.$swal.fire({
        title: "Delete for good?",
        html: "<b>" + esc(f.file_name) + "</b> (" + esc(requestLabel(f.rq_num, f.patient)) + ") will be erased from <b>" + esc(this.storageLabel) + "</b> and removed from the system. It also leaves its request." + '<div style="margin-top:8px;color:#c62828">This cannot be undone. The file cannot be recovered.</div>',
        icon: "error",
        showCancelButton: true,
        focusCancel: true,
        confirmButtonText: "Delete for good",
        confirmButtonColor: "#c62828",
      });
      if (!r.isConfirmed) return;
      api()
        .post("results/" + f.id + "/delete", { permanent: true }, quiet)
        .then((res) => {
          this.$toasted.success(res.data.message || "File deleted for good", { position: "top-center" }).goAway(4000);
          this.$emit("changed");
          return this.loadTree();
        })
        .catch((e) => this.$toasted.error(apiMessage(e, "The file could not be deleted."), { position: "top-center" }).goAway(6000));
    },
  },
};
</script>

<style>
.fx-bar {
  gap: 10px;
}
.fx-search {
  max-width: 340px;
  min-width: 220px;
  flex: 1 1 260px;
}
.fx-sort {
  max-width: 170px;
}
.fx-body {
  display: flex;
  min-height: 420px;
  overflow: hidden;
}
.fx-tree {
  flex: 0 0 280px;
  max-width: 38%;
  border-right: 1px solid rgba(0, 0, 0, 0.1);
  overflow: auto;
  max-height: 640px;
  padding: 6px 0;
}
.fx-list {
  list-style: none;
  margin: 0;
  padding: 0;
}
.fx-node {
  display: flex;
  align-items: center;
  min-height: 32px;
  padding-right: 8px;
  cursor: pointer;
  user-select: none;
  white-space: nowrap;
}
.fx-node:hover {
  background: rgba(46, 125, 50, 0.08);
}
.fx-node:focus-visible {
  outline: 2px solid #2e7d32;
  outline-offset: -2px;
}
.fx-node--on {
  background: rgba(46, 125, 50, 0.16);
  font-weight: 600;
}
.fx-chev--none {
  visibility: hidden;
}
.fx-node__name {
  overflow: hidden;
  text-overflow: ellipsis;
  flex: 1 1 auto;
  min-width: 0;
}
.fx-node__count {
  margin-left: 6px;
  font-size: 11px;
  opacity: 0.65;
}
.fx-main {
  flex: 1 1 auto;
  min-width: 0;
  overflow: auto;
  max-height: 640px;
}
.fx-head {
  padding: 8px 12px;
  gap: 10px;
  border-bottom: 1px solid rgba(0, 0, 0, 0.08);
}
.fx-crumbs {
  font-size: 13px;
  min-width: 0;
  overflow-wrap: anywhere;
}
.fx-crumb--last {
  font-weight: 600;
  color: inherit;
  text-decoration: none;
}
.fx-folders {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  padding: 10px 12px 4px;
}
.fx-folder {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  text-align: left;
  min-width: 190px;
  max-width: 100%;
  padding: 8px 12px;
  border: 1px solid rgba(0, 0, 0, 0.12);
  border-radius: 6px;
  cursor: pointer;
}
.fx-folder:hover,
.fx-folder:focus-visible {
  border-color: #2e7d32;
  background: rgba(46, 125, 50, 0.06);
  outline: none;
}
.fx-folder__name {
  font-weight: 600;
  font-size: 13px;
  overflow-wrap: anywhere;
}
.fx-folder__meta {
  flex-basis: 100%;
  font-size: 11px;
  opacity: 0.7;
  padding-left: 32px;
}
.fx-table-wrap {
  overflow-x: auto;
}
.fx-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}
.fx-table th {
  text-align: left;
  font-size: 11px;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  opacity: 0.7;
  padding: 8px 12px;
  white-space: nowrap;
}
.fx-table td {
  padding: 6px 12px;
  border-top: 1px solid rgba(0, 0, 0, 0.06);
  vertical-align: middle;
}
.fx-name {
  overflow-wrap: anywhere;
  min-width: 160px;
}
@media (max-width: 700px) {
  .fx-body {
    flex-direction: column;
  }
  .fx-tree {
    flex-basis: auto;
    max-width: none;
    max-height: 220px;
    border-right: 0;
    border-bottom: 1px solid rgba(0, 0, 0, 0.1);
  }
  .fx-main {
    max-height: none;
  }
}
</style>
