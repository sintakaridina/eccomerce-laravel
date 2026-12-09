<script setup lang="ts">
import type { Category, ProductSummary } from '~/types/shop';

const route = useRoute();
const { request } = useShopApi();

const slug = computed(() => String(route.params.slug || 'all'));
const sort = ref('newest');

const { data: categoriesRes } = await useAsyncData('collection-tabs', () =>
  request<{ data: Category[] }>('/api/v1/categories'),
);

const activeCategory = computed(() =>
  (categoriesRes.value?.data ?? []).find((c) => c.slug === slug.value),
);

const { data: productsRes, pending } = await useAsyncData(
  () => `collection-${slug.value}-${sort.value}`,
  () =>
    request<{ data: ProductSummary[]; meta: { total: number } }>('/api/v1/products', {
      query: {
        category: slug.value === 'all' ? undefined : slug.value,
        sort: sort.value,
        per_page: 24,
      },
    }),
  { watch: [slug, sort] },
);
</script>

<template>
  <div class="max-w-[90rem] mx-auto px-6 pb-24">
    <div class="pt-12 pb-8 text-center">
      <p class="text-[13px] text-[#5c5e62] mb-2">Collection</p>
      <h1 class="text-[40px]/[1.1] font-medium text-neutral-950">
        {{ slug === 'all' ? 'All products' : activeCategory?.name ?? slug }}
      </h1>
      <p v-if="activeCategory?.description" class="mx-auto mt-3 max-w-lg text-[15px]/[1.6] text-[#5c5e62]">
        {{ activeCategory.description }}
      </p>
    </div>

    <!-- Underlined collection tab bar -->
    <div class="flex items-center justify-center gap-8 overflow-x-auto border-b border-[#ededed] mb-8">
      <NuxtLink
        to="/collections/all"
        class="shrink-0 py-3.5 text-sm font-medium border-b-2 transition-colors"
        :class="slug === 'all' ? 'border-neutral-950 text-neutral-950' : 'border-transparent text-[#5c5e62] hover:text-neutral-950'"
      >
        All
      </NuxtLink>
      <NuxtLink
        v-for="cat in categoriesRes?.data ?? []"
        :key="cat.id"
        :to="`/collections/${cat.slug}`"
        class="shrink-0 py-3.5 text-sm font-medium border-b-2 transition-colors"
        :class="slug === cat.slug ? 'border-neutral-950 text-neutral-950' : 'border-transparent text-[#5c5e62] hover:text-neutral-950'"
      >
        {{ cat.name }}
      </NuxtLink>
    </div>

    <div class="flex items-center justify-between mb-6 text-sm text-[#5c5e62]">
      <span>{{ productsRes?.meta?.total ?? 0 }} products</span>
      <select v-model="sort" class="rounded-md bg-[#f4f4f4] px-3 py-2 text-sm text-neutral-950">
        <option value="newest">Newest</option>
        <option value="price_asc">Price: Low to High</option>
        <option value="price_desc">Price: High to Low</option>
        <option value="rating">Best Rated</option>
      </select>
    </div>

    <div v-if="pending" class="py-16 text-center text-[#5c5e62]">Loading products...</div>
    <div v-else class="grid grid-cols-2 gap-6 lg:grid-cols-4">
      <ProductCard v-for="p in productsRes?.data ?? []" :key="p.id" :product="p" />
    </div>
  </div>
</template>
