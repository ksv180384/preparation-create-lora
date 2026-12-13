<script setup lang="ts">
import { notify } from '../../../shared/ui/toasts';
import { ScanLine } from 'lucide-vue-next';
import { computed } from 'vue';
import { marginForOutpaint, needsOutpaint, type FrameCrop } from './cropFrame';
import { useMaskCropTools } from './maskCropTools';
const props = defineProps<{ frame: FrameCrop }>();
const { outpaintDialog, edgeConflict, maskBounds, blockedSides, update, setGuide } =
  useMaskCropTools();
const maxMargin = computed(() =>
  maskBounds.value ? marginForOutpaint(props.frame, maskBounds.value) : null,
);
const suggestion = computed(() => edgeConflict.value?.suggestion);
const resize = computed(
  () =>
    suggestion.value &&
    (suggestion.value[2] !== props.frame.rect[2] || suggestion.value[3] !== props.frame.rect[3]),
);
function showFrame() {
  setGuide(true);
  outpaintDialog.value?.close();
}
function adjustFrame() {
  const rect = suggestion.value;
  if (!rect) {
    return;
  }
  update(rect);
  notify(
    needsOutpaint(props.frame.source, rect)
      ? 'Рамка скорректирована. Проверьте композицию и нажмите «Дорисовать фон».'
      : 'Рамка целиком внутри исходника. Кадр можно посмотреть во вкладке «Результат».',
    'success',
  );
  showFrame();
}
</script>
<template>
  <div
    v-if="edgeConflict"
    class="edge-help"
  >
    <h3 role="status">
      <ScanLine
        :size="18"
        aria-hidden="true"
      />Дорисовка недоступна {{ blockedSides }}.
    </h3>
    <p v-if="maxMargin !== null">
      Края касается только защитный запас. Чтобы оставить рамку на месте, в боковой панели раскройте
      «Защитный запас» и задайте отступ
      {{ maxMargin === 0 ? 'равным 0' : 'не больше ' + maxMargin.toLocaleString('ru') }}.
    </p>
    <p v-else>
      Здесь защищённая область доходит до края исходника. Для дорисовки фону нужно место за
      силуэтом.
    </p>
    <template v-if="suggestion">
      <p>
        {{
          resize
            ? 'Можно подогнать рамку под маску. Силуэт и разрешение результата сохранятся.'
            : 'Можно сдвинуть рамку, сохранив её размер и весь силуэт.'
        }}
        {{
          needsOutpaint(frame.source, suggestion)
            ? 'Проверьте новое положение перед запуском.'
            : 'В новой рамке фон уже заполнен исходным изображением.'
        }}
      </p>
      <button
        type="button"
        class="primary"
        @click="adjustFrame"
      >
        {{ resize ? 'Подогнать рамку' : 'Сместить рамку' }}
      </button>
    </template>
    <template v-else>
      <p>
        С текущим запасом подобрать рамку для этого размера не удаётся. Можно изменить пропорции или
        разрешение во вкладке «Размер и обрезка».
      </p>
      <button
        type="button"
        class="secondary"
        @click="showFrame"
      >
        Вернуться к рамке
      </button>
    </template>
  </div>
</template>
<style scoped>
.edge-help {
  font-size: 0.86rem;
}
.edge-help h3 {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 1rem;
  margin: 0;
}
.edge-help h3 svg {
  color: #99621f;
  flex: none;
}
.edge-help p {
  color: var(--muted);
  margin: 7px 0;
  line-height: 1.5;
}
.edge-help button {
  margin-top: 5px;
  font-size: 0.82rem;
  min-height: 33px;
  border-radius: 8px;
}
</style>
