<script setup lang="ts">
import AppSelect from '../../../shared/ui/AppSelect.vue';
import { computed } from 'vue';
import { profiles, universalProfile } from '../api/preparationProfiles';
import type { FrameDestination } from '../api/drafts';

const props = defineProps<{ drafts: FrameDestination[]; disabled: boolean }>();
const selected = defineModel<string>({ required: true });
const groups = computed(() => {
  const sorted = [...props.drafts].sort((a, b) => b.items_count - a.items_count);
  return [
    { label: 'Уже содержат этот исходник', drafts: sorted.filter((d) => d.items.length) },
    { label: 'Можно добавить кадр', drafts: sorted.filter((d) => !d.items.length) },
  ].filter((group) => group.drafts.length);
});
</script>
<template>
  <label>
    Набор коллекции
    <AppSelect
      v-model="selected"
      :disabled="disabled"
      required
    >
      <option
        disabled
        value=""
      >
        Выберите набор
      </option>
      <optgroup
        v-for="group in groups"
        :key="group.label"
        :label="group.label"
      >
        <option
          v-for="d in group.drafts"
          :key="d.id"
          :value="d.id"
        >
          {{ d.name }} ·
          {{
            profiles.find((p) => p.id === (d.profile_id || universalProfile))?.family ??
            d.profile_id
          }}
          {{ d.items[0] ? (d.items[0].included ? ' · кадр включён' : ' · можно включить') : '' }}
        </option>
      </optgroup>
      <option value="new">Создать новый набор…</option>
    </AppSelect>
  </label>
</template>
