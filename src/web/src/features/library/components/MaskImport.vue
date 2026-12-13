<script setup lang="ts">
import { ref, watch } from 'vue';
import MaskFileField from './MaskFileField.vue';
import ContextHint from '../../../shared/ui/ContextHint.vue';
defineProps<{ disabled: boolean }>();
const emit = defineEmits<{ import: [file: File] }>();
const file = ref<File | null>(null);
watch(file, (value) => {
  if (value) {
    emit('import', value);
  }
});
</script>
<template>
  <details class="mask-extra">
    <summary>Загрузка маски из PNG</summary>
    <ContextHint title="Как подготовить PNG?"
      >Размер файла в пикселях должен совпадать с нормализованным кадром. Белым отметьте защищённую
      область, чёрным — фон. Файл заменит текущую маску. К ней применится выбранный
      запас.</ContextHint
    >
    <MaskFileField
      v-model="file"
      :disabled="disabled"
    />
  </details>
</template>
<style scoped>
.mask-extra {
  margin: 13px 0 0;
  padding-top: 11px;
  border-top: 1px solid var(--line);
}
.mask-extra input {
  min-width: 0;
  max-width: 100%;
}
</style>
