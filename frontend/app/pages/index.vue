<script setup lang="ts">
import type { Category, ProductSummary } from '~/types/shop';

const { request } = useShopApi();

const { data: categoriesRes } = await useAsyncData('categories', () =>
  request<{ data: Category[] }>('/api/v1/categories'),
);
const { data: productsRes } = await useAsyncData('featured-products', () =>
  request<{ data: ProductSummary[] }>('/api/v1/products', { query: { per_page: 12, sort: 'newest' } }),
);
</script>

<template>
  <div class="space-y-12">
    <section class="rounded-2xl bg-gradient-to-r from-neutral-900 to-neutral-800 text-white p-8 md:p-14 flex flex-col md:flex-row items-center justify-between gap-8">
      <div class="max-w-xl space-y-4">
        <UBadge color="primary" variant="solid">High-Traffic E-Commerce</UBadge>
        <h1 class="text-3xl md:text-5xl font-bold tracking-tight">Discover Modern Essentials</h1>
        <p class="text-neutral-300">
          Built on Nuxt UI Shop with full-text PostgreSQL search, Redis high-traffic caching, and Stripe &amp; Adyen sandbox checkout.
        </p>
        <div class="flex gap-3 pt-2">
          <UButton to="/search" size="lg">Browse Catalog</UButton>
          <UButton to="/account" size="lg" variant="outline" color="neutral">My Account</UButton>
        </div>
      </div>
    </section>

    <section v-if="categoriesRes?.data?.length" class="space-y-4">
      <h2 class="text-xl font-semibold">Shop by Category</h2>
      <div class="flex flex-wrap gap-2">
        <UButton
          v-for="cat in categoriesRes.data"
          :key="cat.id"
          :to="`/search?category=${cat.slug}`"
          variant="soft"
          color="neutral"
        >
          {{ cat.name }}
        </UButton>
      </div>
    </section>

    <section class="space-y-4">
      <div class="flex items-center justify-between">
        <h2 class="text-xl font-semibold">Featured Products</h2>
        <UButton to="/search" variant="link">View all</UButton>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
        <NuxtLink
          v-for="product in productsRes?.data ?? []"
          :key="product.id"
          :to="`/products/${product.slug}`"
          class="group"
        >
          <UCard class="h-full transition hover:shadow-md">
            <div class="aspect-square rounded-lg bg-neutral-100 dark:bg-neutral-800 mb-3 overflow-hidden flex items-center justify-center">
              <img
                v-if="product.primary_image"
                :src="product.primary_image"
                :alt="product.name"
                class="w-full h-full object-cover group-hover:scale-105 transition"
              />
              <UIcon v-else name="i-lucide-package" class="w-12 h-12 text-neutral-400" />
            </div>
            <p class="text-xs text-neutral-500 uppercase">{{ product.brand }}</p>
            <h3 class="font-semibold line-clamp-1 group-hover:text-primary">{{ product.name }}</h3>
            <p class="font-bold mt-1">{{ formatMoney(product.base_price_cents, product.currency) }}</p>
          </UCard>
        </NuxtLink>
      </div>
    </section>
  </div>
</template>
