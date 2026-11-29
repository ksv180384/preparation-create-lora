<script setup>
import { ref, watch } from "vue";
import { resolveImage } from "./store";
const props = defineProps({ src: String, alt: { type: String, default: "" } });
const url = ref(""),
  failed = ref(false);
watch(
  () => props.src,
  async (src, _, onCleanup) => {
    let current = true;
    onCleanup(() => (current = false));
    failed.value = false;
    url.value = "";
    try {
      const result = await resolveImage(src);
      if (current) url.value = result;
    } catch {
      if (current) failed.value = true;
    }
  },
  { immediate: true },
);
</script>
<template>
  <img
    v-if="url && !failed"
    :src="url"
    :alt="alt"
    loading="lazy"
    draggable="false"
    @error="failed = true"
  /><span v-else class="picture-fallback"
    ><Icon name="Images" :size="32" /><span class="sr-only"
      >Нет превью</span
    ></span
  >
</template>
