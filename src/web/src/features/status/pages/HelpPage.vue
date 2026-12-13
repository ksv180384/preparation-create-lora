<script setup lang="ts">
import { FileText, FolderOpen } from 'lucide-vue-next';
import WorkflowGuide from '../../library/components/WorkflowGuide.vue';
import PageHeading from '../../../shared/ui/PageHeading.vue';
import street from '../../../../../../template/assets/covers/tokyo.webp';
</script>
<template>
  <div class="help-page">
    <div class="guide-hero">
      <div class="introduction">
        <PageHeading
          title="Как собрать датасет для LoRA"
          description="Коллекция хранит исходники. В черновике вы выбираете кадры и правите подписи. Готовую версию можно скачать как ZIP или сохранить в папку для обучения."
        />
        <RouterLink
          class="primary start-link"
          :to="{ name: 'collections' }"
        >
          <FolderOpen
            :size="17"
            aria-hidden="true"
          />Открыть библиотеку
        </RouterLink>
      </div>
      <figure
        class="file-pair"
        aria-label="Пример изображения и подписи для импорта"
      >
        <div class="sample-image">
          <img
            :src="street"
            alt="Ночная улица с неоновыми вывесками и отражениями на мокром асфальте"
          />
          <code>street.jpg</code>
        </div>
        <figcaption>
          <span class="filename"
            ><FileText
              :size="15"
              aria-hidden="true"
            /><code>street.txt</code></span
          >
          <p>Узкая ночная улица, неоновые вывески отражаются в мокром асфальте.</p>
        </figcaption>
      </figure>
    </div>
    <WorkflowGuide />
  </div>
</template>
<style scoped>
.help-page {
  max-width: 1220px;
  margin-inline: auto;
}
.guide-hero {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(235px, 33%);
  align-items: center;
  gap: clamp(18px, 3.2vw, 48px);
  padding: clamp(22px, 3vw, 42px);
  border: 1px solid #ded5e9;
  border-radius: 20px;
  background: linear-gradient(115deg, #fcfaff 8%, #f2ecf8 65%, #e8e2f1);
}
.introduction :deep(.screen-heading) {
  margin: 0 0 18px;
}
.introduction :deep(h1) {
  max-width: 19ch;
  font-size: clamp(2rem, 3.25vw, 3.15rem);
  line-height: 1.06;
  letter-spacing: -0.045em;
  text-wrap: balance;
  color: #30243c;
}
.introduction :deep(p) {
  max-width: 55ch;
  margin-top: 13px;
  line-height: 1.55;
}
.start-link {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}
.file-pair {
  min-width: 0;
  overflow: hidden;
  margin: 0;
  border: 1px solid #ded7e6;
  border-radius: 12px;
  background: white;
  box-shadow: 0 5px 16px #39254812;
}
.sample-image {
  position: relative;
}
.sample-image img {
  display: block;
  width: 100%;
  height: clamp(108px, 9.5vw, 146px);
  object-fit: cover;
  object-position: center 56%;
}
.sample-image code {
  position: absolute;
  bottom: 8px;
  left: 10px;
  padding: 2px 6px;
  border-radius: 4px;
  background: #211b2dde;
  color: white;
}
.file-pair code {
  font:
    600 0.77rem/1.5 ui-monospace,
    monospace;
}
.file-pair figcaption {
  padding: 10px 13px 12px;
}
.filename {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: #604383;
}
.file-pair p {
  margin: 3px 0 0;
  color: #50495a;
  font-size: 0.83rem;
  line-height: 1.42;
}
@media (max-width: 670px) {
  .guide-hero {
    grid-template-columns: minmax(0, 1fr);
    gap: 16px;
    padding: 20px;
  }
  .file-pair {
    display: grid;
    grid-template-columns: 35% minmax(0, 1fr);
  }
  .sample-image img {
    position: absolute;
    inset: 0;
    height: 100%;
  }
  .sample-image code {
    left: 5px;
    bottom: 5px;
  }
}
</style>
