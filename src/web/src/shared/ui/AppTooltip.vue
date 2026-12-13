<script setup lang="ts">
import { useTemplateRef, watch } from 'vue';

const props = defineProps<{
  anchor: HTMLElement | null;
  title: string;
  description: string;
  activation?: 'click';
}>();
const bubble = useTemplateRef('bubble');

watch(
  () => props.anchor,
  (anchor, _, onCleanup) => {
    const tip = bubble.value;
    if (!anchor || !tip) {
      return;
    }
    const listeners = new AbortController();
    const options = { signal: listeners.signal };
    let hideTimer: ReturnType<typeof setTimeout>;
    function close() {
      clearTimeout(hideTimer);
      if (tip?.matches(':popover-open')) {
        tip.hidePopover();
      }
      document.removeEventListener('keydown', escape, true);
      document.removeEventListener('scroll', close, true);
      window.removeEventListener('resize', close);
    }
    function escape(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        close();
      }
    }
    function position() {
      if (!tip || !anchor) {
        return;
      }
      const box = anchor.getBoundingClientRect();
      const { width, height } = tip.getBoundingClientRect();
      const center = box.left + box.width / 2;
      const left = Math.max(
        8,
        Math.min(center - width / 2, document.documentElement.clientWidth - width - 8),
      );
      const above =
        box.bottom + height + 10 > window.innerHeight && box.top > window.innerHeight - box.bottom;
      tip.dataset.side = above ? 'top' : 'bottom';
      tip.style.left = left + 'px';
      tip.style.top = Math.max(6, above ? box.top - height - 8 : box.bottom + 8) + 'px';
      tip.style.setProperty('--tip-x', Math.max(12, Math.min(width - 12, center - left)) + 'px');
      document.addEventListener('keydown', escape, true);
      document.addEventListener('scroll', close, true);
      window.addEventListener('resize', close);
    }
    function show() {
      clearTimeout(hideTimer);
      if (!tip || tip.matches(':popover-open')) {
        return;
      }
      tip.showPopover();
      position();
    }
    function leave() {
      clearTimeout(hideTimer);
      hideTimer = setTimeout(() => {
        if (!anchor?.matches(':hover, :focus-visible') && !tip?.matches(':hover')) {
          close();
        }
      }, 110);
    }
    onCleanup(() => {
      close();
      listeners.abort();
    });
    if (props.activation === 'click') {
      // The button's popovertarget handles touch, keyboard and light dismissal.
      tip.addEventListener(
        'toggle',
        () => {
          if (tip.matches(':popover-open')) {
            position();
          } else {
            close();
          }
        },
        options,
      );
      return;
    }
    anchor.addEventListener(
      'pointerenter',
      (event) => {
        if (event.pointerType !== 'touch') {
          show();
        }
      },
      options,
    );
    anchor.addEventListener(
      'focus',
      () => {
        // A closing popover can restore focus before the browser finishes hiding it.
        queueMicrotask(() => {
          if (
            !listeners.signal.aborted &&
            document.activeElement === anchor &&
            anchor.matches(':focus-visible')
          ) {
            show();
          }
        });
      },
      options,
    );
    anchor.addEventListener('pointerleave', leave, options);
    anchor.addEventListener('blur', leave, options);
    anchor.addEventListener('click', close, options);
    tip.addEventListener('pointerenter', () => clearTimeout(hideTimer), options);
    tip.addEventListener('pointerleave', leave, options);
  },
  { flush: 'post', immediate: true },
);
</script>
<template>
  <span
    ref="bubble"
    role="tooltip"
    :popover="activation === 'click' ? 'auto' : 'manual'"
    class="app-tooltip"
    @click.stop
  >
    <strong aria-hidden="true">{{ title }}</strong>
    <span>{{ description }}</span>
  </span>
</template>
<style scoped>
.app-tooltip {
  position: fixed;
  inset: auto;
  margin: 0;
  box-sizing: border-box;
  width: max-content;
  max-width: min(17rem, calc(100vw - 16px));
  padding: 10px 13px;
  overflow: visible;
  border: 1px solid #554b65;
  border-radius: 10px;
  background: #302938;
  color: #e8dfef;
  box-shadow: 0 5px 18px #21182f38;
  text-align: start;
  white-space: normal;
  font-family: inherit;
  font-size: 0.8rem;
  font-weight: 400;
  line-height: 1.45;
}
.app-tooltip strong {
  display: block;
  margin-bottom: 3px;
  color: #fff;
  font-weight: 650;
}
.app-tooltip::before {
  content: '';
  position: absolute;
  left: var(--tip-x);
  width: 8px;
  height: 8px;
  background: inherit;
  border: solid #554b65;
  border-width: 1px 0 0 1px;
  top: 0;
  transform: translate(-50%, -55%) rotate(45deg);
}
.app-tooltip[data-side='top']::before {
  top: auto;
  bottom: 0;
  transform: translate(-50%, 55%) rotate(225deg);
}
@media (prefers-reduced-motion: no-preference) {
  .app-tooltip:popover-open {
    animation: tooltip-in 100ms ease-out;
  }
  @keyframes tooltip-in {
    from {
      opacity: 0;
    }
    to {
      opacity: 1;
    }
  }
}
</style>
