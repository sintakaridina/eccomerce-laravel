<script setup lang="ts">
import type { ProductSummary } from '~/types/shop';

const props = withDefaults(
  defineProps<{
    product: ProductSummary;
    quickAdd?: boolean;
  }>(),
  { quickAdd: true },
);

const url = computed(() => `/products/${props.product.slug}`);
</script>

<template>
  <article class="group text-center">
    <div class="relative aspect-square overflow-hidden rounded-lg bg-[#f4f4f4]">
      <NuxtLink :to="url" class="block size-full">
        <img
          v-if="product.primary_image"
          :src="product.primary_image"
          :alt="product.name"
          loading="lazy"
          class="size-full object-cover transition-transform duration-600 ease-out group-hover:scale-105"
        />
        <div v-else class="size-full flex items-center justify-center">
          <UIcon name="i-lucide-package" class="size-12 text-neutral-400" />
        </div>
      </NuxtLink>

      <div
        v-if="quickAdd"
        class="absolute inset-x-3 bottom-3 transition duration-250 lg:translate-y-2 lg:opacity-0 lg:group-hover:translate-y-0 lg:group-hover:opacity-100"
      >
        <UButton
          :to="url"
          block
          class="h-10 bg-white/85 text-[13px] font-medium text-neutral-950 backdrop-blur-sm hover:bg-white"
        >
          Choose options
        </UButton>
      </div>
    </div>

    <NuxtLink :to="url" class="mt-4 block">
      <h3 class="text-[15px] font-medium text-neutral-950 line-clamp-1">
        {{ product.name }}
      </h3>
      <p class="mt-1 text-sm text-[#5c5e62]">
        {{ formatMoney(product.base_price_cents, product.currency) }}
      </p>
    </NuxtLink>
  </article>
</template>
