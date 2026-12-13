<script setup lang="ts">
import { computed } from 'vue';
import type { CaptionEntry, Replacement } from '../api/captionBatches';

const props = defineProps<{ entry: CaptionEntry; terms?: Replacement }>();
const columns = computed(() => {
  const { before, after, state } = props.entry;
  const { find, replace } = props.terms ?? { find: '', replace: '' };
  const parts = find ? before.split(find) : [];
  const canHighlight = parts.length > 1 && parts.join(replace) === after;
  function segments(text: string, match: string) {
    if (!canHighlight) {
      return [{ text, mark: false }];
    }
    // Keep long, repetitive captions readable without creating thousands of DOM nodes.
    const end = Math.min(parts.length - 1, 100);
    const result = [];
    for (let i = 0; i < end; i++) {
      result.push({ text: parts[i], mark: false }, { text: match, mark: true });
    }
    result.push({ text: parts.slice(end).join(match), mark: false });
    return result;
  }
  const original = {
    label: state === 'undone' ? 'Восстановленная подпись' : 'До замены',
    text: before,
    segments: segments(before, find),
  };
  const changed = {
    label:
      state === 'ready' ? 'После замены' : state === 'undone' ? 'До отмены' : 'Сохранённая подпись',
    text: after,
    segments: segments(after, replace),
  };
  return state === 'undone' ? [changed, original] : [original, changed];
});
</script>
<template>
  <div class="comparison">
    <div
      v-for="column in columns"
      :key="column.label"
      class="version"
    >
      <h5>{{ column.label }}</h5>
      <p v-if="column.text">
        <template
          v-for="(part, index) in column.segments"
          :key="index"
          ><mark v-if="part.mark && part.text">{{ part.text }}</mark
          ><template v-else>{{ part.text }}</template></template
        >
      </p>
      <p
        v-else
        class="blank"
      >
        Пустая подпись
      </p>
    </div>
  </div>
</template>
<style scoped>
.comparison {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 1px;
  background: var(--line);
  border-top: 1px solid var(--line);
}
.version {
  min-width: 0;
  padding: 12px 15px;
  background: #fff;
}
h5 {
  margin: 0 0 5px;
  font-size: 0.77rem;
  color: var(--muted);
  font-weight: 600;
}
p {
  margin: 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  font-size: 0.91rem;
  line-height: 1.55;
}
mark {
  background: #ffe4d6;
  color: #733719;
  border-radius: 2px;
}
.version:last-child mark {
  background: #d3efde;
  color: #21573b;
}
.blank {
  color: var(--muted);
  font-style: italic;
}
@media (max-width: 640px) {
  .comparison {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
