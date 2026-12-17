<script setup lang="ts">
interface Props {
  align?: 'end' | 'between' | 'start';
  bordered?: boolean;
}

withDefaults(defineProps<Props>(), {
  align: 'end',
  bordered: true,
});
</script>

<template>
  <div
    class="flex flex-col-reverse gap-2 pt-3 sm:flex-row sm:items-center"
    :class="[
      bordered ? 'border-t border-[var(--fin-border)]' : '',
      align === 'between' ? 'sm:justify-between' : align === 'start' ? 'sm:justify-start' : 'sm:justify-end',
    ]"
  >
    <slot />
  </div>
</template>
