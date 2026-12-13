<script setup lang="ts">
import { computed, useId, useTemplateRef } from 'vue';
import {
  ArrowRight,
  CheckCircle2,
  ChevronDown,
  CircleDashed,
  FolderPlus,
  Layers3,
  X,
} from 'lucide-vue-next';
import { RouterLink, useRoute, useRouter, type RouteLocationRaw } from 'vue-router';
import type { DraftPreparation } from '../api/images';
import { profiles } from '../api/preparationProfiles';
import AppTooltip from '../../../shared/ui/AppTooltip.vue';

const props = defineProps<{
  drafts: DraftPreparation[];
  collection: string;
  asset: string;
  inDraft?: boolean;
  disabled?: boolean;
  captionReview?: boolean;
  preferredProfile?: string;
}>();
const emit = defineEmits<{ add: []; revisit: [] }>();
const route = useRoute();
const router = useRouter();
const labels: Record<string, string> = {
  prepare_frame: 'Проверить обработку кадра',
  generate_background: 'Дорисовать фон',
  generating_background: 'Идёт дорисовка',
  check_generation: 'Проверить запуск дорисовки',
  review_background: 'Принять дорисовку',
  check_people: 'Проверить число персонажей',
  check_file: 'Проверить исходный файл',
  add_caption: 'Добавить описание для экспорта',
  confirm_caption: 'Сверить описание с кадром',
  include_frame: 'Включить кадр в набор',
};
const id = useId();
const panel = useTemplateRef('panel');
const chooser = useTemplateRef('chooser');
const pending = computed(() => props.drafts.filter((d) => d.remaining.length));
const ready = computed(() => props.drafts.length > 0 && !pending.value.length);
const primary = computed(() => {
  const choices = pending.value.length ? pending.value : props.drafts;
  return choices.find((d) => d.profile_id === props.preferredProfile) ?? choices[0];
});
function profileLabel(draft: DraftPreparation) {
  const profile =
    profiles.value.find((row) => row.id === draft.profile_id)?.family ?? draft.profile_id;
  const similar = props.drafts.filter(
    (d) => d.profile_id === draft.profile_id && d.name === draft.name,
  );
  return similar.length > 1 ? `${profile} · вариант ${similar.indexOf(draft) + 1}` : profile;
}
function destination(draft: DraftPreparation | undefined, step?: string): RouteLocationRaw {
  const { collection, asset } = props;
  const query =
    props.inDraft && draft ? { draft: draft.draft_id, item: draft.item_id } : route.query;
  if (step === 'check_people') {
    return { name: 'person-review', params: { collection, asset }, query };
  }
  const section: Record<string, string> = {
    prepare_frame: 'geometry',
    check_file: 'file',
    generate_background: 'background',
    generating_background: 'background',
    check_generation: 'background',
    review_background: 'background',
    add_caption: 'caption',
    confirm_caption: 'caption',
    include_frame: 'include',
  };
  return {
    name: 'drafts',
    params: { collection },
    query: { draft: draft?.draft_id, item: draft?.item_id },
    hash: step && section[step] ? '#' + section[step] : '',
  };
}
const chooseDraft = computed(() => props.drafts.length > 1);
const target = computed(() => {
  const draft = primary.value;
  if (draft && !(props.inDraft && ready.value)) {
    return destination(draft, draft.remaining[0]);
  }
  return null;
});
function activate(event: MouseEvent) {
  if (props.disabled || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
    return;
  }
  if (props.inDraft && target.value && router.resolve(target.value).fullPath === route.fullPath) {
    emit('revisit');
  } else if (!props.drafts.length) {
    emit('add');
  }
}
const label = computed(() => {
  if (props.captionReview) {
    return labels.confirm_caption;
  }
  if (ready.value) {
    return 'Подготовлен';
  }
  const step = primary.value?.remaining[0];
  return step ? (labels[step] ?? 'Требует проверки') : 'Добавить в набор';
});
</script>
<template>
  <div
    class="preparation-badge"
    :class="{ multiple: chooseDraft }"
  >
    <component
      :is="disabled ? 'button' : target ? RouterLink : inDraft && ready ? 'span' : 'button'"
      v-bind="target && !disabled ? { to: target } : { type: 'button', disabled }"
      class="indicator"
      :data-state="ready ? 'ready' : drafts.length ? 'pending' : 'add'"
      :aria-label="label"
      :title="
        chooseDraft && primary
          ? label + ' · ' + primary.name + ' · ' + profileLabel(primary)
          : undefined
      "
      @click="activate"
    >
      <component
        :is="ready ? CheckCircle2 : drafts.length ? CircleDashed : FolderPlus"
        :size="14"
        aria-hidden="true"
      />
      <span>{{ label }}</span>
      <ArrowRight
        v-if="target"
        :size="12"
        aria-hidden="true"
      />
    </component>
    <button
      v-if="chooseDraft"
      ref="chooser"
      type="button"
      class="choose-draft"
      :disabled="disabled"
      :popovertarget="id"
      :aria-label="'Выбрать набор, всего ' + drafts.length"
      :aria-describedby="id + '-hint'"
    >
      <Layers3
        :size="13"
        aria-hidden="true"
      />{{ drafts.length
      }}<ChevronDown
        :size="11"
        aria-hidden="true"
      />
    </button>
    <AppTooltip
      v-if="chooseDraft"
      :id="id + '-hint'"
      :anchor="chooser"
      title="Кадр в нескольких наборах"
      description="Выберите набор, чтобы увидеть оставшиеся действия и перейти к нужному шагу."
    />
    <section
      v-if="chooseDraft"
      ref="panel"
      :id="id"
      class="steps-panel"
      popover="auto"
      :aria-labelledby="id + '-title'"
    >
      <header>
        <strong :id="id + '-title'">Подготовка по наборам</strong>
        <button
          type="button"
          class="icon-btn"
          :popovertarget="id"
          popovertargetaction="hide"
          aria-label="Закрыть подсказку"
        >
          <X
            :size="16"
            aria-hidden="true"
          />
        </button>
      </header>
      <div
        v-for="draft in drafts"
        :key="draft.item_id"
        class="draft-steps"
      >
        <strong>{{ draft.name }}</strong>
        <small>{{ profileLabel(draft) }}</small>
        <ul v-if="draft.remaining.length">
          <li
            v-for="step in draft.remaining"
            :key="step"
          >
            <RouterLink
              :to="destination(draft, step)"
              @click="panel?.hidePopover()"
              >{{ labels[step] ?? 'Открыть кадр'
              }}<ArrowRight
                :size="13"
                aria-hidden="true"
            /></RouterLink>
          </li>
        </ul>
        <p v-else>
          <RouterLink
            :to="destination(draft)"
            @click="panel?.hidePopover()"
            >Открыть подготовленный кадр</RouterLink
          >
        </p>
      </div>
    </section>
  </div>
</template>
<style scoped>
.multiple {
  display: flex;
  align-items: center;
  gap: 3px;
  min-width: 0;
}
.multiple .indicator {
  min-width: 0;
}
.choose-draft {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  flex: none;
  min-height: 24px;
  padding: 3px 6px;
  border-radius: 6px;
  color: #f5eef9;
  background: #504759;
  font-size: 0.75rem;
}
.choose-draft:hover {
  background: #685d73;
}
.indicator {
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  max-width: 100%;
  min-height: 24px;
  gap: 5px;
  padding: 3px 7px;
  border: 0;
  border-radius: 6px;
  background: #fff0cf;
  color: #70470d;
  font-size: 0.75rem;
  font-weight: 650;
  text-align: left;
}
.indicator[data-state='ready'] {
  background: #dbf2e7;
  color: #20553b;
}
.indicator[data-state='add'] {
  width: 100%;
  justify-content: center;
  background: #473b53;
  color: #f3e7ff;
  border: 1px solid #6c577e;
}
.indicator[data-state='add']:hover {
  background: #55445f;
}
.indicator svg {
  flex: none;
}
.indicator span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.steps-panel {
  position: fixed;
  inset: 0;
  margin: auto;
  width: min(320px, calc(100vw - 32px));
  height: fit-content;
  max-height: 75dvh;
  box-sizing: border-box;
  overflow: auto;
  padding: 14px 16px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: white;
  color: var(--ink);
  box-shadow: 0 8px 36px #211a3033;
  font-size: 0.88rem;
}
.steps-panel header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.steps-panel p,
.steps-panel ul {
  margin: 6px 0 0;
}
.steps-panel ul {
  list-style: none;
  padding: 0;
  display: grid;
  gap: 4px;
}
.draft-steps small {
  display: block;
  color: var(--muted);
}
.draft-steps a {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: var(--accent);
  padding-block: 3px;
}
.draft-steps {
  border-top: 1px solid var(--line);
  padding-top: 9px;
  margin-top: 9px;
  overflow-wrap: anywhere;
}
</style>
