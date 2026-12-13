<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Diamond } from 'lucide-vue-next';
import AppSelect from '../../../shared/ui/AppSelect.vue';
import AiToolkitField from './AiToolkitField.vue';
import { panelsForModel, toolkitModels } from './aiToolkitModels';

const route = useRoute();
const router = useRouter();
const model = computed(() => {
  const id = route.query.model;
  return id === undefined ? toolkitModels[0] : toolkitModels.find((entry) => entry.id === id);
});
const panels = computed(() => (model.value ? panelsForModel(model.value) : []));

function chooseModel(id: string | undefined) {
  if (id) {
    void router.replace({ query: { ...route.query, model: id }, hash: '#ai-toolkit' });
  }
}
</script>
<template>
  <div class="toolkit-guide">
    <ol>
      <li>
        Распакуйте ZIP студии или откройте свой датасет. Скопируйте пары файлов в отдельную папку
        внутри каталога датасетов AI Toolkit, например <code>datasets/my_lora/</code>. Изображение и
        подпись в UTF-8 должны иметь общее имя, например <code>frame_001.png</code> и
        <code>frame_001.txt</code>. Проверьте несколько подписей в разделе Datasets.
      </li>
      <li>
        Откройте New Job, задайте имя обучения и выберите LoRA. В Target Dataset выберите свою
        папку. При настройке через YAML задайте <code>datasets[0].folder_path</code> как абсолютный
        путь к этой папке в среде тренера и укажите <code>caption_ext: txt</code>.
      </li>
    </ol>
    <label class="model-picker">
      Модель для обучения
      <AppSelect
        :model-value="model?.id ?? ''"
        @update:model-value="chooseModel"
      >
        <option
          value=""
          disabled
        >
          Выберите модель
        </option>
        <option
          v-for="entry in toolkitModels"
          :key="entry.id"
          :value="entry.id"
        >
          {{ entry.preset }}
        </option>
      </AppSelect>
    </label>
    <template v-if="model">
      <p>
        В New Job выберите <strong>LoRA Trainer</strong> и перенесите в форму стартовые значения для
        <strong>{{ model.preset }}</strong
        >. В YAML этой архитектуре соответствует <code>model.arch: {{ model.arch }}</code
        >.
      </p>
      <p>{{ model.note }}</p>
      <p class="legend">
        <Diamond
          :size="12"
          aria-hidden="true"
        />
        Ромбом отмечены поля, значение или доступность которых зависит от модели. Нажмите «?», чтобы
        узнать, что меняет параметр.
      </p>
      <div
        :key="model.id"
        class="panels"
      >
        <section
          v-for="panel in panels"
          :key="panel.title"
          class="toolkit-panel"
          :class="{ wide: panel.wide }"
        >
          <h3>{{ panel.title }}</h3>
          <div class="panel-columns">
            <dl
              v-for="(column, index) in panel.columns"
              :key="index"
            >
              <AiToolkitField
                v-for="field in column"
                :key="field.label"
                v-bind="field"
              />
            </dl>
          </div>
        </section>
      </div>
      <p>
        Если у набора есть триггерное слово, используйте его из TXT в контрольном промпте. Нажмите
        Create Job и запустите задание в Training Queue. Сравните сохранения LoRA на одном промпте и
        seed. При выключенной генерации превью это можно сделать после обучения.
      </p>
      <p class="sources">
        <a
          :href="model.source"
          target="_blank"
          rel="noopener noreferrer"
          >Параметры AI Toolkit</a
        >
        <a
          :href="'https://huggingface.co/' + model.checkpoint"
          target="_blank"
          rel="noopener noreferrer"
          >Страница весов</a
        >
        <a
          href="https://github.com/ostris/ai-toolkit/blob/main/ui/src/app/jobs/new/SimpleJob.tsx"
          target="_blank"
          rel="noopener noreferrer"
          >Поля формы New Job</a
        >
      </p>
    </template>
    <p v-else>
      Пары изображение–TXT можно использовать с любой моделью из списка. Выберите целевую модель,
      чтобы увидеть её параметры.
    </p>
  </div>
</template>
<style scoped>
.toolkit-guide {
  color: #433c48;
  line-height: 1.6;
  overflow-wrap: anywhere;
  container-type: inline-size;
}
.toolkit-guide ol {
  padding-inline-start: 1.35rem;
}
.toolkit-guide li + li {
  margin-top: 8px;
}
.model-picker {
  display: grid;
  gap: 5px;
  width: fit-content;
  max-width: 100%;
  font-weight: 600;
}
.legend {
  color: #604383;
  font-size: 0.88rem;
}
.legend svg {
  fill: currentColor;
  margin-inline-end: 4px;
}
.panels {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 8px;
}
.toolkit-panel {
  min-width: 0;
  background: #242128;
  color: white;
  padding: 12px;
  border-radius: 9px;
}
.toolkit-panel.wide {
  grid-column: 1 / -1;
}
.toolkit-panel h3 {
  margin: 0 0 8px;
  color: #d3cadc;
  font-size: 0.86rem;
  line-height: 1.3;
  letter-spacing: 0.035em;
  text-transform: uppercase;
}
.panel-columns,
.panel-columns dl {
  display: grid;
  gap: 7px;
  align-content: start;
  min-width: 0;
  margin: 0;
}
.wide .panel-columns {
  grid-template-columns: repeat(auto-fit, minmax(min(135px, 100%), 1fr));
  gap: 8px 14px;
}
.sources {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 16px;
}
.sources a {
  text-decoration: underline;
}
@container (max-width: 795px) {
  .panels {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}
@container (max-width: 540px) {
  .panels {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@container (max-width: 365px) {
  .panels {
    grid-template-columns: minmax(0, 1fr);
  }
  .wide .panel-columns {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
