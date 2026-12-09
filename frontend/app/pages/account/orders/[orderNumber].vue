<script setup lang="ts">
import type { Order } from '~/types/shop';

const route = useRoute();
const { request } = useShopApi();

const orderNumber = computed(() => String(route.params.orderNumber));
const order = ref<Order | null>(null);
const loading = ref(true);
const cancelling = ref(false);

async function loadOrder() {
  loading.value = true;
  try {
    order.value = await request<Order>(`/api/v1/orders/${orderNumber.value}`);
  } finally {
    loading.value = false;
  }
}

onMounted(loadOrder);

async function cancelOrder() {
  cancelling.value = true;
  try {
    order.value = await request<Order>(`/api/v1/orders/${orderNumber.value}/cancel`, { method: 'POST' });
  } finally {
    cancelling.value = false;
  }
}

const formattedDate = computed(() =>
  order.value
    ? new Intl.DateTimeFormat('en-US', { dateStyle: 'long' }).format(new Date(order.value.created_at))
    : '',
);
</script>

<template>
  <div>
    <UButton
      to="/account/orders"
      color="neutral"
      variant="ghost"
      icon="i-lucide-arrow-left"
      label="Back to orders"
      class="-ms-2 h-8 px-2 text-[#5c5e62] hover:text-neutral-950"
    />

    <div v-if="loading" class="py-16 text-center text-sm text-[#5c5e62]">Loading order details...</div>

    <div v-else-if="order" class="mt-4">
      <div class="mb-10 flex flex-wrap items-start justify-between gap-4">
        <div>
          <h2 class="text-[32px]/[1.15] font-medium text-neutral-950">Order {{ order.order_number }}</h2>
          <p class="mt-2 text-[15px] text-[#5c5e62]">Placed on {{ formattedDate }}</p>
          <div class="mt-3.5">
            <span class="inline-flex h-6 items-center rounded-full bg-[#f4f4f4] px-2.5 text-xs font-medium text-[#393c41] capitalize">
              {{ order.status.replace('_', ' ') }}
            </span>
          </div>
        </div>

        <UButton
          v-if="order.status === 'pending_payment'"
          color="error"
          variant="soft"
          size="lg"
          :loading="cancelling"
          label="Cancel order"
          @click="cancelOrder"
        />
      </div>

      <div class="grid items-start gap-12 md:grid-cols-[minmax(0,1fr)_320px]">
        <div>
          <h3 class="mb-2 text-xl font-medium text-neutral-950">Items</h3>
          <ul>
            <li
              v-for="item in order.items"
              :key="item.sku"
              class="flex items-center gap-4 border-b border-[#ededed] py-4"
            >
              <div class="flex size-16 shrink-0 items-center justify-center rounded-lg bg-[#f4f4f4] text-neutral-500">
                <UIcon name="i-lucide-package" class="size-6" />
              </div>
              <div class="min-w-0 grow">
                <p class="text-[15px] font-medium text-neutral-950">{{ item.product_name }}</p>
                <p class="mt-0.5 text-sm text-[#5c5e62]">{{ item.variant_name }} &middot; {{ item.sku }}</p>
                <p class="mt-0.5 text-sm text-[#5c5e62]">Qty: {{ item.quantity }}</p>
              </div>
              <span class="text-[15px] font-medium whitespace-nowrap text-neutral-950">
                {{ formatMoney(item.total_price_cents, order.currency) }}
              </span>
            </li>
          </ul>
        </div>

        <section class="rounded-lg bg-[#f4f4f4] p-6">
          <h3 class="mb-4 text-xl font-medium text-neutral-950">Order summary</h3>
          <dl class="text-sm">
            <div class="flex justify-between gap-4 py-1.5">
              <dt class="text-[#5c5e62]">Subtotal</dt>
              <dd class="text-neutral-950">{{ formatMoney(order.subtotal_cents, order.currency) }}</dd>
            </div>
            <div class="flex justify-between gap-4 py-1.5">
              <dt class="text-[#5c5e62]">Shipping</dt>
              <dd class="text-neutral-950">
                {{ order.shipping_cents === 0 ? 'Free' : formatMoney(order.shipping_cents, order.currency) }}
              </dd>
            </div>
            <div class="flex justify-between gap-4 py-1.5">
              <dt class="text-[#5c5e62]">Tax</dt>
              <dd class="text-neutral-950">{{ formatMoney(order.tax_cents, order.currency) }}</dd>
            </div>
            <div class="mt-2.5 flex justify-between gap-4 border-t border-neutral-950/10 pt-3.5 text-base font-medium text-neutral-950">
              <dt>Total</dt>
              <dd>{{ formatMoney(order.total_cents, order.currency) }}</dd>
            </div>
          </dl>
        </section>
      </div>
    </div>
  </div>
</template>
