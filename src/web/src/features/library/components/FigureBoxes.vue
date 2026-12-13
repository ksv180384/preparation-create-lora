<script setup lang="ts">
import type { Figure } from '../api/yoloe';
defineProps<{ figures: Figure[]; selected?: number }>();
const emit = defineEmits<{ select: [index: number] }>();
</script>
<template>
  <button
    v-for="(hit, i) in figures"
    :key="i"
    class="box"
    type="button"
    :class="{ selected: i === selected }"
    :aria-label="'Выбрать фигуру ' + (i + 1)"
    :aria-pressed="selected === undefined ? undefined : i === selected"
    :style="{
      left: hit.box[0] * 100 + '%',
      top: hit.box[1] * 100 + '%',
      width: (hit.box[2] - hit.box[0]) * 100 + '%',
      height: (hit.box[3] - hit.box[1]) * 100 + '%',
    }"
    @click="emit('select', i)"
  >
    <b>{{ i + 1 }}</b>
  </button>
</template>
<style scoped>
.box {
  position: absolute;
  border: 2px dashed white;
  box-shadow: 0 0 0 1px #282534;
  padding: 0;
  background: transparent;
}
.box.selected {
  border: 3px solid #f6cc5c;
}
.box b {
  position: absolute;
  top: 0;
  left: 0;
  padding: 4px 6px;
  background: #282534;
  color: white;
  line-height: 1;
  font-size: 0.8rem;
}

.box:focus-visible {
  outline: 3px solid #e6c1ff;
  outline-offset: 2px;
}
</style>
