<script setup lang="ts">
import { useId, useTemplateRef } from 'vue';
import { CircleHelp, Diamond } from 'lucide-vue-next';
import AppTooltip from '../../../shared/ui/AppTooltip.vue';

defineProps<{ label: string; value: string; help: string; varies: boolean }>();
const anchor = useTemplateRef<HTMLButtonElement>('anchor');
const tipId = useId();
</script>
<template>
  <div
    class="setting"
    :class="{ varies }"
  >
    <dt>
      <span>{{ label }}</span>
      <button
        ref="anchor"
        type="button"
        class="question"
        :aria-label="'Что означает ' + label"
        :aria-describedby="tipId"
        :popovertarget="tipId"
      >
        <CircleHelp
          :size="16"
          aria-hidden="true"
        />
      </button>
      <AppTooltip
        :id="tipId"
        :anchor="anchor"
        :title="label"
        :description="help"
        activation="click"
      />
    </dt>
    <dd>
      <Diamond
        v-if="varies"
        class="marker"
        :size="10"
        aria-label="Зависит от модели"
        role="img"
      />
      <span>{{ value }}</span>
    </dd>
  </div>
</template>
<style scoped>
.setting {
  min-width: 0;
}
.setting dt {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 3px;
  color: #e2dce7;
  font-size: 0.79rem;
  line-height: 1.3;
}
.question {
  display: inline-grid;
  place-items: center;
  width: 26px;
  height: 26px;
  flex: none;
  padding: 0;
  background: transparent;
  border: 0;
  border-radius: 50%;
  color: #bcb2c9;
  cursor: pointer;
}
.question:hover,
.question:focus-visible {
  background: #4a3c59;
  color: white;
}
.question:focus-visible {
  outline: 2px solid #d5b9ff;
  outline-offset: 1px;
}
.setting dd {
  display: flex;
  align-items: baseline;
  gap: 6px;
  margin: 0;
  padding: 5px 8px;
  min-height: 28px;
  background: #302d35;
  border: 1px solid #4b4651;
  border-radius: 5px;
  font-size: 0.84rem;
  line-height: 1.4;
  color: #f7f4fa;
  overflow-wrap: anywhere;
}
.varies dd {
  border-inline-start: 3px solid #c8a9ff;
  color: #eadbff;
  background: #38303f;
}
.marker {
  flex: none;
  fill: currentColor;
}
</style>
