<script setup lang="ts">
import { computed } from 'vue';
import { ArrowUpRight, BadgeAlert, Bookmark, ScanFace, Tags } from 'lucide-vue-next';
import type { AnalysisFrame } from '../api/collectionAnalysis';
import { frameAttention } from '../api/collectionAnalysis';
import AnalysisThumbnail from './AnalysisThumbnail.vue';
import PersonReview from './PersonReview.vue';
import SimilarityReview from './SimilarityReview.vue';
import CoverageTags from './CoverageTags.vue';
import YoloeMask from './YoloeMask.vue';
import ContextHint from '../../../shared/ui/ContextHint.vue';
const props = defineProps<{ collection: string; frame: AnalysisFrame; frames: AnalysisFrame[] }>();
const tool = defineModel<'people' | 'reference' | 'tags' | ''>('tool', { required: true });
const emit = defineEmits<{ refresh: [] }>();
const tools = [
  { id: 'people', title: 'Персонажи', icon: ScanFace },
  { id: 'reference', title: 'Эталон и сходство', icon: Bookmark },
  { id: 'tags', title: 'Метки кадра', icon: Tags },
] as const;
const attention = computed(() => frameAttention(props.frame));
const detector = computed(() => (props.frame.cv_yoloe ? 'YOLOE' : 'NanoDet'));
const measures = computed(() => {
  const { cv_quality: quality, cv_people: detection, person } = props.frame;
  return [
    {
      label: 'Размер исходника',
      value: quality ? quality.width + ' × ' + quality.height : 'Нет измерения',
    },
    {
      label: 'Резкость',
      value: quality
        ? quality.sharpness.toLocaleString('ru', { maximumFractionDigits: 2 })
        : 'Нет измерения',
    },
    {
      label: 'Указано персонажей',
      value: String(person.count ?? 1),
      note: person.corrected ? 'Введено вручную' : 'По умолчанию',
    },
    {
      label: 'Нашёл детектор',
      value: detection ? String(detection.count ?? 'Не определено') : 'Нет результата',
      note: detection
        ? detector.value + ' · уверенность ' + Math.round(detection.confidence * 100) + ' %'
        : '',
    },
  ];
});
</script>
<template>
  <article
    class="frame-detail"
    :aria-label="'Результат для ' + frame.name"
  >
    <header class="frame-heading">
      <h4>{{ frame.name }}</h4>
      <RouterLink :to="{ name: 'viewer', params: { collection, asset: frame.id }, hash: '#mask' }"
        >Рабочее окно
        <ArrowUpRight
          :size="14"
          aria-hidden="true"
      /></RouterLink>
    </header>
    <div class="frame-overview">
      <AnalysisThumbnail
        :thumbnail="frame.thumbnail"
        :name="frame.name"
        contain
      />
      <dl class="measures">
        <div
          v-for="measure in measures"
          :key="measure.label"
        >
          <dt>{{ measure.label }}</dt>
          <dd>{{ measure.value }}</dd>
          <dd
            v-if="measure.note"
            class="measure-note"
          >
            {{ measure.note }}
          </dd>
        </div>
      </dl>
    </div>
    <ContextHint title="Как читать показатели?"
      >Размер и резкость даёт проверка «Качество и дубли». Более высокое значение резкости означает
      более выраженные границы. Уверенность относится к подсчёту детектора. В рабочем окне у кадра
      по умолчанию указан один персонаж.</ContextHint
    >
    <button
      v-if="attention"
      type="button"
      class="attention"
      @click="tool = frame.person.decision === 'needs_review' ? 'people' : 'reference'"
    >
      <BadgeAlert
        :size="16"
        aria-hidden="true"
      />{{ attention }} <span aria-hidden="true">→</span>
    </button>
    <nav
      class="frame-tools"
      aria-label="Действия с выбранным кадром"
    >
      <button
        v-for="entry in tools"
        :key="entry.id"
        type="button"
        :aria-expanded="tool === entry.id"
        @click="tool = tool === entry.id ? '' : entry.id"
      >
        <component
          :is="entry.icon"
          :size="15"
          aria-hidden="true"
        />{{ entry.title }}
      </button>
    </nav>
    <div
      v-show="tool === 'people'"
      class="tool-panel"
    >
      <PersonReview
        expanded
        :id="frame.id"
        :version="frame.version"
        :decision="frame.person"
        :boxes="frame.cv_people?.boxes ?? []"
        :thumbnail="frame.thumbnail"
        @changed="emit('refresh')"
        @conflict="emit('refresh')"
      />
      <div
        v-if="frame.cv_yoloe?.boxes.length"
        class="masks"
      >
        <h5>Маски найденных фигур</h5>
        <YoloeMask
          v-for="(_, index) in frame.cv_yoloe.boxes"
          :key="frame.cv_yoloe.analysis_key + index"
          :asset="frame.id"
          :analysis-key="frame.cv_yoloe.analysis_key"
          :instance="index"
          @changed="emit('refresh')"
        />
      </div>
    </div>
    <div
      v-show="tool === 'reference'"
      class="tool-panel"
    >
      <SimilarityReview
        :frame="frame"
        :frames="frames"
        @changed="emit('refresh')"
      />
    </div>
    <div
      v-show="tool === 'tags'"
      class="tool-panel"
    >
      <CoverageTags
        :id="frame.id"
        :version="frame.version"
        :tags="frame.coverage_tags"
        @changed="emit('refresh')"
      />
    </div>
  </article>
</template>
<style scoped>
.frame-detail {
  min-width: 0;
  align-self: start;
  border: 1px solid var(--line);
  border-radius: 14px;
  padding: clamp(14px, 2vw, 22px);
  background: #fff;
}
.frame-heading,
.frame-heading a,
.attention,
.frame-tools,
.frame-tools button {
  display: flex;
  align-items: center;
  gap: 7px;
}
.frame-heading {
  justify-content: space-between;
  align-items: baseline;
  flex-wrap: wrap;
  margin-bottom: 15px;
}
h4,
h5 {
  margin: 0;
  overflow-wrap: anywhere;
  line-height: 1.35;
}
h4 {
  font-size: 1.08rem;
}
.frame-heading a {
  color: var(--violet);
  font-size: 0.82rem;
  font-weight: 600;
  text-decoration: none;
}
.frame-heading a:hover {
  text-decoration: underline;
}
.frame-overview {
  display: grid;
  grid-template-columns: minmax(90px, 0.68fr) minmax(0, 1.45fr);
  gap: 14px;
  align-items: stretch;
}
.frame-overview > .analysis-thumb {
  min-height: 145px;
  max-height: 215px;
  background: #efeef2;
}
.measures {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  align-content: center;
  gap: 14px 8px;
  margin: 0;
}
dt,
.measure-note {
  font-size: 0.78rem;
  color: var(--muted);
}
dd {
  margin: 3px 0 0;
  font-size: 1.01rem;
  font-weight: 650;
  overflow-wrap: anywhere;
  font-variant-numeric: tabular-nums;
}
.measure-note {
  font-weight: 400;
}
.frame-detail :deep(.context-hint) {
  margin: 5px 0;
}
.attention {
  margin: 0 0 10px;
  padding: 8px 11px;
  border: 1px solid #e6cf9a;
  border-radius: 8px;
  color: #794e0d;
  background: #fff5df;
  font-size: 0.81rem;
  font-weight: 600;
  cursor: pointer;
}
.frame-tools {
  flex-wrap: wrap;
  gap: 5px;
  padding-top: 12px;
  border-top: 1px solid var(--line);
}
.frame-tools button {
  min-height: 34px;
  padding: 5px 9px;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: white;
  color: #50445c;
  font-size: 0.82rem;
  cursor: pointer;
}
.frame-tools button[aria-expanded='true'] {
  background: #f1eaf8;
  border-color: #c8b3db;
  color: #573471;
}
.tool-panel {
  padding-top: 14px;
  overflow-wrap: anywhere;
}
.masks {
  display: grid;
  gap: 8px;
  margin-top: 12px;
}
@container (max-width: 430px) {
  .frame-overview {
    grid-template-columns: 1fr;
  }
  .frame-overview > .analysis-thumb {
    height: 165px;
  }
  .measures {
    gap: 12px;
  }
}
</style>
