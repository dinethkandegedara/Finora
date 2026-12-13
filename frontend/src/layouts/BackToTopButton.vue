<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';

const visible = ref(false);

function handleScroll(): void {
  visible.value = window.scrollY > 300;
}

function scrollToTop(): void {
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

onMounted(() => {
  window.addEventListener('scroll', handleScroll, { passive: true });
  handleScroll();
});

onBeforeUnmount(() => {
  window.removeEventListener('scroll', handleScroll);
});
</script>

<template>
  <button
    v-show="visible"
    type="button"
    class="fixed bottom-5 end-5 z-[var(--fin-z-topbar)] flex h-10 w-10 items-center justify-center rounded-full border border-[var(--fin-border-strong)] bg-[var(--fin-bg-card-elevated)] text-[var(--fin-text-primary)] shadow-md backdrop-blur-sm hover:bg-[var(--fin-bg-card-hover)]"
    aria-label="Back to top"
    data-testid="back-to-top"
    @click="scrollToTop"
  >
    <span aria-hidden="true">↑</span>
  </button>
</template>
