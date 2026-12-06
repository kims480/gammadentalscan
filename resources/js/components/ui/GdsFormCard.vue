<template>
    <v-form ref="form" v-model="valid" class="gds-form" @submit.prevent="onSubmit">
        <div class="gds-card gds-formcard">
            <header v-if="title || $slots.header" class="gds-formcard__head">
                <v-icon v-if="icon" color="green darken-2" class="me-3">{{ icon }}</v-icon>
                <div class="gds-minw0 flex-grow-1">
                    <h2 class="gds-h2">{{ title }}</h2>
                    <div v-if="subtitle" class="gds-caption">{{ subtitle }}</div>
                </div>
                <slot name="header" />
            </header>
            <div class="gds-formcard__body">
                <v-alert v-if="errorText" type="error" dense text border="left" class="mb-4" role="alert">{{ errorText }}</v-alert>
                <slot name="error" />
                <slot />
            </div>
            <slot name="actions">
                <gds-form-actions
                    v-if="showActions"
                    :loading="loading"
                    :disabled="disabled"
                    :save-text="saveText"
                    :cancel-text="cancelText"
                    @save="onSubmit"
                    @cancel="$emit('cancel')"
                />
            </slot>
        </div>
    </v-form>
</template>

<script>
import GdsFormActions from "./GdsFormActions.vue";
import { friendlyError } from "@/utils/friendlyError";

export default {
    name: "GdsFormCard",
    components: { GdsFormActions },
    props: {
        title: { type: String, default: "" },
        subtitle: { type: String, default: "" },
        icon: { type: String, default: "" },
        loading: Boolean,
        disabled: Boolean,
        error: { default: null }, // string | axios error -> inline alert (via friendlyError)
        showActions: { type: Boolean, default: true },
        saveText: { type: String, default: "Save" },
        cancelText: { type: String, default: "Cancel" },
        watchDirty: { default: null }, // pass the form model object; emits `dirty` (boolean) when it differs from the clean snapshot
        guardLeave: Boolean // also warn on browser close/reload while dirty
    },
    data() {
        return { valid: true, snapshot: null, isDirty: false };
    },
    computed: {
        errorText() {
            if (!this.error) return "";
            return typeof this.error === "string" ? this.error : friendlyError(this.error);
        }
    },
    watch: {
        watchDirty: {
            deep: true,
            handler() {
                this.checkDirty();
            }
        }
    },
    mounted() {
        this.reset();
        window.addEventListener("beforeunload", this.onBeforeUnload);
    },
    beforeDestroy() {
        window.removeEventListener("beforeunload", this.onBeforeUnload);
    },
    methods: {
        ser() {
            try {
                return JSON.stringify(this.watchDirty);
            } catch (e) {
                return "";
            }
        },
        /** Call (via ref) after a successful save, or after the model finished loading, to mark current values clean. */
        reset() {
            this.snapshot = this.ser();
            this.setDirty(false);
        },
        checkDirty() {
            if (this.watchDirty === null) return;
            this.setDirty(this.ser() !== this.snapshot);
        },
        setDirty(v) {
            if (v !== this.isDirty) {
                this.isDirty = v;
                this.$emit("dirty", v);
            }
        },
        onBeforeUnload(e) {
            if (this.guardLeave && this.isDirty) {
                e.preventDefault();
                e.returnValue = "";
            }
        },
        validate() {
            return this.$refs.form.validate();
        },
        onSubmit() {
            if (this.loading || this.disabled) return;
            if (!this.validate()) {
                this.$nextTick(() => {
                    const el = this.$el.querySelector(".v-input.error--text");
                    if (el && el.scrollIntoView) el.scrollIntoView({ block: "center", behavior: "smooth" });
                });
                return;
            }
            this.$emit("submit");
        }
    }
};
</script>
