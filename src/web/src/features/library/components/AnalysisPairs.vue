<script setup lang="ts">
import { computed, ref } from 'vue';
import { CopyCheck } from 'lucide-vue-next';
import type { AnalysisFrame, DuplicatePair } from '../api/collectionAnalysis';
import AnalysisThumbnail from './AnalysisThumbnail.vue';
import EmptyState from '../../../shared/ui/EmptyState.vue';
const props = defineProps<{ frames: AnalysisFrame[]; pairs: DuplicatePair[] }>();
const emit = defineEmits<{ frame: [id: string]; checks: [] }>();
const byId = computed(() => new Map(props.frames.map((f) => [f.id, f])));
const checked = computed(() => props.frames.filter((f) => f.cv_quality).length);
const limit = ref(6);
</script>
<template>
  <section
    class="pair-section"
    aria-label="Пары дублей"
  >
    <h3>Сравнение кадров</h3>
    <p>
      Проверено исходников {{ checked }} из {{ frames.length }}. Одинаковые файлы совпадают целиком.
      У похожей пары стоит сравнить детали и позу.
    </p>
    <div
      v-if="pairs.length"
      class="pair-list"
    >
      <article
        v-for="pair in pairs.slice(0, limit)"
        :key="pair.first + pair.second"
      >
        <h4>{{ pair.exact ? 'Одинаковые файлы' : 'Похожая пара' }}</h4>
        <div class="pair">
          <button
            v-for="id in [pair.first, pair.second]"
            :key="id"
            type="button"
            @click="emit('frame', id)"
          >
            <AnalysisThumbnail
              :thumbnail="byId.get(id)?.thumbnail ?? null"
              contain
            /><span>{{ byId.get(id)?.name ?? id }}</span>
          </button>
        </div>
      </article>
    </div>
    <button
      v-if="pairs.length > limit"
      class="secondary"
      type="button"
      @click="limit += 6"
    >
      Показать ещё пары
    </button>
    <EmptyState
      v-if="!pairs.length"
      :icon="CopyCheck"
      :title="
        checked >= 2 ? 'Среди проверенных кадров дублей не найдено' : 'Пока нечего сравнивать'
      "
      :description="
        checked < frames.length
          ? 'Запустите «Качество и дубли», чтобы проверить остальные исходники.'
          : checked < 2
            ? 'Для сравнения нужны два исходника.'
            : undefined
      "
    >
      <button
        v-if="checked < frames.length"
        class="secondary"
        type="button"
        @click="emit('checks')"
      >
        К проверкам
      </button>
    </EmptyState>
  </section>
</template>
<style scoped>
h3,
h4,
p {
  margin: 0;
}
h3 {
  font-size: 1.04rem;
}
h4 {
  font-size: 0.89rem;
}
p {
  color: var(--muted);
  font-size: 0.85rem;
  line-height: 1.5;
  margin: 5px 0 15px;
}
.pair-list {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(270px, 100%), 1fr));
  gap: 10px;
  margin-bottom: 12px;
}
article {
  padding: 14px;
  border: 1px solid var(--line);
  border-radius: 12px;
}
.pair {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
  margin-top: 8px;
}
.pair button {
  min-width: 0;
  display: grid;
  gap: 5px;
  align-content: start;
  padding: 5px;
  text-align: left;
  background: #faf9fb;
  border: 1px solid var(--line);
  border-radius: 8px;
  color: #604378;
  font-size: 0.81rem;
  overflow-wrap: anywhere;
  cursor: pointer;
}
.pair button:hover {
  border-color: #a389b6;
}
.analysis-thumb {
  height: 105px;
}
</style>
