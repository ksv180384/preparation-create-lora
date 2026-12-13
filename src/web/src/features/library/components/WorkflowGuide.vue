<script setup lang="ts">
import { nextTick, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Activity, CircleHelp, List, ListChecks } from 'lucide-vue-next';
import AppSelect from '../../../shared/ui/AppSelect.vue';
import ContextHint from '../../../shared/ui/ContextHint.vue';
import { datasetGuide } from './datasetGuide';
import AiToolkitGuide from './AiToolkitGuide.vue';

const contents = [
  ...datasetGuide.map(({ id, label }) => ({ id, label })),
  { id: 'questions', label: 'Частые вопросы' },
];
const active = ref(contents[0].id);
const route = useRoute();
const router = useRouter();
const article = useTemplateRef('article');
let scroller: HTMLElement | null = null;
let sections: HTMLElement[] = [];

function updateLocation() {
  if (!scroller || !sections.length) {
    return;
  }
  const top =
    scroller.getBoundingClientRect().top +
    parseFloat(getComputedStyle(sections[0]).scrollMarginTop) +
    2;
  if (scroller.scrollHeight - scroller.clientHeight - scroller.scrollTop < 2) {
    // У последних разделов может быть одна и та же предельная позиция прокрутки.
    const target = sections.find((section) => '#' + section.id === route.hash);
    active.value =
      target && target.getBoundingClientRect().top >= top - 4
        ? target.id
        : sections[sections.length - 1].id;
    return;
  }
  let current = sections[0];
  for (const section of sections) {
    if (section.getBoundingClientRect().top > top) {
      break;
    }
    current = section;
  }
  active.value = current.id;
}
function scrollToHash(hash: string) {
  const destination = sections.find((section) => '#' + section.id === hash);
  if (destination) {
    destination.focus({ preventScroll: true });
    destination.scrollIntoView();
  } else if (!hash) {
    scroller?.scrollTo({ top: 0 });
  }
  updateLocation();
}
function goToSection(id: string | undefined) {
  if (!id) {
    return;
  }
  const hash = '#' + id;
  if (route.hash === hash) {
    scrollToHash(hash);
  } else {
    void router.push({ name: 'help', query: route.query, hash });
  }
}
watch(() => route.hash, scrollToHash, { flush: 'post' });
onMounted(async () => {
  await nextTick();
  scroller = article.value?.closest<HTMLElement>('.main-scroll') ?? null;
  sections = Array.from(article.value?.querySelectorAll<HTMLElement>('[data-guide-section]') ?? []);
  scrollToHash(route.hash);
  scroller?.addEventListener('scroll', updateLocation, { passive: true });
  window.addEventListener('resize', updateLocation);
});
onUnmounted(() => {
  scroller?.removeEventListener('scroll', updateLocation);
  window.removeEventListener('resize', updateLocation);
});
</script>
<template>
  <div class="guide-layout">
    <nav
      class="contents"
      aria-label="Оглавление руководства"
    >
      <h2>
        <List
          :size="18"
          aria-hidden="true"
        />В этом руководстве
      </h2>
      <ol class="contents-list">
        <li
          v-for="(entry, index) in contents"
          :key="entry.id"
        >
          <a
            :href="'#' + entry.id"
            :aria-current="active === entry.id ? 'location' : undefined"
            @click.exact.prevent="goToSection(entry.id)"
          >
            <span
              class="index-mark"
              aria-hidden="true"
            >
              <CircleHelp
                v-if="entry.id === 'questions'"
                :size="16"
              />
              <template v-else>{{ index + 1 }}</template>
            </span>
            {{ entry.label }}
          </a>
        </li>
      </ol>
      <label class="mobile-contents">
        <span>Перейти к разделу</span>
        <AppSelect
          :model-value="active"
          @update:model-value="goToSection"
        >
          <option
            v-for="(entry, index) in contents"
            :key="entry.id"
            :value="entry.id"
          >
            {{ entry.id === 'questions' ? entry.label : index + 1 + '. ' + entry.label }}
          </option>
        </AppSelect>
      </label>
    </nav>
    <div
      ref="article"
      class="guide-body"
    >
      <section
        v-for="(step, index) in datasetGuide"
        :key="step.id"
        :id="step.id"
        data-guide-section
        tabindex="-1"
        class="chapter"
        :aria-labelledby="step.id + '-title'"
      >
        <header class="chapter-heading">
          <span
            class="chapter-index"
            aria-hidden="true"
            >{{ index + 1 }}</span
          >
          <div>
            <p class="screen-path">{{ step.screen }}</p>
            <h2 :id="step.id + '-title'">{{ step.title }}</h2>
          </div>
        </header>
        <div class="chapter-copy">
          <AiToolkitGuide v-if="step.id === 'ai-toolkit'" />
          <p
            v-for="instruction in step.instructions"
            :key="instruction"
          >
            {{ instruction }}
          </p>
          <ContextHint
            v-if="step.detail"
            :title="step.detail.title"
            >{{ step.detail.text }}</ContextHint
          >
        </div>
      </section>
      <section
        id="questions"
        class="questions"
        data-guide-section
        tabindex="-1"
        aria-labelledby="questions-title"
      >
        <h2 id="questions-title">Частые вопросы</h2>
        <ContextHint title="Почему TXT остался без пары?">
          Проверьте имя до расширения и папку обоих файлов. Для street.jpg подойдёт street.txt в той
          же папке. Если одинаковые имена встречаются в нескольких подпапках, импортируйте их через
          «Выбрать папку», чтобы сохранить структуру.
        </ContextHint>
        <ContextHint title="Почему в экспорте меньше кадров, чем в коллекции?">
          Экспорт собирается из опубликованной версии. В неё входят только кадры с галочкой
          «Включить в набор». В черновике сравните счётчик «Включено» и список «Не включены». После
          изменения состава опубликуйте новую версию.
        </ContextHint>
        <ContextHint title="Что проверить, если обработка остановилась?">
          Откройте «Центр задач», найдите задание своей коллекции и посмотрите, на каком этапе оно
          остановилось. В «Диагностике» можно проверить доступность сервисов, очередь и свободное
          место. Для ошибки LM Studio или ComfyUI проверьте подключение в «Модельных сервисах»
          коллекции. Если сама студия недоступна, состояние контейнеров можно посмотреть командой
          <code>docker compose ps</code>.
          <div class="support-links">
            <RouterLink :to="{ name: 'jobs' }"
              ><ListChecks
                :size="16"
                aria-hidden="true"
              />Центр задач</RouterLink
            >
            <RouterLink :to="{ name: 'status' }"
              ><Activity
                :size="16"
                aria-hidden="true"
              />Диагностика</RouterLink
            >
          </div>
        </ContextHint>
      </section>
    </div>
  </div>
</template>
<style scoped>
.guide-layout {
  display: grid;
  grid-template-columns: minmax(195px, 23%) minmax(0, 1fr);
  gap: clamp(14px, 2vw, 30px);
  align-items: start;
  margin-top: 23px;
}
.contents,
.guide-body {
  min-width: 0;
  border: 1px solid var(--line);
  border-radius: 15px;
  background: white;
}
.contents {
  position: sticky;
  top: 12px;
  max-height: calc(100dvh - 100px);
  overflow: auto;
  padding: 18px 10px 10px;
}
.contents h2 {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0 7px 12px;
  font-size: 0.99rem;
}
.contents h2 svg {
  color: #745490;
}
.contents-list {
  list-style: none;
  padding: 0;
  margin: 0;
}
.contents-list li:last-child {
  border-top: 1px solid var(--line);
  margin-top: 7px;
  padding-top: 7px;
}
.contents-list a {
  display: flex;
  align-items: center;
  padding: 7px;
  gap: 9px;
  min-height: 36px;
  border-radius: 7px;
  font-size: 0.87rem;
  font-weight: 560;
  line-height: 1.3;
  color: #64596e;
}
.contents-list a:hover {
  background: #f7f4fa;
}
.contents-list a[aria-current] {
  color: #573580;
  background: #f0e9f8;
}
.index-mark {
  display: grid;
  place-items: center;
  flex: none;
  width: 21px;
  height: 21px;
  font-variant-numeric: tabular-nums;
}
.contents-list a[aria-current] .index-mark {
  border-radius: 5px;
  background: white;
}
.mobile-contents {
  display: none;
}
.chapter,
.questions {
  padding: clamp(20px, 2.4vw, 34px);
  scroll-margin-top: 14px;
}
.chapter + .chapter,
.questions {
  border-top: 1px solid #e8e2ed;
}
.chapter-heading {
  display: flex;
  align-items: center;
  gap: 13px;
}
.chapter-index {
  display: grid;
  place-items: center;
  align-self: start;
  flex: none;
  width: 38px;
  height: 40px;
  background: #eee7f6;
  color: #674491;
  border-radius: 11px;
  font-size: 1.12rem;
  font-weight: 700;
}
.screen-path {
  margin: 0 0 3px;
  font-size: 0.79rem;
  line-height: 1.4;
  font-weight: 600;
  color: #785f89;
}
.chapter h2,
.questions h2 {
  margin: 0;
  font-size: clamp(1.17rem, 1.6vw, 1.53rem);
  line-height: 1.24;
  letter-spacing: -0.025em;
}
.chapter-copy {
  max-width: 74ch;
}
#ai-toolkit .chapter-copy {
  max-width: none;
}
.chapter-copy > p {
  margin: 11px 0 0;
  line-height: 1.63;
  color: #433c48;
}
.chapter-copy :deep(.context-hint) {
  margin: 13px 0 0;
  border-inline-start: 2px solid #dacce8;
  padding-left: 10px;
}
.questions h2 {
  margin-bottom: 14px;
}
.questions :deep(.context-hint) {
  margin: 0;
  padding-block: 4px;
}
.questions :deep(.context-hint + .context-hint) {
  border-top: 1px solid var(--line);
}
.support-links {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 16px;
}
.support-links a {
  display: inline-flex;
  gap: 6px;
  align-items: center;
  min-height: 38px;
  color: #604383;
  text-decoration: underline;
  text-underline-offset: 3px;
}
@media (max-width: 900px) {
  .guide-layout {
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
  }
  .contents {
    z-index: 2;
    top: 5px;
    padding: 7px 10px;
    border-radius: 10px;
    max-height: none;
    box-shadow: 0 2px 8px #2a1d390c;
  }
  .contents h2,
  .contents-list {
    display: none;
  }
  .mobile-contents {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--muted);
  }
  .mobile-contents select {
    flex: 1;
    width: 0;
  }
  .chapter,
  .questions {
    scroll-margin-top: 65px;
  }
}
@media (max-width: 480px) {
  .guide-layout {
    margin-top: 14px;
  }
  .chapter,
  .questions {
    padding: 18px 14px;
  }
  .chapter-heading {
    gap: 9px;
  }
  .chapter-index {
    width: 29px;
    height: 32px;
    border-radius: 8px;
    font-size: 0.95rem;
  }
  .chapter-copy > p {
    font-size: 0.94rem;
  }
  .mobile-contents span {
    max-width: 65px;
  }
}
</style>
