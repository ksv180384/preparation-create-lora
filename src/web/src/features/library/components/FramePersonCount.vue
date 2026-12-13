<script setup lang="ts">
import { computed, onScopeDispose, ref, watch } from 'vue';
import { UsersRound, Minus, Plus } from 'lucide-vue-next';
import { apiFetch } from '../../../shared/api/apiFetch';
import {
  readPersonCount,
  type PersonCountDecision,
  type PersonCountFrame,
} from '../api/personCount';
import { useFrameVersion } from './frameVersions';

const props = defineProps<{ asset: string; active?: boolean }>();
const versions = useFrameVersion('people');
const frame = ref<PersonCountFrame>();
const count = computed(() => frame.value?.person.count ?? 1);
const proposal = ref<number | null>(null);
const busy = ref(false);
const error = ref('');
let sequence = 0;
async function refresh(detection?: number) {
  const seq = ++sequence;
  try {
    const data = await readPersonCount(props.asset);
    if (seq !== sequence) {
      return;
    }
    frame.value = data;
    error.value = '';
    const found = detection ?? (data.person.corrected ? null : data.person.detected_count);
    proposal.value = found && found !== count.value ? found : null;
  } catch {
    if (seq === sequence) {
      error.value = 'Не удалось прочитать число персонажей.';
    }
  }
}
async function save(value: number, reason: string) {
  if (!frame.value || busy.value || !Number.isInteger(value) || value < 0 || value > 1024) {
    return;
  }
  busy.value = true;
  error.value = '';
  try {
    await versions.serialize(async () => {
      const expected = versions.expected(frame.value!.version);
      const response = await apiFetch(`/api/images/${props.asset}/person-count`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ expected_version: expected, corrected_person_count: value, reason }),
      });
      if (response.status === 409) {
        await refresh();
        throw new Error('Кадр изменился. Выберите число ещё раз.');
      }
      if (!response.ok) {
        throw new Error('Не удалось сохранить число персонажей.');
      }
      const person = (await response.json()) as PersonCountDecision;
      sequence++;
      frame.value = {
        ...frame.value!,
        person,
        version: versions.committed(expected, expected + 1),
      };
      proposal.value = null;
    });
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось сохранить число персонажей.';
  } finally {
    busy.value = false;
  }
}
function setManually(value: number) {
  if (value !== count.value) {
    void save(value, 'Число персонажей указано в редакторе кадра.');
  }
}
function change(event: Event) {
  const input = event.target as HTMLInputElement;
  const value = input.valueAsNumber;
  input.value = String(count.value);
  setManually(value);
}
watch(
  () => props.active,
  (active) => {
    if (active !== false) {
      void refresh();
    }
  },
  { immediate: true },
);
onScopeDispose(() => {
  sequence++;
});
defineExpose({ detected: (found: number) => refresh(found) });
</script>
<template>
  <div class="people-tool">
    <span class="people-label"
      ><UsersRound
        :size="16"
        aria-hidden="true"
      />Число персонажей</span
    >
    <div class="stepper">
      <button
        type="button"
        aria-label="Уменьшить число персонажей"
        :disabled="busy || !frame || count === 0"
        @click="setManually(count - 1)"
      >
        <Minus :size="13" />
      </button>
      <input
        type="number"
        aria-label="Число персонажей"
        :value="count"
        min="0"
        max="1024"
        :disabled="busy || !frame"
        @change="change"
        @keydown.enter="($event.target as HTMLInputElement).blur()"
      />
      <button
        type="button"
        aria-label="Увеличить число персонажей"
        :disabled="busy || !frame || count >= 1024"
        @click="setManually(count + 1)"
      >
        <Plus :size="13" />
      </button>
    </div>
    <div
      v-if="proposal !== null"
      class="proposal"
      role="status"
    >
      <span>Автомаска нашла {{ proposal }}. Заменить?</span>
      <button
        type="button"
        class="accept"
        :disabled="busy"
        @click="save(proposal, 'Принято число фигур, найденных автомаской.')"
      >
        Заменить на {{ proposal }}
      </button>
      <button
        type="button"
        :disabled="busy"
        @click="save(count, 'Сохранено текущее число после сравнения с автомаской.')"
      >
        Оставить {{ count }}
      </button>
    </div>
    <span
      v-if="error"
      role="alert"
      >{{ error }}
      <button
        v-if="!frame"
        type="button"
        @click="refresh()"
      >
        Повторить
      </button></span
    >
  </div>
</template>
<style scoped>
.people-tool {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  padding-inline-start: 10px;
  color: #f1edf6;
  border-inline-start: 1px solid #736a7d;
  font-size: 0.8rem;
}
.people-label,
.stepper,
.proposal {
  display: inline-flex;
  align-items: center;
  gap: 7px;
}
.people-label svg {
  color: #cbb6e3;
}
@media (max-width: 460px) {
  .people-tool {
    gap: 4px;
    padding-inline-start: 6px;
  }
  .people-label {
    max-width: 72px;
    line-height: 1.05;
  }
  .people-label svg {
    display: none;
  }
}
.stepper {
  gap: 0;
  border: 1px solid #6c6276;
  border-radius: 7px;
  overflow: hidden;
  background: #24202a;
}
.stepper button,
.stepper input {
  color: inherit;
  background: transparent;
  min-height: 28px;
  border: 0;
}
.stepper button {
  width: 28px;
  display: grid;
  place-items: center;
}
.stepper button:hover:enabled {
  background: #51455f;
}
.stepper input {
  width: 3.1em;
  padding: 0;
  text-align: center;
  font-variant-numeric: tabular-nums;
  appearance: textfield;
  border-radius: 0;
}
.stepper input::-webkit-inner-spin-button {
  appearance: none;
}
.people-tool button:focus-visible,
.stepper input:focus-visible {
  outline: 2px solid #dfc5fa;
  outline-offset: -2px;
}
.proposal {
  flex-wrap: wrap;
}
.proposal button,
.people-tool [role='alert'] button {
  padding: 3px 8px;
  border-radius: 5px;
  color: #f2e8fc;
  border: 1px solid #756586;
}
.proposal .accept {
  background: #dfcfee;
  color: #39274b;
}
</style>
