<script setup lang="ts">
import type { ProductSummary } from '~/types/shop';

const route = useRoute();
const router = useRouter();
const { request } = useShopApi();

const q = ref(String(route.query.q ?? ''));
const sort = ref(String(route.query.sort ?? 'relevance'));

const { data: res, refresh, pending } = await useAsyncData(
  () => `search-${q.value}-${sort.value}`,
  () => {
    const endpoint = q.value.trim() ? '/api/v1/search' : '/api/v1/products';
    return request<{ data: ProductSummary[]; meta: { total: number } }>(endpoint, {
      query: { q: q.value.trim() || undefined, sort: sort.value, per_page: 24 },
    });
  },
  { watch: [sort] },
);

function onSubmit() {
  router.replace({ query: { q: q.value.trim() || undefined } });
  refresh();
}
</script>

<template>
  <div class="max-w-[90rem] mx-auto px-6 pb-24">
    <div class="pt-12 pb-8 text-center">
      <h1 class="text-[40px]/[1.1] font-medium text-neutral-950">Search</h1>
      <form class="mx-auto mt-6 max-w-lg flex gap-2" @submit.prevent="onSubmit">
        <UInput v-model="q" icon="i-lucide-search" placeholder="Search hoodies, jackets, shoes..." class="flex-1" />
        <UButton type="submit" size="xl" class="bg-neutral-950 text-white">Search</UButton>
      </form>
    </div>

    <div v-if="pending" class="py-12 text-center text-[#5c5e62]">Searching...</div>
    <div v-else-if="!res?.data?.length" class="py-12 text-center text-[#5c5e62]">No products found.</div>
    <div v-else class="grid grid-cols-2 gap-6 lg:grid-cols-4">
      <ProductCard v-for="p in res.data" :key="p.id" :product="p" />
    </div>
  </div>
</template>
