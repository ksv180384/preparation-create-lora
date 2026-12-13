<script setup lang="ts">
import { computed, onActivated, onDeactivated, ref } from 'vue';
import {
  ArrowRight,
  Blend,
  Images,
  Layers2,
  Palette,
  RefreshCw,
  Scan,
  Shapes,
  UsersRound,
} from 'lucide-vue-next';
import { apiData } from '../../../shared/api/apiData';
import { openSession } from '../../../shared/api/session';
import EmptyState from '../../../shared/ui/EmptyState.vue';
import { coverageFields, type CollectionQuality } from '../api/collectionQuality';
import CollectionToolPanel from './CollectionToolPanel.vue';
import QualityCounts from './QualityCounts.vue';
import QualityFrameLinks from './QualityFrameLinks.vue';
import QualitySection from './QualitySection.vue';

const props = defineProps<{ collection: string }>();
const stats = ref<CollectionQuality>();
const busy = ref(false);
const failed = ref(false);
const peopleLabels: Record<string, string> = {
  single: 'Один персонаж',
  MULTIPLE_PEOPLE: 'Несколько персонажей',
  NO_PERSON: 'Без персонажей',
  needs_review: 'Нужна проверка',
  unchecked: 'Количество по умолчанию',
};
type CountRow = [string, number];
function ranked(rows: CountRow[]) {
  return rows.sort(([a, x], [b, y]) => y - x || a.localeCompare(b, 'ru', { numeric: true }));
}
const people = computed(() =>
  Object.entries(stats.value?.people ?? {}).map(
    ([key, n]): CountRow => [peopleLabels[key] ?? key, n],
  ),
);
const sizes = computed(() => ranked(Object.entries(stats.value?.resolutions ?? {})));
const tags = computed(() => {
  const groups = new Map<string, CountRow[]>();
  for (const [label, count] of Object.entries(stats.value?.coverage ?? {})) {
    const split = label.indexOf(' · ');
    const group = split < 0 ? 'Другие признаки' : label.slice(0, split);
    const value = split < 0 ? label : label.slice(split + 3);
    const entries = groups.get(group) ?? [];
    entries.push([value, count]);
    groups.set(group, entries);
  }
  return [...groups].map(([key, entries]) => ({
    label: coverageFields[key] ?? key,
    rows: ranked(entries),
  }));
});
const peopleLinks = computed(() =>
  (stats.value?.people_to_review ?? []).map(({ asset, name }) => ({
    id: asset,
    name,
    to: { name: 'person-review', params: { collection: props.collection, asset } },
  })),
);
const pendingLinks = computed(() =>
  (stats.value?.pending_outpaints ?? []).map(({ item, name, draft }) => ({
    id: item,
    name,
    to: {
      name: 'drafts',
      params: { collection: props.collection },
      query: { draft, item },
      hash: '#background',
    },
  })),
);
const analysisLink = computed(() => ({
  name: 'gallery',
  params: { collection: props.collection },
  hash: '#analysis',
}));
let request = 0;
async function refresh() {
  const current = ++request;
  busy.value = true;
  failed.value = false;
  try {
    await openSession();
    const result = await apiData<CollectionQuality>('collections/' + props.collection + '/quality');
    if (current === request) {
      stats.value = result;
    }
  } catch {
    if (current === request) {
      failed.value = true;
    }
  } finally {
    if (current === request) {
      busy.value = false;
    }
  }
}
onActivated(refresh);
onDeactivated(() => {
  request++;
});
</script>
<template>
  <CollectionToolPanel
    title="Качество коллекции"
    description="Сводка по всем исходникам коллекции. Поиск и фильтры галереи на показатели не влияют."
  >
    <template #actions>
      <button
        type="button"
        class="secondary"
        :disabled="busy"
        @click="refresh"
      >
        <RefreshCw
          :size="15"
          aria-hidden="true"
        />{{ busy ? 'Обновляем…' : 'Обновить' }}
      </button>
    </template>
    <p
      v-if="failed"
      class="error"
      role="alert"
    >
      {{
        stats
          ? 'Не удалось обновить сводку. Показаны последние загруженные данные.'
          : 'Не удалось загрузить сводку.'
      }}
      Нажмите «Обновить», чтобы попробовать снова.
    </p>
    <p
      v-if="!stats && busy"
      role="status"
    >
      Загружаем данные коллекции…
    </p>
    <EmptyState
      v-else-if="stats && !stats.assets"
      :icon="Images"
      title="В коллекции пока нет исходников"
      description="Добавьте изображения в галерею. Здесь появятся их размеры и результаты проверок."
    >
      <RouterLink
        class="secondary"
        :to="{ name: 'gallery', params: { collection } }"
        >Открыть галерею</RouterLink
      >
    </EmptyState>
    <div
      v-else-if="stats"
      class="quality"
    >
      <div class="checks">
        <QualitySection
          title="Персонажи в кадре"
          :icon="UsersRound"
        >
          <QualityCounts :rows="people" />
          <p
            v-if="stats.people.unchecked"
            class="note"
          >
            Значение по умолчанию — один персонаж. Оно действует, пока нет уточнённого количества.
          </p>
          <QualityFrameLinks :links="peopleLinks" />
        </QualitySection>
        <QualitySection
          title="Дорисовка фона"
          :icon="Palette"
        >
          <div class="major">
            <strong>{{ stats.generated_assets }}</strong
            ><span>из {{ stats.assets }} исходников</span>
          </div>
          <p>Получили хотя бы одну принятую дорисовку.</p>
          <div
            class="pending"
            :class="{ attention: stats.pending_generation_reviews > 0 }"
          >
            <span>Варианты на проверке</span><strong>{{ stats.pending_generation_reviews }}</strong>
          </div>
          <QualityFrameLinks :links="pendingLinks" />
        </QualitySection>
        <QualitySection
          title="Дубли и похожие кадры"
          :icon="Layers2"
        >
          <QualityCounts :rows="[['Пары одинаковых файлов', stats.exact_pairs]]" />
          <QualityCounts
            v-if="stats.quality_checked_assets >= 2"
            :rows="[['Пары похожих кадров', stats.similar_pairs]]"
          />
          <p v-if="!stats.quality_checked_assets">
            Похожесть кадров ещё не оценена. В анализе кадров выберите «Качество и дубли».
          </p>
          <p v-else>
            Проверено для поиска похожих кадров — {{ stats.quality_checked_assets }} из
            {{ stats.assets }}.<template v-if="stats.quality_checked_assets === 1">
              Для сравнения нужны хотя бы два.</template
            >
          </p>
          <RouterLink
            class="action"
            :to="{
              ...analysisLink,
              hash: stats.quality_checked_assets >= 2 ? '#analysis-pairs' : '#analysis-checks',
            }"
            >{{
              stats.quality_checked_assets >= 2 ? 'К сравнению кадров' : 'К проверкам коллекции'
            }}
            <ArrowRight
              :size="14"
              aria-hidden="true"
          /></RouterLink>
        </QualitySection>
      </div>
      <div class="details-grid">
        <QualitySection
          title="Размеры исходников"
          :icon="Scan"
        >
          <p>Ширина × высота в пикселях до обрезки. Справа — число исходников каждого размера.</p>
          <QualityCounts
            :rows="sizes"
            :limit="3"
            :total="stats.assets"
          />
        </QualitySection>
        <QualitySection
          title="Разнообразие кадров"
          :icon="Shapes"
        >
          <template v-if="tags.length">
            <p>
              Количество исходников с каждой меткой. Один кадр может участвовать в нескольких
              группах.
            </p>
            <div class="tags">
              <div
                v-for="group in tags"
                :key="group.label"
              >
                <h4>{{ group.label }}</h4>
                <QualityCounts
                  :rows="group.rows"
                  :limit="3"
                />
              </div>
            </div>
          </template>
          <div
            v-else
            class="no-tags"
          >
            <Blend
              :size="22"
              aria-hidden="true"
            />
            <div>
              <strong>У кадров пока нет меток</strong>
              <p>
                Добавьте план, ракурс, позу, одежду или фон через «Метки кадра» в таблице анализа.
              </p>
            </div>
          </div>
          <RouterLink
            class="action"
            :to="{ ...analysisLink, hash: '#analysis-tags' }"
            >К разметке кадров
            <ArrowRight
              :size="14"
              aria-hidden="true"
          /></RouterLink>
        </QualitySection>
      </div>
    </div>
  </CollectionToolPanel>
</template>
<style scoped>
.quality {
  container-type: inline-size;
  display: grid;
  gap: 14px;
}
.checks,
.details-grid {
  display: grid;
  align-items: start;
  gap: 12px;
}
.checks {
  grid-template-columns: repeat(3, minmax(0, 1fr));
  align-items: stretch;
}
.details-grid {
  grid-template-columns: repeat(2, minmax(0, 1fr));
}
.quality p {
  margin: 0;
  line-height: 1.48;
  color: var(--muted);
  font-size: 0.85rem;
}
.major {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 7px;
  color: var(--muted);
  font-size: 0.85rem;
}
.major strong {
  color: #41354f;
  font-size: 2rem;
  line-height: 1;
  font-variant-numeric: tabular-nums;
}
.major + p {
  margin-top: -6px;
}
.pending {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 9px 11px;
  background: #f5f4f7;
  border-radius: 8px;
  color: #57515d;
  font-size: 0.83rem;
}
.attention {
  background: #fff3dc;
  color: #714d15;
}
a.action {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  align-self: flex-start;
  margin-top: auto;
  font-size: 0.84rem;
  font-weight: 600;
  color: #694485;
  text-decoration: none;
}
a.action:hover {
  text-decoration: underline;
}
.no-tags {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 13px;
  background: #f7f5fa;
  border-radius: 9px;
}
.no-tags svg {
  color: #87729b;
  flex: none;
}
.no-tags strong,
h4 {
  font-size: 0.87rem;
}
.no-tags p {
  margin-top: 5px;
}
.tags {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(150px, 100%), 1fr));
  align-items: start;
  gap: 15px;
}
h4 {
  margin: 0 0 8px;
}
.error {
  background: #fff0ef;
  border-radius: 8px;
  padding: 10px 14px;
  color: #903e36;
}
@container (max-width: 720px) {
  .checks {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .checks > :last-child {
    grid-column: 1 / -1;
  }
}
@container (max-width: 490px) {
  .checks,
  .details-grid {
    grid-template-columns: 1fr;
  }
}
</style>
