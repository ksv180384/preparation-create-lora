<script setup lang="ts">
import { ref, onMounted } from 'vue';
import { apiData, errorText } from '../../../shared/api/apiData';
import { openSession } from '../../../shared/api/session';

const url = ref(''),
  version = ref(0),
  msg = ref(''),
  busy = ref(false);
type Settings = { base_url: string; version: number };
async function settings(save = false) {
  try {
    await openSession();
    const data = await apiData<Settings>(
      'integrations/comfy',
      save ? 'PUT' : 'GET',
      save ? { base_url: url.value, expected_version: version.value } : undefined,
    );
    url.value = data.base_url;
    version.value = data.version;
    msg.value = save ? 'Адрес сохранён.' : '';
  } catch (e) {
    msg.value = errorText(e);
  }
}
onMounted(() => settings());
async function check() {
  busy.value = true;
  try {
    const s = await apiData<{
      reachable: boolean;
      ready: boolean;
      problem_messages: string[];
      runtime: string | null;
      hash: string;
      model: string;
    }>('integrations/comfy/check', 'POST');
    msg.value = s.ready
      ? [
          'Схема дорисовки готова',
          s.runtime ? 'ComfyUI ' + s.runtime : 'ComfyUI',
          s.model,
          'SHA-256 ' + s.hash,
        ].join(' · ')
      : (s.reachable ? 'Сервер доступен, workflow не готов. ' : 'Нет соединения. ') +
        s.problem_messages.join(' ');
  } catch (e) {
    msg.value = errorText(e);
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <section class="panel panel-body">
    <h2>ComfyUI · расширение фона</h2>
    <form @submit.prevent="settings(true)">
      <label
        >Адрес ComfyUI с контейнера<input
          v-model.trim="url"
          type="url"
          required /></label
      ><button class="secondary">Сохранить адрес ComfyUI</button>
    </form>
    <button
      class="secondary"
      :disabled="busy"
      @click="check"
    >
      Проверить установленный workflow
    </button>
    <p role="status">{{ msg }}</p>
  </section>
</template>
