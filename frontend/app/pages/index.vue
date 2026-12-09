<script setup lang="ts">
import type { HeroSlide } from '~/components/HomeHero.vue';
import type { Category, ProductSummary } from '~/types/shop';

const { request } = useShopApi();

const { data: categoriesRes } = await useAsyncData('home-categories', () =>
  request<{ data: Category[] }>('/api/v1/categories'),
);
const { data: productsRes } = await useAsyncData('home-bestsellers', () =>
  request<{ data: ProductSummary[] }>('/api/v1/products', { query: { per_page: 4, sort: 'rating' } }),
);

const collections = computed(() =>
  (categoriesRes.value?.data ?? []).filter((c) => Boolean(c.image_url)),
);

const slides = computed<HeroSlide[]>(() => {
  const heroCols = collections.value.slice(0, 4);
  const [intro, ...featured] = heroCols;
  const list: HeroSlide[] = [
    {
      title: 'Nuxt Shop',
      text: 'A modern, high-traffic e-commerce storefront built with Nuxt UI.',
      imageUrl: intro?.image_url,
      primary: { label: 'Shop all products', to: '/collections/all' },
      secondary: intro ? { label: `Explore ${intro.name}`, to: `/collections/${intro.slug}` } : undefined,
    },
  ];
  for (const col of featured) {
    list.push({
      title: col.name,
      text: col.description,
      imageUrl: col.image_url,
      primary: { label: `Shop ${col.name}`, to: `/collections/${col.slug}` },
      secondary: { label: 'View all products', to: '/collections/all' },
    });
  }
  return list;
});

const pairOne = computed(() => collections.value.slice(4, 6));
const pairTwo = computed(() => collections.value.slice(6, 8));
</script>

<template>
  <div>
    <h1 class="sr-only">Nuxt Shop</h1>

    <HomeHero :slides="slides" />

    <div v-if="pairOne.length" class="grid md:grid-cols-2">
      <HomePanel
        v-for="col in pairOne"
        :key="col.id"
        :title="col.name"
        :text="col.description"
        :image-url="col.image_url"
        :to="`/collections/${col.slug}`"
        :label="`Shop ${col.name}`"
      />
    </div>

    <section v-if="productsRes?.data?.length" class="max-w-[90rem] mx-auto px-6 pt-24 pb-26">
      <div class="mb-12 text-center">
        <h2 class="text-4xl font-medium text-neutral-950">Bestsellers</h2>
        <p class="mx-auto mt-2 max-w-lg text-[15px]/[1.6] text-[#5c5e62]">
          Our most-loved essentials, crafted for everyday comfort and style.
        </p>
      </div>

      <div class="grid grid-cols-2 gap-6 lg:grid-cols-4">
        <ProductCard
          v-for="product in productsRes.data"
          :key="product.id"
          :product="product"
          :quick-add="false"
        />
      </div>

      <div class="mt-12 flex justify-center">
        <UButton
          size="xl"
          label="Shop all products"
          to="/collections/all"
          class="w-full max-w-90 md:w-auto md:min-w-60 bg-neutral-950 text-white hover:bg-neutral-800"
        />
      </div>
    </section>

    <div v-if="pairTwo.length" class="grid md:grid-cols-2">
      <HomePanel
        v-for="col in pairTwo"
        :key="col.id"
        :title="col.name"
        :text="col.description"
        :image-url="col.image_url"
        :to="`/collections/${col.slug}`"
        :label="`Shop ${col.name}`"
      />
    </div>
  </div>
</template>
