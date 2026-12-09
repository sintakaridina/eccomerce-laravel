<script setup lang="ts">
import type { ProductDetail } from '~/types/shop';

const route = useRoute();
const { request } = useShopApi();
const { addItem } = useCart();

const { data: product, error } = await useAsyncData(`product-${route.params.slug}`, () =>
  request<ProductDetail>(`/api/v1/products/${route.params.slug}`),
);

const selectedVariantId = ref<string>('');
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
  <div v-if="error || !product" class="py-16 text-center space-y-4">
    <h1 class="text-2xl font-bold">Product Not Found</h1>
    <UButton to="/search">Back to Catalog</UButton>
  </div>

  <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-10">
    <div class="aspect-square rounded-2xl bg-neutral-100 dark:bg-neutral-800 overflow-hidden flex items-center justify-center">
      <img
        v-if="product.images?.[0]?.url || product.primary_image"
        :src="product.images?.[0]?.url || product.primary_image!"
        :alt="product.name"
        class="w-full h-full object-cover"
      />
      <UIcon v-else name="i-lucide-package" class="w-20 h-20 text-neutral-400" />
    </div>

    <div class="space-y-6">
      <div>
        <p class="text-sm text-neutral-500 uppercase">{{ product.brand }}</p>
        <h1 class="text-3xl font-bold mt-1">{{ product.name }}</h1>
        <p class="text-2xl font-bold text-primary mt-2">
          {{ formatMoney(selectedVariant?.price_cents ?? product.base_price_cents, product.currency) }}
        </p>
      </div>

      <p class="text-neutral-600 dark:text-neutral-300 leading-relaxed">{{ product.description }}</p>

      <div v-if="product.variants.length" class="space-y-2">
        <p class="text-sm font-medium">Select Variant</p>
        <div class="flex flex-wrap gap-2">
          <UButton
            v-for="v in product.variants"
            :key="v.id"
            :variant="selectedVariantId === v.id ? 'solid' : 'outline'"
            :disabled="v.stock_available <= 0"
            @click="selectedVariantId = v.id"
          >
            {{ v.name }} ({{ v.stock_available }} in stock)
          </UButton>
        </div>
      </div>

      <div class="flex items-center gap-3 pt-2">
        <UInput v-model.number="quantity" type="number" min="1" max="99" class="w-24" />
        <UButton
          size="lg"
          icon="i-lucide-shopping-cart"
          :loading="adding"
          :disabled="!selectedVariant || selectedVariant.stock_available < quantity"
          @click="handleAddToCart"
        >
          Add to Cart
        </UButton>
      </div>
    </div>
  </div>
</template>
