<script setup lang="ts">
import type { ProductDetail } from '~/types/shop';

const route = useRoute();
const { request } = useShopApi();
const { addItem } = useCart();

const { data: product, error } = await useAsyncData(`product-${route.params.slug}`, () =>
  request<ProductDetail>(`/api/v1/products/${route.params.slug}`),
);

const selectedVariantId = ref('');
const activeImageIndex = ref(0);
const quantity = ref(1);
const adding = ref(false);

watchEffect(() => {
  if (product.value?.variants?.length && !selectedVariantId.value) {
    selectedVariantId.value = product.value.variants[0].id;
  }
});

const selectedVariant = computed(() =>
  product.value?.variants.find((v) => v.id === selectedVariantId.value),
);

const activeImage = computed(
  () => product.value?.images?.[activeImageIndex.value]?.url || product.value?.primary_image,
);

async function handleAddToCart() {
  if (!product.value || !selectedVariant.value) return;
  adding.value = true;
  try {
    await addItem(product.value.id, selectedVariant.value.id, quantity.value);
  } finally {
    adding.value = false;
  }
}
</script>

<template>
  <div class="max-w-[90rem] mx-auto px-6 py-12">
    <div v-if="error || !product" class="py-20 text-center space-y-4">
      <h1 class="text-3xl font-medium">Product not found</h1>
      <UButton to="/collections/all" size="xl" class="bg-neutral-950 text-white">Back to catalog</UButton>
    </div>

    <div v-else class="grid grid-cols-1 lg:grid-cols-12 gap-12">
      <!-- Product Gallery -->
      <div class="lg:col-span-7 space-y-4">
        <div class="aspect-square rounded-lg bg-[#f4f4f4] overflow-hidden">
          <img v-if="activeImage" :src="activeImage" :alt="product.name" class="size-full object-cover" />
        </div>
        <div v-if="product.images?.length > 1" class="grid grid-cols-4 gap-3">
          <button
            v-for="(img, idx) in product.images"
            :key="img.id"
            type="button"
            class="aspect-square rounded-lg bg-[#f4f4f4] overflow-hidden border-2 transition"
            :class="idx === activeImageIndex ? 'border-neutral-950' : 'border-transparent opacity-70 hover:opacity-100'"
            @click="activeImageIndex = idx"
          >
            <img :src="img.url" :alt="img.alt_text" class="size-full object-cover" />
          </button>
        </div>
      </div>

      <!-- Product Form -->
      <div class="lg:col-span-5 space-y-6">
        <div>
          <p class="text-[13px] text-[#5c5e62] uppercase tracking-wide">{{ product.brand }}</p>
          <h1 class="text-3xl sm:text-4xl font-medium text-neutral-950 mt-1">{{ product.name }}</h1>
          <p class="text-2xl font-medium text-neutral-950 mt-3">
            {{ formatMoney(selectedVariant?.price_cents ?? product.base_price_cents, product.currency) }}
          </p>
        </div>

        <p class="text-[15px]/[1.7] text-[#393c41]">{{ product.description }}</p>

        <div v-if="product.variants.length" class="space-y-3">
          <p class="text-sm font-medium text-neutral-950">Options</p>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="v in product.variants"
              :key="v.id"
              type="button"
              :disabled="v.stock_available <= 0"
              class="px-4 py-2 rounded-md text-sm font-medium border transition"
              :class="selectedVariantId === v.id
                ? 'bg-neutral-950 text-white border-neutral-950'
                : 'bg-white text-neutral-950 border-[#d0d1d2] hover:border-neutral-950 disabled:opacity-40'"
              @click="selectedVariantId = v.id"
            >
              {{ v.name }}
            </button>
          </div>
          <p v-if="selectedVariant" class="text-xs text-[#5c5e62]">
            SKU: {{ selectedVariant.sku }} · {{ selectedVariant.stock_available }} in stock
          </p>
        </div>

        <div class="flex items-center gap-3 pt-2">
          <UInput v-model.number="quantity" type="number" min="1" max="99" class="w-24" />
          <UButton
            size="xl"
            block
            class="flex-1 bg-neutral-950 text-white hover:bg-neutral-800"
            :loading="adding"
            :disabled="!selectedVariant || selectedVariant.stock_available < quantity"
            @click="handleAddToCart"
          >
            Add to cart
          </UButton>
        </div>
      </div>
    </div>
  </div>
</template>
