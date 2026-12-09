<script setup lang="ts">
import type { Address, CheckoutResponse } from '~/types/shop';

const { user, fetchMe } = useAuth();
const { cart, fetchCart } = useCart();
const { request, cartSession } = useShopApi();

const provider = ref<'stripe' | 'adyen'>('stripe');
const config = useRuntimeConfig();

const cardForm = reactive({
  holderName: 'Alex Mercer',
  number: '4242 4242 4242 4242',
  expiry: '12/28',
  cvc: '424',
});

const TEST_CARDS = {
  stripe: [
    { label: 'Success (Visa)', number: '4242 4242 4242 4242', expiry: '12/28', cvc: '424', outcome: 'succeeded' as const },
    { label: 'Declined', number: '4000 0000 0000 0002', expiry: '12/28', cvc: '111', outcome: 'failed' as const },
    { label: 'Pending / 3DS', number: '4000 0000 0000 3220', expiry: '12/28', cvc: '322', outcome: 'pending' as const },
  ],
  adyen: [
    { label: 'Authorised (Visa)', number: '4111 1111 1111 1111', expiry: '03/30', cvc: '737', outcome: 'succeeded' as const },
    { label: 'Refused', number: '4111 1111 1111 0000', expiry: '03/30', cvc: '000', outcome: 'failed' as const },
    { label: 'Pending / 3DS', number: '5500 0000 0000 0004', expiry: '03/30', cvc: '737', outcome: 'pending' as const },
  ],
};

function selectProvider(p: 'stripe' | 'adyen') {
  provider.value = p;
  const first = TEST_CARDS[p][0];
  cardForm.number = first.number;
  cardForm.expiry = first.expiry;
  cardForm.cvc = first.cvc;
}

function applyTestCard(card: { number: string; expiry: string; cvc: string }) {
  cardForm.number = card.number;
  cardForm.expiry = card.expiry;
  cardForm.cvc = card.cvc;
}

function resolveCardOutcome(): 'succeeded' | 'failed' | 'pending' {
  const digits = cardForm.number.replace(/\s+/g, '');
  const matched = TEST_CARDS[provider.value].find((c) => c.number.replace(/\s+/g, '') === digits);
  return matched ? matched.outcome : 'succeeded';
}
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
const polling = ref(false);
const show3dsModal = ref(false);
const confirming3ds = ref(false);
let pollTimer: ReturnType<typeof setInterval> | null = null;

function stopPolling() {
  if (pollTimer) {
    clearInterval(pollTimer);
    pollTimer = null;
  }
  polling.value = false;
}

onBeforeUnmount(stopPolling);

function startOrderStatusPolling(orderNumber: string) {
  stopPolling();
  polling.value = true;
  let attempts = 0;

  pollTimer = setInterval(async () => {
    attempts++;
    try {
      const latest = await request<CheckoutResponse['order']>(`/api/v1/orders/${orderNumber}`);
      if (checkoutResult.value) {
        checkoutResult.value = { ...checkoutResult.value, order: latest };
      }
      if (latest.status !== 'pending_payment' || attempts >= 25) {
        stopPolling();
        await fetchCart();
      }
    } catch {
      if (attempts >= 25) stopPolling();
    }
  }, 1000);
}

async function resolve3dsChallenge(outcome: 'succeeded' | 'failed') {
  if (!checkoutResult.value) return;
  confirming3ds.value = true;
  try {
    await $fetch(`${config.public.paymentSandboxUrl}/sandbox/payments/${checkoutResult.value.payment.provider_payment_id}/trigger`, {
      method: 'POST',
      body: { outcome, delay_ms: 1200 },
    });
    show3dsModal.value = false;
    startOrderStatusPolling(checkoutResult.value.order.order_number);
  } finally {
    confirming3ds.value = false;
  }
}

function resetCheckoutForRetry() {
  stopPolling();
  checkoutResult.value = null;
  errorMsg.value = '';
  fetchCart();
}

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
  if (!cardForm.holderName.trim() || cardForm.number.replace(/\s+/g, '').length < 12) {
    errorMsg.value = 'Please enter valid card details.';
    return;
  }
  submitting.value = true;
  try {
    const idempotencyKey = `chk-${crypto.randomUUID()}`;
    const res = await request<CheckoutResponse>('/api/v1/checkout', {
      method: 'POST',
      headers: { 'Idempotency-Key': idempotencyKey },
      body: {
        provider: provider.value,
        shipping_address_id: selectedAddressId.value,
      },
    });

    const outcome = resolveCardOutcome();
    checkoutResult.value = res;

    if (outcome === 'pending') {
      // Realistic inline 3D Secure bank verification challenge
      show3dsModal.value = true;
    } else {
      // Schedule realistic async webhook callback (~2.2s) and auto-poll order status
      void $fetch(`${config.public.paymentSandboxUrl}/sandbox/payments/${res.payment.provider_payment_id}/trigger`, {
        method: 'POST',
        body: { outcome, delay_ms: 2200 },
      }).catch(() => {});
      startOrderStatusPolling(res.order.order_number);
    }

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
      <!-- State 1: Pending / Processing async webhook callback -->
      <template v-if="checkoutResult.order.status === 'pending_payment'">
        <div class="mx-auto size-14 rounded-full bg-[#f4f4f4] flex items-center justify-center">
          <UIcon name="i-lucide-loader-2" class="size-7 text-neutral-950 animate-spin" />
        </div>
        <div>
          <p class="text-sm text-[#5c5e62]">Authorizing with {{ checkoutResult.payment.provider === 'stripe' ? 'Stripe' : 'Adyen' }}...</p>
          <h2 class="text-2xl font-medium text-neutral-950 mt-1">Processing your payment</h2>
          <p class="text-sm text-[#5c5e62] mt-2">
            Please wait while we confirm your transaction. This page will update automatically.
          </p>
        </div>
      </template>

      <!-- State 2: Paid / Confirmed -->
      <template v-else-if="checkoutResult.order.status === 'paid'">
        <div class="mx-auto size-14 rounded-full bg-green-50 flex items-center justify-center">
          <UIcon name="i-lucide-check" class="size-7 text-green-700" />
        </div>
        <div>
          <p class="text-sm text-green-700 font-medium">Payment confirmed</p>
          <h2 class="text-2xl font-medium text-neutral-950 mt-1">Thank you for your order!</h2>
          <p class="text-sm text-[#5c5e62] mt-2">
            Your payment was authorized and your order is now being prepared.
          </p>
        </div>
      </template>

      <!-- State 3: Declined / Cancelled -->
      <template v-else>
        <div class="mx-auto size-14 rounded-full bg-red-50 flex items-center justify-center">
          <UIcon name="i-lucide-x" class="size-7 text-red-700" />
        </div>
        <div>
          <p class="text-sm text-red-700 font-medium">Payment declined</p>
          <h2 class="text-2xl font-medium text-neutral-950 mt-1">Your card was not authorized</h2>
          <p class="text-sm text-[#5c5e62] mt-2">
            No charges were made and reserved items have been released. You can try another payment method.
          </p>
        </div>
      </template>

      <dl class="border-y border-[#ededed] py-4 text-sm space-y-2.5 text-left">
        <div class="flex justify-between">
          <dt class="text-[#5c5e62]">Order number</dt>
          <dd class="font-medium text-neutral-950">{{ checkoutResult.order.order_number }}</dd>
        </div>
        <div class="flex justify-between">
          <dt class="text-[#5c5e62]">Status</dt>
          <dd>
            <span
              class="inline-flex h-6 items-center rounded-full px-2.5 text-xs font-medium capitalize"
              :class="
                checkoutResult.order.status === 'paid'
                  ? 'bg-green-50 text-green-700'
                  : checkoutResult.order.status === 'pending_payment'
                    ? 'bg-amber-50 text-amber-700'
                    : 'bg-red-50 text-red-700'
              "
            >
              {{ checkoutResult.order.status.replace('_', ' ') }}
            </span>
          </dd>
        </div>
        <div class="flex justify-between">
          <dt class="text-[#5c5e62]">Payment method</dt>
          <dd class="font-medium uppercase text-neutral-950">{{ checkoutResult.payment.provider }}</dd>
        </div>
        <div class="flex justify-between">
          <dt class="text-[#5c5e62]">Total</dt>
          <dd class="font-medium text-neutral-950">{{ formatMoney(checkoutResult.order.total_cents, checkoutResult.order.currency) }}</dd>
        </div>
      </dl>

      <div class="space-y-3">
        <UButton
          v-if="checkoutResult.order.status === 'pending_payment' && !polling"
          block
          size="xl"
          class="bg-neutral-950 text-white hover:bg-neutral-800"
          @click="show3dsModal = true"
        >
          Complete 3D Secure verification
        </UButton>
        <UButton
          v-else-if="checkoutResult.order.status === 'paid'"
          :to="`/account/orders/${checkoutResult.order.order_number}`"
          block
          size="xl"
          class="bg-neutral-950 text-white hover:bg-neutral-800"
        >
          View order details
        </UButton>
        <UButton
          v-else-if="checkoutResult.order.status === 'cancelled'"
          block
          size="xl"
          class="bg-neutral-950 text-white hover:bg-neutral-800"
          @click="resetCheckoutForRetry"
        >
          Try another card
        </UButton>
        <UButton to="/collections/all" variant="soft" color="neutral" block size="xl" class="bg-[#f4f4f4] text-neutral-950">
          Continue shopping
        </UButton>
      </div>
    </div>

    <!-- Inline Realistic 3D Secure Bank Verification Modal -->
    <UModal
      v-model:open="show3dsModal"
      title="3D Secure Verification"
      description="Your bank requires additional verification to authorize this payment."
      :ui="{ content: 'bg-white text-neutral-950 max-w-md' }"
    >
      <template #body>
        <div v-if="checkoutResult" class="space-y-4 text-sm">
          <div class="rounded-lg bg-[#f4f4f4] p-4 space-y-1.5">
            <div class="flex justify-between">
              <span class="text-[#5c5e62]">Merchant</span>
              <span class="font-medium text-neutral-950">Nuxt Shop</span>
            </div>
            <div class="flex justify-between">
              <span class="text-[#5c5e62]">Amount</span>
              <span class="font-medium text-neutral-950">{{ formatMoney(checkoutResult.order.total_cents, checkoutResult.order.currency) }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-[#5c5e62]">Card</span>
              <span class="font-mono text-xs text-neutral-950">•••• {{ cardForm.number.slice(-4) }}</span>
            </div>
          </div>
          <p class="text-xs text-[#5c5e62]">
            Confirm this transaction with your card issuer to complete payment.
          </p>
        </div>
      </template>
      <template #footer>
        <div class="flex w-full justify-end gap-3">
          <UButton
            color="neutral"
            variant="soft"
            size="xl"
            :disabled="confirming3ds"
            label="Decline"
            class="bg-[#f4f4f4] text-neutral-950"
            @click="resolve3dsChallenge('failed')"
          />
          <UButton
            size="xl"
            :loading="confirming3ds"
            label="Authorize payment"
            class="bg-neutral-950 text-white hover:bg-neutral-800"
            @click="resolve3dsChallenge('succeeded')"
          />
        </div>
      </template>
    </UModal>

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
              @click="selectProvider('stripe')"
            >
              <div class="flex items-center justify-between w-full">
                <div class="flex items-center gap-3">
                  <span
                    class="flex size-5 shrink-0 items-center justify-center rounded-full border-2"
                    :class="provider === 'stripe' ? 'border-neutral-950' : 'border-[#d0d1d2]'"
                  >
                    <span v-if="provider === 'stripe'" class="size-2.5 rounded-full bg-neutral-950" />
                  </span>
                  <!-- Stripe Official Wordmark SVG -->
                  <svg class="h-6 w-auto" viewBox="0 0 60 25" fill="none" xmlns="http://www.w3.org/2000/svg" aria-label="Stripe">
                    <path
                      fill-rule="evenodd"
                      clip-rule="evenodd"
                      d="M59.64 14.28C59.64 10.17 57.65 6.93 53.85 6.93C50.03 6.93 47.72 10.17 47.72 14.24C47.72 19.07 50.45 21.5 54.37 21.5C56.28 21.5 57.72 21.07 58.81 20.46V17.24C57.72 17.79 56.47 18.13 54.89 18.13C53.34 18.13 51.97 17.58 51.79 15.7H59.6C59.6 15.49 59.64 14.65 59.64 14.28ZM51.75 12.76C51.75 10.96 52.85 10.21 53.85 10.21C54.83 10.21 55.87 10.96 55.87 12.76H51.75ZM41.52 6.93C39.95 6.93 38.94 7.67 38.38 8.18L38.17 7.19H34.62V25L38.65 24.14L38.66 19.83C39.24 20.25 40.1 20.85 41.5 20.85C44.37 20.85 46.98 18.54 46.98 13.84C46.96 9.54 44.32 6.93 41.52 6.93ZM40.55 17.34C39.6 17.34 39.04 17 38.66 16.58L38.64 11.42C39.06 10.95 39.64 10.63 40.55 10.63C42.01 10.63 43.02 12.27 43.02 13.97C43.02 15.71 42.03 17.34 40.55 17.34ZM29.4 5.95L33.45 5.09V1.82L29.4 2.67V5.95ZM33.45 7.21H29.4V21.22H33.45V7.21ZM25.07 8.4L24.81 7.21H21.33V21.22H25.37V11.73C26.32 10.48 27.94 10.71 28.44 10.89V7.21C27.92 7.01 26.02 6.66 25.07 8.4ZM17 3.74L13.06 4.58L13.04 17.53C13.04 19.92 14.84 21.51 17.24 21.51C18.56 21.51 19.53 21.27 20.06 20.98V17.71C19.55 17.92 17.01 18.65 17.01 16.29V10.61H20.06V7.21H17.01L17 3.74ZM5.59 11.27C5.59 10.64 6.11 10.4 6.96 10.4C8.19 10.4 9.74 10.77 10.97 11.44V7.64C9.63 7.11 8.31 6.9 6.96 6.9C3.68 6.9 1.5 8.61 1.5 11.48C1.5 15.95 7.66 15.24 7.66 17.16C7.66 17.9 7.02 18.14 6.12 18.14C4.79 18.14 3.09 17.59 1.74 16.85V20.7C3.23 21.34 4.74 21.61 6.12 21.61C9.48 21.61 11.79 19.95 11.79 17.05C11.77 12.23 5.59 13.09 5.59 11.27Z"
                      fill="#635BFF"
                    />
                  </svg>
                </div>
                <span
                  v-if="provider === 'stripe'"
                  class="rounded-full bg-neutral-950 px-2.5 py-0.5 text-[11px] font-medium text-white"
                >
                  Selected
                </span>
              </div>

              <div>
                <p class="font-medium text-neutral-950">Credit or debit card</p>
                <p class="text-xs text-[#5c5e62] mt-1">Instant encrypted card payment processed by Stripe.</p>
              </div>

              <div class="flex items-center gap-2">
                <!-- Visa SVG -->
                <span class="inline-flex h-7 w-11 items-center justify-center rounded border border-[#e5e5e5] bg-white px-1.5">
                  <svg viewBox="0 0 48 16" class="h-3.5 w-auto" fill="none" xmlns="http://www.w3.org/2000/svg" aria-label="Visa">
                    <path d="M19.2 1.2L16.1 14.8H12.4L15.5 1.2H19.2ZM34.5 10.1L36.4 4.8L37.5 10.1H34.5ZM38.6 14.8H42L39 1.2H35.9C35.1 1.2 34.4 1.7 34.1 2.4L28.8 14.8H32.7L33.5 12.6H38.2L38.6 14.8ZM28.9 10.4C28.9 6.8 23.9 6.6 24 5C24 4.5 24.5 4 25.5 3.9C26.7 3.8 28.2 4.1 29.2 4.6L29.9 1.5C28.9 1.1 27.6 0.8 26 0.8C22.3 0.8 19.7 2.8 19.7 5.6C19.7 7.7 21.6 8.8 23 9.5C24.4 10.2 24.9 10.7 24.9 11.3C24.9 12.3 23.7 12.7 22.6 12.7C21 12.7 19.9 12.3 19.1 11.9L18.4 15.1C19.4 15.5 21 15.9 22.7 15.9C26.6 15.9 28.9 13.9 28.9 10.4ZM12.9 1.2L7 14.8H3.1L0.2 3.8C0 3.1 -0.1 2.8 -0.6 2.5C-1.4 2.1 -2.7 1.7 -3.8 1.4L-3.7 1.2H2.5C3.3 1.2 4 1.7 4.2 2.7L5.7 10.6L9.4 1.2H12.9Z" fill="#1A1F71" />
                  </svg>
                </span>
                <!-- Mastercard SVG -->
                <span class="inline-flex h-7 w-11 items-center justify-center rounded border border-[#e5e5e5] bg-white px-1.5">
                  <svg viewBox="0 0 36 22" class="h-4.5 w-auto" xmlns="http://www.w3.org/2000/svg" aria-label="Mastercard">
                    <circle cx="13" cy="11" r="8" fill="#EB001B" />
                    <circle cx="23" cy="11" r="8" fill="#F79E1B" />
                    <path d="M18 4.7A8 8 0 0 1 21 11a8 8 0 0 1-3 6.3A8 8 0 0 1 15 11a8 8 0 0 1 3-6.3Z" fill="#FF5F00" />
                  </svg>
                </span>
                <!-- Amex SVG -->
                <span class="inline-flex h-7 w-11 items-center justify-center rounded border border-[#e5e5e5] bg-[#006FCF] px-1">
                  <svg viewBox="0 0 40 14" class="h-3 w-auto" xmlns="http://www.w3.org/2000/svg" aria-label="American Express">
                    <text x="20" y="10.5" text-anchor="middle" fill="#FFFFFF" font-family="system-ui, sans-serif" font-size="9" font-weight="800" letter-spacing="0.5">AMEX</text>
                  </svg>
                </span>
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
              @click="selectProvider('adyen')"
            >
              <div class="flex items-center justify-between w-full">
                <div class="flex items-center gap-3">
                  <span
                    class="flex size-5 shrink-0 items-center justify-center rounded-full border-2"
                    :class="provider === 'adyen' ? 'border-neutral-950' : 'border-[#d0d1d2]'"
                  >
                    <span v-if="provider === 'adyen'" class="size-2.5 rounded-full bg-neutral-950" />
                  </span>
                  <!-- Adyen Wordmark SVG -->
                  <svg class="h-5 w-auto" viewBox="0 0 92 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-label="Adyen">
                    <text x="0" y="19" fill="#0ABF53" font-family="system-ui, -apple-system, sans-serif" font-size="22" font-weight="800" letter-spacing="-0.8">adyen</text>
                  </svg>
                </div>
                <span
                  v-if="provider === 'adyen'"
                  class="rounded-full bg-neutral-950 px-2.5 py-0.5 text-[11px] font-medium text-white"
                >
                  Selected
                </span>
              </div>

              <div>
                <p class="font-medium text-neutral-950">Global &amp; local payments</p>
                <p class="text-xs text-[#5c5e62] mt-1">Cards, Apple Pay, Google Pay, and regional methods.</p>
              </div>

              <div class="flex items-center gap-2">
                <!-- Apple Pay SVG -->
                <span class="inline-flex h-7 items-center gap-0.5 rounded border border-[#e5e5e5] bg-black px-2 text-white">
                  <svg viewBox="0 0 14 17" class="h-3.5 w-auto" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path d="M11.6 9.1c0-1.9 1.5-2.8 1.6-2.9-.9-1.3-2.2-1.5-2.7-1.5-1.1-.1-2.2.7-2.8.7-.6 0-1.5-.7-2.4-.6-1.2 0-2.4.7-3 1.8-1.3 2.2-.3 5.5.9 7.3.6.9 1.3 1.9 2.3 1.8.9 0 1.3-.6 2.4-.6 1.1 0 1.4.6 2.4.6 1 0 1.6-.9 2.2-1.8.7-1 1-2 1-2.1-.1 0-1.9-.7-1.9-2.7ZM9.7 3.2c.5-.6.9-1.5.8-2.3-.8 0-1.7.5-2.2 1.1-.5.5-.9 1.4-.8 2.2.8.1 1.7-.4 2.2-1Z" />
                  </svg>
                  <span class="text-[11px] font-semibold tracking-tight">Pay</span>
                </span>
                <!-- Google Pay SVG -->
                <span class="inline-flex h-7 items-center gap-0.5 rounded border border-[#e5e5e5] bg-white px-2">
                  <svg viewBox="0 0 16 16" class="h-3.5 w-auto" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path d="M15.5 8.2c0-.5 0-1-.1-1.5H8v2.9h4.2c-.2 1-.7 1.8-1.5 2.4v2h2.5c1.4-1.3 2.3-3.3 2.3-5.8Z" fill="#4285F4" />
                    <path d="M8 16c2.1 0 3.9-.7 5.2-1.9l-2.5-2c-.7.5-1.6.8-2.7.8-2.1 0-3.8-1.4-4.5-3.3H1v2c1.3 2.6 4 4.4 7 4.4Z" fill="#34A853" />
                    <path d="M3.5 9.6c-.2-.5-.3-1-.3-1.6s.1-1.1.3-1.6v-2H1C.4 5.5 0 6.7 0 8s.4 2.5 1 3.6l2.5-2Z" fill="#FBBC05" />
                    <path d="M8 3.2c1.1 0 2.2.4 3 1.2l2.2-2.2C11.9.8 10.1 0 8 0 5 0 2.3 1.8 1 4.4l2.5 2C4.2 4.6 5.9 3.2 8 3.2Z" fill="#EA4335" />
                  </svg>
                  <span class="text-[11px] font-semibold text-[#3c4043]">Pay</span>
                </span>
                <!-- Mastercard SVG -->
                <span class="inline-flex h-7 w-11 items-center justify-center rounded border border-[#e5e5e5] bg-white px-1.5">
                  <svg viewBox="0 0 36 22" class="h-4.5 w-auto" xmlns="http://www.w3.org/2000/svg" aria-label="Mastercard">
                    <circle cx="13" cy="11" r="8" fill="#EB001B" />
                    <circle cx="23" cy="11" r="8" fill="#F79E1B" />
                    <path d="M18 4.7A8 8 0 0 1 21 11a8 8 0 0 1-3 6.3A8 8 0 0 1 15 11a8 8 0 0 1 3-6.3Z" fill="#FF5F00" />
                  </svg>
                </span>
              </div>
            </button>
          </div>

          <!-- Inline Drop-in Card Input Form -->
          <div class="rounded-xl border border-[#ededed] bg-[#fafafa] p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <p class="text-sm font-medium text-neutral-950">
                {{ provider === 'stripe' ? 'Stripe Card Details' : 'Adyen Card Details' }}
              </p>
              <div class="flex flex-wrap gap-1.5">
                <button
                  v-for="tc in TEST_CARDS[provider]"
                  :key="tc.number"
                  type="button"
                  class="rounded-full border px-2.5 py-0.5 text-[11px] font-medium transition"
                  :class="
                    cardForm.number === tc.number
                      ? 'border-neutral-950 bg-neutral-950 text-white'
                      : 'border-[#d0d1d2] bg-white text-[#393c41] hover:border-neutral-950'
                  "
                  @click="applyTestCard(tc)"
                >
                  {{ tc.label }}
                </button>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div class="sm:col-span-2 space-y-1.5">
                <label class="block text-xs font-medium text-[#393c41]">Cardholder name</label>
                <UInput v-model="cardForm.holderName" placeholder="Alex Mercer" autocomplete="cc-name" />
              </div>

              <div class="sm:col-span-2 space-y-1.5">
                <label class="block text-xs font-medium text-[#393c41]">Card number</label>
                <UInput v-model="cardForm.number" placeholder="4242 4242 4242 4242" autocomplete="cc-number" />
              </div>

              <div class="space-y-1.5">
                <label class="block text-xs font-medium text-[#393c41]">Expiry date</label>
                <UInput v-model="cardForm.expiry" placeholder="MM/YY" autocomplete="cc-exp" />
              </div>

              <div class="space-y-1.5">
                <label class="block text-xs font-medium text-[#393c41]">Security code (CVC)</label>
                <UInput v-model="cardForm.cvc" placeholder="424" autocomplete="cc-csc" />
              </div>
            </div>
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
