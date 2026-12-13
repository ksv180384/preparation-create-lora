<script setup lang="ts">
import AppSelect from '../../../shared/ui/AppSelect.vue';
import AiToolkitGuideLink from './AiToolkitGuideLink.vue';
import CollectionCropSettings from './CollectionCropSettings.vue';
import { onMounted, ref } from 'vue';
import { Layers3 } from 'lucide-vue-next';
import { loadProfiles, profiles, usePreparationProfile } from '../api/preparationProfiles';
const props = defineProps<{ collection: string }>();
const { id: profile, profile: currentProfile } = usePreparationProfile(props.collection);
async function refreshProfiles() {
  error.value = '';
  try {
    await loadProfiles();
  } catch {
    error.value = 'Не удалось загрузить профили набора.';
  }
}
onMounted(refreshProfiles);
const error = ref('');
</script>
<template>
  <section
    class="dataset-setup"
    aria-label="Подготовка набора"
  >
    <div class="profile-row">
      <label class="profile-field"
        ><span class="profile-label"
          ><Layers3
            :size="17"
            aria-hidden="true"
          />Профиль набора</span
        >
        <AppSelect
          v-model="profile"
          :disabled="!profiles.length"
        >
          <option
            v-if="!profiles.length"
            :value="profile"
          >
            Загрузка…
          </option>
          <option
            v-for="p in profiles.filter((p) => p.selectable)"
            :key="p.id"
            :value="p.id"
          >
            {{ p.family }}
          </option>
        </AppSelect>
      </label>
      <CollectionCropSettings
        :collection="collection"
        :multiple="currentProfile?.dimension_multiple ?? 1"
        :default-side="currentProfile?.resolutions[0] ?? 768"
      />
      <div
        v-if="currentProfile"
        class="profile-meta"
      >
        <span
          v-if="currentProfile.resolutions.length"
          class="profile-size"
        >
          Базовый размер профиля · {{ currentProfile.resolutions[0] }} ×
          {{ currentProfile.resolutions[0] }} пикс.
        </span>
        <span v-if="currentProfile.dimension_multiple"
          >Шаг {{ currentProfile.dimension_multiple }} пикс.</span
        >
        <span>{{ profile === 'flux2-klein-4b' ? 'PNG + TXT · AI Toolkit' : 'PNG + TXT' }}</span>
        <AiToolkitGuideLink :profile="profile" />
      </div>
    </div>
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
      <button
        v-if="!profiles.length"
        class="text-btn"
        @click="refreshProfiles"
      >
        Повторить
      </button>
    </p>
  </section>
</template>
<style scoped>
.dataset-setup {
  container-type: inline-size;
  margin: 0 0 8px;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: #faf8fc;
}
.profile-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px 14px;
  padding: 8px 12px;
}
.profile-field,
.profile-label,
.profile-meta {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
}
.profile-label {
  white-space: nowrap;
  color: #59446c;
  font-size: 0.84rem;
  font-weight: 600;
}
.profile-field {
  flex: 0 1 auto;
}
.profile-field select {
  max-width: 18rem;
  min-block-size: 32px;
  font-size: 0.84rem;
}
.profile-meta {
  margin-inline-start: auto;
  color: var(--muted);
  font-size: 0.77rem;
}
.profile-meta {
  flex-wrap: wrap;
  gap: 3px 10px;
}
.profile-meta span + span {
  border-inline-start: 1px solid var(--line);
  padding-inline-start: 10px;
}
.profile-size {
  font-variant-numeric: tabular-nums;
  color: var(--ink);
}
.dataset-setup p {
  padding: 0 16px;
}
@container (max-width: 720px) {
  .profile-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 6px 12px;
  }
  .profile-field,
  .profile-row :deep(.crop-field) {
    display: grid;
    gap: 4px;
    align-content: start;
  }
  .profile-row :deep(.crop-field) {
    padding-inline-start: 0;
    border: 0;
  }
  .profile-field select {
    width: 100%;
    max-width: none;
  }
  .profile-meta {
    grid-column: 1 / -1;
    margin-inline-start: 0;
  }
}
@container (max-width: 310px) {
  .profile-row {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
