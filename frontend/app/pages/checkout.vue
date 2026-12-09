<script setup lang="ts">
import type { Address, CheckoutResponse } from '~/types/shop';

const { user, fetchMe } = useAuth();
const { cart, fetchCart } = useCart();
const { request } = useShopApi();

const provider = ref<'stripe' | 'adyen'>('stripe');
const addresses = ref<Address[]>([]);
const selectedAddressId = ref('');
const newAddress = reactive({
  label: 'Home',
  recipient_name: '',
  line1: '',
  city: '',
  postal_code: '',
  country_code: 'US',
});
const submitting = ref(false);
const checkoutResult = ref<CheckoutResponse | null>(null);
const errorMsg = ref('');

onMounted(async () => {
  await fetchMe();
  await fetchCart();
  if (user.value) {
    const res = await request<{ data: Address[] }>('/api/v1/me/addresses');
    addresses.value = res.data;
    if (res.data.length) selectedAddressId.value = res.data[0].id;
  }
});

async function createAddressAndSelect() {
  const created = await request<Address>('/api/v1/me/addresses', {
    method: 'POST',
    body: { ...newAddress, is_default_shipping: true },
  });
  addresses.value.push(created);
  selectedAddressId.value = created.id;
}

async function submitCheckout() {
  errorMsg.value = '';
  if (!selectedAddressId.value) {
    errorMsg.value = 'Please select or add a shipping address.';
    return;
  }
  submitting.value = true;
  try {
    const idempotencyKey = `chk-${crypto.randomUUID()}`;
    checkoutResult.value = await request<CheckoutResponse>('/api/v1/checkout', {
      method: 'POST',
      headers: { 'Idempotency-Key': idempotencyKey },
      body: {
        provider: provider.value,
        shipping_address_id: selectedAddressId.value,
      },
    });
    await fetchCart();
  } catch (e: unknown) {
    errorMsg.value = e instanceof Error ? e.message : 'Checkout failed';
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <div v-if="!user" class="py-16 text-center space-y-4">
    <h1 class="text-2xl font-bold">Please Sign In to Checkout</h1>
    <UButton to="/account">Go to Sign In</UButton>
  </div>

  <div v-else-if="checkoutResult" class="max-w-xl mx-auto">
    <UCard>
      <template #header>
        <h1 class="text-xl font-bold text-green-600">Order Created: {{ checkoutResult.order.order_number }}</h1>
      </template>
      <div class="space-y-3">
        <p>Status: <UBadge>{{ checkoutResult.order.status }}</UBadge></p>
        <p>Total: <strong>{{ formatMoney(checkoutResult.order.total_cents, checkoutResult.order.currency) }}</strong></p>
        <p>Provider: <strong class="uppercase">{{ checkoutResult.payment.provider }}</strong> (<code>{{ checkoutResult.payment.provider_payment_id }}</code>)</p>
        <UButton :to="checkoutResult.payment.sandbox_url" target="_blank" external block size="lg">
          Open Payment Sandbox Simulator (Approve / Decline)
        </UButton>
        <UButton to="/account" variant="outline" block>View Order History</UButton>
      </div>
    </UCard>
  </div>

  <div v-else class="grid grid-cols-1 lg:grid-cols-3 gap-8">
    <div class="lg:col-span-2 space-y-6">
      <UCard>
        <template #header><h2 class="font-semibold">1. Shipping Address</h2></template>
        <div v-if="addresses.length" class="space-y-2 mb-4">
          <label v-for="a in addresses" :key="a.id" class="flex items-center gap-2 p-3 border rounded-lg cursor-pointer">
            <input v-model="selectedAddressId" type="radio" :value="a.id" />
            <span><strong>{{ a.label }}</strong> — {{ a.recipient_name }}, {{ a.line1 }}, {{ a.city }} {{ a.postal_code }}</span>
          </label>
        </div>
        <form class="grid grid-cols-1 sm:grid-cols-2 gap-3" @submit.prevent="createAddressAndSelect">
          <UInput v-model="newAddress.recipient_name" placeholder="Recipient Name" required />
          <UInput v-model="newAddress.line1" placeholder="Street Address" required />
          <UInput v-model="newAddress.city" placeholder="City" required />
          <UInput v-model="newAddress.postal_code" placeholder="Postal Code" required />
          <UButton type="submit" variant="soft" class="sm:col-span-2">Save New Address</UButton>
        </form>
      </UCard>

      <UCard>
        <template #header><h2 class="font-semibold">2. Payment Sandbox Provider</h2></template>
        <div class="flex gap-4">
          <UButton :variant="provider === 'stripe' ? 'solid' : 'outline'" @click="provider = 'stripe'">
            Stripe Sandbox
          </UButton>
          <UButton :variant="provider === 'adyen' ? 'solid' : 'outline'" @click="provider = 'adyen'">
            Adyen Sandbox
          </UButton>
        </div>
      </UCard>
    </div>

    <UCard class="h-fit">
      <template #header><h2 class="font-semibold">Order Summary</h2></template>
      <div class="space-y-2 text-sm">
        <div v-for="item in cart?.items ?? []" :key="item.id" class="flex justify-between">
          <span>{{ item.product_name }} × {{ item.quantity }}</span>
          <span>{{ formatMoney(item.line_total_cents, cart?.currency) }}</span>
        </div>
        <div class="border-t pt-2 flex justify-between font-bold text-base">
          <span>Subtotal</span>
          <span>{{ formatMoney(cart?.subtotal_cents ?? 0, cart?.currency) }}</span>
        </div>
      </div>
      <p v-if="errorMsg" class="text-sm text-red-500 mt-3">{{ errorMsg }}</p>
      <template #footer>
        <UButton block size="lg" :loading="submitting" :disabled="!cart?.items?.length" @click="submitCheckout">
          Place Order &amp; Pay
        </UButton>
      </template>
    </UCard>
  </div>
</template>
