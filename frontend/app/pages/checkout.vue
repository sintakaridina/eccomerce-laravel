<script setup lang="ts">
import type { Address, CheckoutResponse } from '~/types/shop';

const { user, fetchMe } = useAuth();
const { cart, fetchCart } = useCart();
const { request, cartSession } = useShopApi();

const provider = ref<'stripe' | 'adyen'>('stripe');
const addresses = ref<Address[]>([]);
const selectedAddressId = ref('');
const showNewAddress = ref(false);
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
  if (user.value && cartSession.value) {
    try {
      await request('/api/v1/cart/merge', {
        method: 'POST',
        body: { session_token: cartSession.value },
      });
      cartSession.value = null;
    } catch {
      // Ignore if guest cart is already merged/empty
    }
  }
  await fetchCart();
  if (user.value) {
    const res = await request<{ data: Address[] }>('/api/v1/me/addresses');
    addresses.value = res.data;
    if (res.data.length) {
      selectedAddressId.value = res.data[0].id;
    } else {
      showNewAddress.value = true;
    }
  }
});

const estimatedTax = computed(() => Math.floor(((cart.value?.subtotal_cents ?? 0) * 1000) / 10000));
const estimatedShipping = computed(() => ((cart.value?.subtotal_cents ?? 0) >= 10000 ? 0 : 500));
const estimatedTotal = computed(() => (cart.value?.subtotal_cents ?? 0) + estimatedTax.value + estimatedShipping.value);

async function createAddressAndSelect() {
  const created = await request<Address>('/api/v1/me/addresses', {
    method: 'POST',
    body: { ...newAddress, is_default_shipping: true },
  });
  addresses.value.push(created);
  selectedAddressId.value = created.id;
  showNewAddress.value = false;
}

async function submitCheckout() {
  errorMsg.value = '';
  if (!selectedAddressId.value) {
    errorMsg.value = 'Please select or save a shipping address first.';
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
    const fetchErr = e as { data?: { detail?: string; title?: string }; message?: string };
    errorMsg.value = fetchErr?.data?.detail || fetchErr?.data?.title || fetchErr?.message || 'Checkout failed.';
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <div class="max-w-[90rem] mx-auto px-6 pb-24">
    <div class="pt-12 pb-8 text-center">
      <p class="text-[13px] text-[#5c5e62] mb-2">Secure Checkout</p>
      <h1 class="text-[40px]/[1.1] font-medium text-neutral-950">Checkout</h1>
    </div>

    <div v-if="!user" class="max-w-md mx-auto py-12 text-center space-y-5 rounded-lg border border-[#ededed] p-8">
      <UIcon name="i-lucide-lock" class="size-10 mx-auto text-neutral-400" />
      <p class="text-[15px] text-[#5c5e62]">Please sign in to complete your order and reserve inventory.</p>
      <UButton to="/account" size="xl" block class="bg-neutral-950 text-white hover:bg-neutral-800">
        Sign in to continue
      </UButton>
    </div>

    <div v-else-if="checkoutResult" class="max-w-xl mx-auto rounded-lg border border-[#ededed] bg-white p-8 space-y-6 text-center">
      <div class="mx-auto size-12 rounded-full bg-green-50 flex items-center justify-center">
        <UIcon name="i-lucide-check" class="size-6 text-green-700" />
      </div>
      <div>
        <p class="text-sm text-[#5c5e62]">Order placed</p>
        <h2 class="text-2xl font-medium text-neutral-950 mt-1">{{ checkoutResult.order.order_number }}</h2>
      </div>
      <dl class="border-y border-[#ededed] py-4 text-sm space-y-2 text-left">
        <div class="flex justify-between">
          <dt class="text-[#5c5e62]">Status</dt>
          <dd class="font-medium capitalize text-neutral-950">{{ checkoutResult.order.status.replace('_', ' ') }}</dd>
        </div>
        <div class="flex justify-between">
          <dt class="text-[#5c5e62]">Payment Provider</dt>
          <dd class="font-medium uppercase text-neutral-950">{{ checkoutResult.payment.provider }}</dd>
        </div>
        <div class="flex justify-between">
          <dt class="text-[#5c5e62]">Payment Reference</dt>
          <dd class="font-mono text-xs text-neutral-950">{{ checkoutResult.payment.provider_payment_id }}</dd>
        </div>
        <div class="flex justify-between">
          <dt class="text-[#5c5e62]">Total</dt>
          <dd class="font-medium text-neutral-950">{{ formatMoney(checkoutResult.order.total_cents, checkoutResult.order.currency) }}</dd>
        </div>
      </dl>
      <div class="space-y-3">
        <UButton :to="checkoutResult.payment.sandbox_url" target="_blank" external block size="xl" class="bg-neutral-950 text-white hover:bg-neutral-800">
          Complete payment
        </UButton>
        <UButton to="/account" variant="soft" color="neutral" block size="xl">
          View order history
        </UButton>
      </div>
    </div>

    <div v-else class="max-w-5xl mx-auto grid grid-cols-1 lg:grid-cols-12 gap-10">
      <div class="lg:col-span-7 space-y-8">
        <!-- 1. Shipping Address -->
        <section class="rounded-lg border border-[#ededed] bg-white p-6 sm:p-8 space-y-5">
          <div class="flex items-center justify-between">
            <h2 class="text-xl font-medium text-neutral-950">1. Shipping address</h2>
            <UButton
              v-if="addresses.length"
              size="sm"
              color="neutral"
              variant="soft"
              :label="showNewAddress ? 'Cancel' : 'Add new'"
              @click="showNewAddress = !showNewAddress"
            />
          </div>

          <div v-if="addresses.length" class="space-y-2.5">
            <label
              v-for="a in addresses"
              :key="a.id"
              class="flex items-start gap-3 rounded-lg border p-4 cursor-pointer transition"
              :class="selectedAddressId === a.id ? 'border-neutral-950 bg-[#f4f4f4]' : 'border-[#ededed] hover:border-[#d0d1d2]'"
            >
              <input v-model="selectedAddressId" type="radio" :value="a.id" class="mt-1 accent-neutral-950" />
              <div class="text-sm">
                <p class="font-medium text-neutral-950">{{ a.label }} · {{ a.recipient_name }}</p>
                <p class="text-[#5c5e62]">{{ a.line1 }}, {{ a.city }} {{ a.postal_code }}</p>
              </div>
            </label>
          </div>

          <form v-if="showNewAddress" class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2" @submit.prevent="createAddressAndSelect">
            <UInput v-model="newAddress.recipient_name" placeholder="Recipient name" required />
            <UInput v-model="newAddress.line1" placeholder="Street address" required />
            <UInput v-model="newAddress.city" placeholder="City" required />
            <UInput v-model="newAddress.postal_code" placeholder="Postal code" required />
            <UButton type="submit" size="xl" color="neutral" variant="soft" class="sm:col-span-2">
              Save shipping address
            </UButton>
          </form>
        </section>

        <!-- 2. Payment Method -->
        <section class="rounded-lg border border-[#ededed] bg-white p-6 sm:p-8 space-y-5">
          <div>
            <h2 class="text-xl font-medium text-neutral-950">2. Payment method</h2>
            <p class="mt-1 text-sm text-[#5c5e62]">Choose your preferred payment gateway to complete this order.</p>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <button
              type="button"
              class="relative flex flex-col justify-between gap-4 rounded-xl border-2 p-5 text-left transition"
              :class="
                provider === 'stripe'
                  ? 'border-neutral-950 bg-[#f8f8f8] shadow-xs'
                  : 'border-[#ededed] bg-white hover:border-[#d0d1d2]'
              "
              @click="provider = 'stripe'"
            >
              <div class="flex items-center justify-between w-full">
                <div class="flex items-center gap-2.5">
                  <span
                    class="flex size-5 items-center justify-center rounded-full border-2"
                    :class="provider === 'stripe' ? 'border-neutral-950' : 'border-[#d0d1d2]'"
                  >
                    <span v-if="provider === 'stripe'" class="size-2.5 rounded-full bg-neutral-950" />
                  </span>
                  <span class="inline-flex items-center rounded-md bg-[#635BFF] px-2.5 py-0.5 text-xs font-bold tracking-wide text-white">
                    stripe
                  </span>
                </div>
                <span
                  v-if="provider === 'stripe'"
                  class="rounded-full bg-neutral-950 px-2.5 py-0.5 text-[11px] font-medium text-white"
                >
                  Selected
                </span>
              </div>

              <div>
                <p class="font-medium text-neutral-950">Pay with Stripe</p>
                <p class="text-xs text-[#5c5e62] mt-1">Fast &amp; secure credit or debit card checkout.</p>
              </div>

              <div class="flex flex-wrap gap-1.5">
                <span class="rounded bg-white border border-[#ededed] px-2 py-0.5 text-[11px] font-medium text-[#393c41]">Visa</span>
                <span class="rounded bg-white border border-[#ededed] px-2 py-0.5 text-[11px] font-medium text-[#393c41]">Mastercard</span>
                <span class="rounded bg-white border border-[#ededed] px-2 py-0.5 text-[11px] font-medium text-[#393c41]">Amex</span>
              </div>
            </button>

            <button
              type="button"
              class="relative flex flex-col justify-between gap-4 rounded-xl border-2 p-5 text-left transition"
              :class="
                provider === 'adyen'
                  ? 'border-neutral-950 bg-[#f8f8f8] shadow-xs'
                  : 'border-[#ededed] bg-white hover:border-[#d0d1d2]'
              "
              @click="provider = 'adyen'"
            >
              <div class="flex items-center justify-between w-full">
                <div class="flex items-center gap-2.5">
                  <span
                    class="flex size-5 items-center justify-center rounded-full border-2"
                    :class="provider === 'adyen' ? 'border-neutral-950' : 'border-[#d0d1d2]'"
                  >
                    <span v-if="provider === 'adyen'" class="size-2.5 rounded-full bg-neutral-950" />
                  </span>
                  <span class="inline-flex items-center rounded-md bg-[#0ABF53] px-2.5 py-0.5 text-xs font-bold tracking-wide text-white">
                    adyen
                  </span>
                </div>
                <span
                  v-if="provider === 'adyen'"
                  class="rounded-full bg-neutral-950 px-2.5 py-0.5 text-[11px] font-medium text-white"
                >
                  Selected
                </span>
              </div>

              <div>
                <p class="font-medium text-neutral-950">Pay with Adyen</p>
                <p class="text-xs text-[#5c5e62] mt-1">Global cards, Apple Pay, and local payment methods.</p>
              </div>

              <div class="flex flex-wrap gap-1.5">
                <span class="rounded bg-white border border-[#ededed] px-2 py-0.5 text-[11px] font-medium text-[#393c41]">Card</span>
                <span class="rounded bg-white border border-[#ededed] px-2 py-0.5 text-[11px] font-medium text-[#393c41]">Apple Pay</span>
                <span class="rounded bg-white border border-[#ededed] px-2 py-0.5 text-[11px] font-medium text-[#393c41]">Local Pay</span>
              </div>
            </button>
          </div>
        </section>
      </div>

      <!-- Order Summary -->
      <aside class="lg:col-span-5">
        <div class="sticky top-24 rounded-lg bg-[#f4f4f4] p-6 sm:p-8 space-y-5">
          <h2 class="text-xl font-medium text-neutral-950">Order summary</h2>

          <div class="divide-y divide-[#ededed] text-sm">
            <div v-for="item in cart?.items ?? []" :key="item.id" class="py-3 flex justify-between gap-4">
              <div>
                <p class="font-medium text-neutral-950">{{ item.product_name }}</p>
                <p class="text-xs text-[#5c5e62]">{{ item.variant_name }} × {{ item.quantity }}</p>
              </div>
              <span class="font-medium text-neutral-950">{{ formatMoney(item.line_total_cents, cart?.currency) }}</span>
            </div>
          </div>

          <dl class="border-t border-[#d0d1d2] pt-4 space-y-2 text-sm">
            <div class="flex justify-between text-[#5c5e62]">
              <dt>Subtotal</dt>
              <dd>{{ formatMoney(cart?.subtotal_cents ?? 0, cart?.currency) }}</dd>
            </div>
            <div class="flex justify-between text-[#5c5e62]">
              <dt>Estimated tax (10%)</dt>
              <dd>{{ formatMoney(estimatedTax, cart?.currency) }}</dd>
            </div>
            <div class="flex justify-between text-[#5c5e62]">
              <dt>Shipping</dt>
              <dd>{{ estimatedShipping === 0 ? 'Free' : formatMoney(estimatedShipping, cart?.currency) }}</dd>
            </div>
            <div class="flex justify-between border-t border-[#d0d1d2] pt-3 text-base font-medium text-neutral-950">
              <dt>Total</dt>
              <dd>{{ formatMoney(estimatedTotal, cart?.currency) }}</dd>
            </div>
          </dl>

          <p v-if="errorMsg" class="rounded-md bg-red-50 px-3.5 py-2.5 text-sm text-red-700">
            {{ errorMsg }}
          </p>

          <UButton
            block
            size="xl"
            class="bg-neutral-950 text-white hover:bg-neutral-800"
            :loading="submitting"
            :disabled="!cart?.items?.length"
            @click="submitCheckout"
          >
            Place order &amp; pay
          </UButton>
        </div>
      </aside>
    </div>
  </div>
</template>
