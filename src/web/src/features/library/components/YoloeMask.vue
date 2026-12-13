<script setup lang="ts">
import { MaskChanged, readProtection, type MaskSnapshot } from '../api/protection';
import { notify } from '../../../shared/ui/toasts';
import { onUnmounted, ref } from 'vue';
import { maskFile, prepareMask, saveMaskProposal, type MaskProposal } from '../api/yoloe';

const props = defineProps<{
  asset: string;
  analysisKey: string;
  instance: number;
}>();
const emit = defineEmits<{ changed: [] }>();
const busy = ref(false);
const message = ref('');
const proposal = ref<{ mask: MaskProposal; base: MaskSnapshot } | null>(null);
const controller = new AbortController();
onUnmounted(() => controller.abort());

async function prepare() {
  busy.value = true;
  message.value = '';
  try {
    const current = await readProtection(props.asset, controller.signal);
    const result = await prepareMask(
      props.asset,
      props.analysisKey,
      props.instance,
      controller.signal,
      (value) => {
        message.value = value;
      },
    );
    if (!controller.signal.aborted) {
      proposal.value = {
        mask: result,
        base: { version: current.version, maskId: current.mask?.id ?? null },
      };
      message.value = '';
    }
  } catch (error) {
    if (!controller.signal.aborted) {
      message.value = '';
      notify(error instanceof Error ? error.message : 'Не удалось подготовить маску.', 'error');
    }
  } finally {
    busy.value = false;
  }
}

async function apply() {
  const selected = proposal.value;
  if (!selected) {
    return;
  }
  busy.value = true;
  try {
    const file = await maskFile(selected.mask, controller.signal);
    controller.signal.throwIfAborted();
    await saveMaskProposal(props.asset, selected.mask, file, selected.base, 0.02);
    if (controller.signal.aborted) {
      return;
    }
    proposal.value = null;
    notify('Защитная маска сохранена. Проверьте силуэт.', 'success');
    emit('changed');
  } catch (error) {
    if (controller.signal.aborted) {
      return;
    }
    if (error instanceof MaskChanged) {
      proposal.value = null;
      notify(
        'Сохранённая маска уже изменилась. Подготовьте маску фигуры ещё раз перед заменой.',
        'error',
      );
    } else {
      notify(error instanceof Error ? error.message : 'Не удалось сохранить маску.', 'error');
    }
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <div>
    <button
      v-if="!proposal"
      class="secondary"
      :disabled="busy"
      @click="prepare"
    >
      Подготовить маску фигуры {{ instance + 1 }}
    </button>
    <template v-else>
      <a
        :href="'/api/media/' + proposal.mask.artifact"
        download="yoloe-mask.png"
      >
        <img
          :src="'/api/media/' + proposal.mask.artifact"
          width="128"
          :alt="'Маска фигуры ' + (instance + 1)"
        />
        Скачать PNG
      </a>
      <button
        class="secondary"
        :disabled="busy"
        @click="apply"
      >
        Использовать как защитную маску
      </button>
    </template>
    <p
      v-if="message"
      role="status"
    >
      {{ message }}
    </p>
  </div>
</template>
