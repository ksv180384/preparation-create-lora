<script setup lang="ts">
import { Activity, CircleHelp, FolderClosed, ListChecks, Monitor, X } from 'lucide-vue-next';
import logo from '../../../../../template/assets/mark.svg';
defineProps<{
  section: string;
  connection: 'connecting' | 'online' | 'offline';
  mobile?: boolean;
}>();
const emit = defineEmits<{ navigate: []; close: [] }>();
const groups = [
  {
    title: 'Рабочее пространство',
    links: [
      { name: 'collections', label: 'Коллекции', icon: FolderClosed },
      { name: 'jobs', label: 'Центр задач', icon: ListChecks },
    ],
  },
  {
    title: 'Студия',
    links: [
      { name: 'status', label: 'Диагностика', icon: Activity },
      { name: 'help', label: 'Справка', icon: CircleHelp },
    ],
  },
];
const labels = { connecting: 'Подключение…', online: 'На связи', offline: 'Нет связи с realtime' };
</script>
<template>
  <div class="studio-nav">
    <div class="brand-row">
      <RouterLink
        class="studio-brand"
        :to="{ name: 'collections' }"
        @click="emit('navigate')"
      >
        <img
          :src="logo"
          alt=""
          width="39"
          height="39"
        />
        <span><strong>LoRA Studio</strong><small>Подготовка датасетов</small></span>
      </RouterLink>
      <button
        v-if="mobile"
        class="nav-close"
        aria-label="Закрыть навигацию"
        @click="emit('close')"
      >
        <X :size="20" />
      </button>
    </div>
    <nav aria-label="Основная навигация">
      <div
        v-for="group in groups"
        :key="group.title"
        class="link-group"
      >
        <p>{{ group.title }}</p>
        <RouterLink
          v-for="link in group.links"
          :key="link.name"
          :to="{ name: link.name }"
          class="studio-link"
          :class="{ current: section === link.name }"
          @click="emit('navigate')"
        >
          <component
            :is="link.icon"
            :size="19"
            aria-hidden="true"
          />{{ link.label }}
        </RouterLink>
      </div>
    </nav>
    <div class="studio-connection">
      <Monitor
        :size="20"
        aria-hidden="true"
      />
      <div>
        <strong>Локальная студия</strong
        ><small
          role="status"
          :data-connection="connection"
          >{{ labels[connection] }}</small
        >
      </div>
    </div>
  </div>
</template>
<style scoped>
.studio-nav {
  height: 100%;
  padding: 27px 16px 18px;
  display: flex;
  flex-direction: column;
  overflow-y: auto;
  color: #f9f7ff;
  background: #221f30;
}
.brand-row,
.studio-brand,
.studio-link,
.studio-connection {
  display: flex;
  align-items: center;
}
.brand-row {
  justify-content: space-between;
  margin: 0 6px 39px;
  gap: 10px;
}
.studio-brand {
  gap: 10px;
}
.studio-brand img {
  flex: none;
}
.studio-brand strong,
.studio-brand small,
.studio-connection strong,
.studio-connection small {
  display: block;
}
.studio-brand strong {
  font-size: 1.24rem;
  letter-spacing: -0.045em;
  line-height: 1.25;
}
.studio-brand small,
.studio-connection small {
  color: #c0b9d1;
  font-size: 0.72rem;
}
.link-group {
  margin-bottom: 26px;
}
.link-group p {
  padding: 0 12px;
  color: #b4a9c8;
  font-size: 0.66rem;
  font-weight: 650;
  letter-spacing: 0.095em;
  text-transform: uppercase;
  margin-bottom: 8px;
}
.studio-link {
  color: #d7d0e3;
  gap: 11px;
  min-height: 43px;
  padding: 9px 12px;
  border-radius: 9px;
  font-size: 0.91rem;
  margin-block: 2px;
}
.studio-link:hover,
.nav-close:hover {
  background: #342e45;
  color: white;
}
.studio-link.current {
  color: #f8f4ff;
  background: #443750;
  box-shadow: inset 3px 0 #c4a4ff;
  font-weight: 620;
}
.studio-link.current svg {
  color: #d4b8ff;
}
.studio-connection {
  gap: 11px;
  border-top: 1px solid #443e50;
  margin-top: auto;
  padding: 18px 8px 0;
  font-size: 0.82rem;
}
.studio-connection > svg {
  color: #b4a9c8;
}
.studio-connection small::before {
  content: '';
  display: inline-block;
  width: 7px;
  height: 7px;
  margin-right: 6px;
  border-radius: 50%;
  background: #e6bb75;
}
.studio-connection [data-connection='online']::before {
  background: #91d4b4;
}
.studio-connection [data-connection='offline']::before {
  background: #f0a3ab;
}
.nav-close {
  border-radius: 7px;
  padding: 8px;
  color: #eee8ff;
}
</style>
