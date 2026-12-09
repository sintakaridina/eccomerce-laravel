<script setup lang="ts">
import type { ProductDetail, ProductSummary } from '~/types/shop';

const props = defineProps<{
  product: ProductSummary;
}>();

const { request } = useShopApi();
const { addItem } = useCart();

const open = ref(false);
const loading = ref(false);
const detail = ref<ProductDetail | null>(null);
const selectedVariantId = ref('');
const quantity = ref(1);
const adding = ref(false);

async function openModal() {
  open.value = true;
  if (detail.value) return;
  loading.value = true;
  try {
    const res = await request<ProductDetail>(`/api/v1/products/${props.product.slug}`);
    detail.value = res;
    if (res.variants?.length) {
      selectedVariantId.value = res.variants[0].id;
    }
  } finally {
    loading.value = false;
  }
}

const selectedVariant = computed(() =>
  detail.value?.variants.find((v) => v.id === selectedVariantId.value),
);

async function onAddToCart() {
  if (!detail.value || !selectedVariant.value) return;
  adding.value = true;
  try {
    await addItem(detail.value.id, selectedVariant.value.id, quantity.value);
    open.value = false;
  } finally {
    adding.value = false;
  }
}
</script>

<template>
  <div>
    <UButton
      block
      class="h-10 bg-white/85 text-[13px] font-medium text-neutral-950 backdrop-blur-sm hover:bg-white"
      @click.prevent.stop="openModal"
    >
      Choose options
    </UButton>

    <UModal
      v-model:open="open"
      :title="product.name"
      :ui="{
        content: 'max-w-4xl bg-white text-neutral-950 p-0 overflow-hidden',
        header: 'sr-only',
        body: 'p-0 sm:p-0',
      }"
    >
      <template #body>
        <div class="relative grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_380px]">
          <button
            type="button"
            aria-label="Close"
            class="absolute right-4 top-4 z-20 flex size-9 items-center justify-center rounded-full bg-white/85 text-neutral-950 backdrop-blur-sm hover:bg-white"
            @click="open = false"
          >
            <UIcon name="i-lucide-x" class="size-4" />
          </button>

          <!-- Left Product Photo -->
          <div class="aspect-square lg:aspect-auto lg:min-h-[520px] bg-[#f4f4f4] overflow-hidden">
            <img
              v-if="detail?.images?.[0]?.url || product.primary_image"
              :src="detail?.images?.[0]?.url || product.primary_image!"
              :alt="product.name"
              class="size-full object-cover"
            />
          </div>

          <!-- Right Configurator -->
          <div class="flex flex-col justify-between bg-white">
            <div class="flex-1 px-8 pt-8 pb-6 overflow-y-auto">
              <div class="text-center">
                <h2 class="text-2xl font-medium text-neutral-950">{{ product.name }}</h2>
                <p class="mt-1.5 text-[15px] text-[#5c5e62]">
                  {{ formatMoney(selectedVariant?.price_cents ?? product.base_price_cents, product.currency) }}
                </p>
              </div>

              <div v-if="loading" class="py-12 text-center text-sm text-[#5c5e62]">
                Loading options...
              </div>
              <div v-else-if="detail?.variants?.length" class="mt-7">
                <ProductOptionSelector v-model="selectedVariantId" :variants="detail.variants" />
              </div>

              <div class="mt-5 text-center">
                <NuxtLink
                  :to="`/products/${product.slug}`"
                  class="text-[13px] text-[#5c5e62] underline underline-offset-4 hover:text-neutral-950"
                  @click="open = false"
                >
                  View full details
                </NuxtLink>
              </div>
            </div>

            <div class="border-t border-[#ededed] px-8 py-5 space-y-3">
              <div class="flex items-center gap-3">
                <div class="inline-flex h-11 items-center rounded-full bg-[#f4f4f4] p-0.5">
                  <button
                    type="button"
                    class="flex size-9 items-center justify-center rounded-full hover:bg-white"
                    @click="quantity = Math.max(1, quantity - 1)"
                  >
                    <UIcon name="i-lucide-minus" class="size-3.5" />
                  </button>
                  <span class="w-7 text-center text-sm font-medium">{{ quantity }}</span>
                  <button
                    type="button"
                    class="flex size-9 items-center justify-center rounded-full hover:bg-white"
                    @click="quantity = Math.min(99, quantity + 1)"
                  >
                    <UIcon name="i-lucide-plus" class="size-3.5" />
                  </button>
                </div>

                <UButton
                  size="xl"
                  block
                  class="flex-1 bg-neutral-950 text-white hover:bg-neutral-800"
                  :loading="adding"
                  :disabled="!selectedVariant || selectedVariant.stock_available < quantity"
                  @click="onAddToCart"
                >
                  Add to cart
                </UButton>
              </div>
              <p class="text-center text-xs text-[#5c5e62]">Taxes and shipping calculated at checkout.</p>
            </div>
          </div>
        </div>
      </template>
    </UModal>
  </div>
</template>
