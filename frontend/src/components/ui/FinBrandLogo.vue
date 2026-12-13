<script setup lang="ts">
import { computed } from 'vue';
import horizontalLogo from '@/assets/brand/finora-logo-horizontal.png';
import monoDarkLogo from '@/assets/brand/finora-logo-mono-dark.png';
import stackedLogo from '@/assets/brand/finora-logo-stacked.png';
import markLogo from '@/assets/brand/finora-mark.png';

export type BrandLogoVariant = 'mark' | 'horizontal' | 'stacked' | 'mono';
export type BrandLogoSize = 'sm' | 'md' | 'lg';

const props = withDefaults(
  defineProps<{
    variant?: BrandLogoVariant;
    size?: BrandLogoSize;
    alt?: string;
  }>(),
  {
    variant: 'horizontal',
    size: 'md',
    alt: 'Finora',
  },
);

const src = computed<string>(() => {
  switch (props.variant) {
    case 'mark':
      return markLogo;
    case 'stacked':
      return stackedLogo;
    case 'mono':
      return monoDarkLogo;
    case 'horizontal':
    default:
      return horizontalLogo;
  }
});

const sizeClass = computed<string>(() => {
  if (props.variant === 'mark') {
    return props.size === 'sm' ? 'h-7 w-7' : props.size === 'lg' ? 'h-12 w-12' : 'h-9 w-9';
  }

  if (props.variant === 'stacked' || props.variant === 'mono') {
    return props.size === 'sm' ? 'h-16 w-auto' : props.size === 'lg' ? 'h-32 w-auto' : 'h-24 w-auto';
  }

  return props.size === 'sm' ? 'h-8 w-auto' : props.size === 'lg' ? 'h-14 w-auto' : 'h-10 w-auto';
});
</script>

<template>
  <img
    :src="src"
    :alt="props.alt"
    :class="['object-contain select-none', sizeClass]"
  >
</template>
