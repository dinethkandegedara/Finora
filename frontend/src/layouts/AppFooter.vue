<script setup lang="ts">
const currentYear = new Date().getFullYear();
</script>

<template>
  <footer
    class="mt-auto border-t border-[var(--fin-border-subtle)] px-4 py-3 text-center text-xs text-[var(--fin-text-muted)]"
  >
    <span>Copyright &copy; {{ currentYear }} Finora — Personal Financial Management</span>
  </footer>
</template>
