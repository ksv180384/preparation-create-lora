<script setup lang="ts">
import { Dices, Play } from 'lucide-vue-next';
import { maxOutpaintSeed, nextOutpaintSeed } from './outpaintSeed';

defineProps<{ busy: boolean; variant: boolean; existingSeed?: number; label?: string }>();
const emit = defineEmits<{ start: [] }>();
const seed = defineModel<number | ''>({ required: true });
</script>
<template>
  <form
    class="seed-form"
    @submit.prevent="emit('start')"
  >
    <label class="seed-field">
      <span>{{ variant ? 'Сид нового варианта' : 'Сид' }}</span>
      <input
        v-model.number="seed"
        aria-label="Сид (Seed)"
        type="number"
        min="0"
        :max="maxOutpaintSeed"
        step="1"
        required
      />
    </label>
    <button
      class="dice"
      type="button"
      aria-label="Случайный сид"
      title="Выбрать случайный сид"
      @click="seed = nextOutpaintSeed(seed)"
    >
      <Dices
        :size="17"
        aria-hidden="true"
      />
    </button>
    <button
      class="variant-start secondary"
      type="submit"
      :disabled="busy || seed === existingSeed"
      :title="seed === existingSeed ? 'Для нового варианта измените сид' : undefined"
    >
      <Play
        :size="14"
        aria-hidden="true"
      />{{ label ?? (variant ? 'Создать вариант' : 'Дорисовать фон в ComfyUI') }}
    </button>
  </form>
</template>
<style scoped>
.seed-form {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: 6px;
}
.seed-form .seed-field {
  display: grid;
  gap: 4px;
  flex: 1 1 8rem;
  min-width: 0;
  font-size: 0.77rem;
  font-weight: 600;
  color: var(--muted);
}
.seed-form .seed-field input {
  width: 100%;
  min-width: 0;
  min-height: 34px;
  height: 34px;
  font-variant-numeric: tabular-nums;
}
.seed-form button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  height: 34px;
  min-height: 34px;
  border-radius: 7px;
}
.dice {
  width: 34px;
  padding: 0;
  background: white;
  color: #69469b;
  border: 1px solid #d5c9e2;
}
.dice:hover,
.dice:focus-visible {
  background: var(--pale);
}
.variant-start {
  padding: 0 10px;
  font-size: 0.81rem;
}
</style>
