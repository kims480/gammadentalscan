<template>
  <span v-if="task" class="upl-local" data-test="local-task" :data-state="task.state">
    <v-btn v-if="['uploading', 'waiting'].includes(task.state)" x-small outlined color="blue-grey darken-1" data-test="local-pause" @click="pause(task)">
      <v-icon left x-small>mdi-pause</v-icon> Pause
    </v-btn>
    <v-btn v-if="['paused', 'failed', 'canceled'].includes(task.state)" x-small outlined color="primary" data-test="local-resume" @click="resume(task)">
      <v-icon left x-small>mdi-play</v-icon> {{ task.state === "canceled" ? "Start again" : "Resume" }}
    </v-btn>
    <span v-if="info" class="gds-caption ml-1 upl-local__info">{{ info }}</span>
  </span>
</template>

<script>
import { taskFor, pause, resume, speedText } from "@/services/uploadManager";

// Pause / Resume for an upload that is running in THIS browser (the engine holds the file). Other people's uploads and
// uploads of a closed tab have no local task, so nothing shows.
export default {
  name: "LocalTaskControls",
  props: { job: { type: Object, required: true } },
  computed: {
    task() {
      return taskFor(this.job.id);
    },
    info() {
      const t = this.task;
      if (!t) return "";
      if (t.state === "uploading") return speedText(t);
      if (t.state === "waiting" || t.state === "paused") return t.note || "";
      return "";
    },
  },
  methods: { pause, resume },
};
</script>
