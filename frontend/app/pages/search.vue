<script setup lang="ts">
import type { ProductSummary } from '~/types/shop';

const route = useRoute();
const router = useRouter();
const { request } = useShopApi();

const q = ref(String(route.query.q ?? ''));
const category = ref(String(route.query.category ?? ''));
const sort = ref(String(route.query.sort ?? 'newest'));
const page = ref(Number(route.query.page ?? 1));

const { data: res, refresh, pending } = await useAsyncData(
  'catalog-search',
  () => {
    const endpoint = q.value.trim() ? '/api/v1/search' : '/api/v1/products';
    return request<{ data: ProductSummary[]; meta: { total: number; total_pages: number } }>(endpoint, {
      query: {
        q: q.value.trim() || undefined,
        category: category.value || undefined,
        sort: sort.value,
        page: page.value,
        per_page: 12,
      },
    });
  },
  { watch: [page, sort, category] },
);

function applySearch() {
  page.value = 1;
  router.replace({ query: { q: q.value || undefined, category: category.value || undefined, sort: sort.value } });
  refresh();
}
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col md:flex-row gap-3 items-stretch md:items-center justify-between">
      <form class="flex gap-2 flex-1 max-w-lg" @submit.prevent="applySearch">
        <UInput v-model="q" icon="i-lucide-search" placeholder="Search catalog (full-text + fuzzy)..." class="flex-1" />
        <UButton type="submit">Search</UButton>
      </form>
      <div class="flex gap-2 items-center">
        <select v-model="sort" class="rounded-md border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-900 px-3 py-2 text-sm">
          <option value="newest">Newest</option>
          <option value="price_asc">Price: Low to High</option>
          <option value="price_desc">Price: High to Low</option>
          <option value="relevance">Relevance</option>
        </select>
      </div>
    </div>

    <div v-if="pending" class="py-12 text-center text-neutral-500">Loading products...</div>
    <div v-else-if="!res?.data?.length" class="py-12 text-center text-neutral-500">No products matched your query.</div>
    <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
      <NuxtLink v-for="p in res.data" :key="p.id" :to="`/products/${p.slug}`">
        <UCard class="h-full hover:shadow-md transition">
          <div class="aspect-square rounded-lg bg-neutral-100 dark:bg-neutral-800 mb-3 overflow-hidden flex items-center justify-center">
            <img v-if="p.primary_image" :src="p.primary_image" :alt="p.name" class="w-full h-full object-cover" />
            <UIcon v-else name="i-lucide-package" class="w-10 h-10 text-neutral-400" />
          </div>
          <p class="text-xs text-neutral-500 uppercase">{{ p.brand }}</p>
          <h3 class="font-semibold line-clamp-1">{{ p.name }}</h3>
          <p class="font-bold mt-1">{{ formatMoney(p.base_price_cents, p.currency) }}</p>
        </UCard>
      </NuxtLink>
    </div>
  </div>
</template>
