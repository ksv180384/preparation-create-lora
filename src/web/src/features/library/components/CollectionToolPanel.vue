<script setup lang="ts">
defineProps<{ title: string; description: string }>();
</script>
<template>
  <section
    class="collection-tool panel"
    :aria-label="title"
  >
    <header>
      <div>
        <h2>{{ title }}</h2>
        <p>{{ description }}</p>
      </div>
      <slot name="actions" />
    </header>
    <div class="tool-body"><slot /></div>
  </section>
</template>
<style scoped>
.collection-tool {
  padding: clamp(14px, 2.4vw, 25px);
  min-width: 0;
}
header {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 8px 20px;
  padding-bottom: 16px;
  margin-bottom: 18px;
  border-bottom: 1px solid var(--line);
}
h2 {
  margin: 0;
  font-size: 1.22rem;
}
header p {
  max-width: 76ch;
  margin: 5px 0 0;
  color: var(--muted);
  font-size: 0.9rem;
  line-height: 1.5;
}
.tool-body {
  min-width: 0;
}
</style>
