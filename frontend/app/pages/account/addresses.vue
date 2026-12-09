<script setup lang="ts">
import type { Address } from '~/types/shop';

const { request } = useShopApi();

const addresses = ref<Address[]>([]);
const loading = ref(true);
const saving = ref(false);
const formOpen = ref(false);
const editingId = ref<string | null>(null);
const deletingId = ref<string | null>(null);

const form = reactive({
  label: 'Home',
  recipient_name: '',
  phone: '',
  line1: '',
  line2: '',
  city: '',
  state: '',
  postal_code: '',
  country_code: 'US',
  is_default_shipping: false,
});

async function loadAddresses() {
  loading.value = true;
  try {
    const res = await request<{ data: Address[] }>('/api/v1/me/addresses');
    addresses.value = [...res.data].sort((a, b) => Number(b.is_default_shipping) - Number(a.is_default_shipping));
  } finally {
    loading.value = false;
  }
}

onMounted(loadAddresses);

function openNewForm() {
  editingId.value = null;
  Object.assign(form, {
    label: 'Home',
    recipient_name: '',
    phone: '',
    line1: '',
    line2: '',
    city: '',
    state: '',
    postal_code: '',
    country_code: 'US',
    is_default_shipping: addresses.value.length === 0,
  });
  formOpen.value = true;
}

function openEditForm(addr: Address) {
  editingId.value = addr.id;
  Object.assign(form, {
    label: addr.label,
    recipient_name: addr.recipient_name,
    phone: addr.phone ?? '',
    line1: addr.line1,
    line2: addr.line2 ?? '',
    city: addr.city,
    state: addr.state ?? '',
    postal_code: addr.postal_code,
    country_code: addr.country_code,
    is_default_shipping: addr.is_default_shipping,
  });
  formOpen.value = true;
}

async function saveAddress() {
  saving.value = true;
  try {
    if (editingId.value) {
      await request(`/api/v1/me/addresses/${editingId.value}`, { method: 'PUT', body: { ...form } });
    } else {
      await request('/api/v1/me/addresses', { method: 'POST', body: { ...form } });
    }
    formOpen.value = false;
    await loadAddresses();
  } finally {
    saving.value = false;
  }
}

async function setDefault(addr: Address) {
  await request(`/api/v1/me/addresses/${addr.id}`, {
    method: 'PUT',
    body: { ...addr, is_default_shipping: true },
  });
  await loadAddresses();
}

async function confirmDelete() {
  if (!deletingId.value) return;
  await request(`/api/v1/me/addresses/${deletingId.value}`, { method: 'DELETE' });
  deletingId.value = null;
  await loadAddresses();
}
</script>

<template>
  <section>
    <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
      <div>
        <h2 class="text-2xl/[1.25] font-medium text-neutral-950">Addresses</h2>
        <p class="mt-1.5 text-[15px] text-[#5c5e62]">Manage your saved shipping and billing addresses.</p>
      </div>

      <UButton
        size="lg"
        icon="i-lucide-plus"
        label="Add address"
        class="bg-neutral-950 text-white hover:bg-neutral-800"
        @click="openNewForm"
      />
    </div>

    <!-- Inline Add/Edit Address Card matching AccountAddressForm.vue -->
    <div v-if="formOpen" class="mb-8 rounded-lg border border-[#ededed] bg-white p-6 sm:p-8">
      <h3 class="mb-6 text-xl font-medium text-neutral-950">
        {{ editingId ? 'Edit address' : 'Add address' }}
      </h3>

      <form class="grid gap-x-4 gap-y-5 md:grid-cols-2" @submit.prevent="saveAddress">
        <div class="space-y-2">
          <label class="block text-sm text-[#393c41]">Label</label>
          <UInput v-model="form.label" placeholder="Home / Office" required />
        </div>
        <div class="space-y-2">
          <label class="block text-sm text-[#393c41]">Recipient name</label>
          <UInput v-model="form.recipient_name" autocomplete="name" required />
        </div>
        <div class="space-y-2">
          <label class="block text-sm text-[#393c41]">Phone</label>
          <UInput v-model="form.phone" type="tel" autocomplete="tel" />
        </div>
        <div class="space-y-2">
          <label class="block text-sm text-[#393c41]">Country code</label>
          <UInput v-model="form.country_code" maxlength="2" placeholder="US" required />
        </div>
        <div class="space-y-2 md:col-span-2">
          <label class="block text-sm text-[#393c41]">Address line 1</label>
          <UInput v-model="form.line1" autocomplete="address-line1" required />
        </div>
        <div class="space-y-2 md:col-span-2">
          <label class="block text-sm text-[#393c41]">Address line 2 (optional)</label>
          <UInput v-model="form.line2" autocomplete="address-line2" />
        </div>
        <div class="space-y-2">
          <label class="block text-sm text-[#393c41]">City</label>
          <UInput v-model="form.city" autocomplete="address-level2" required />
        </div>
        <div class="space-y-2">
          <label class="block text-sm text-[#393c41]">Postal code</label>
          <UInput v-model="form.postal_code" autocomplete="postal-code" required />
        </div>

        <label class="md:col-span-2 flex items-center gap-2.5 text-sm text-[#393c41] cursor-pointer">
          <input v-model="form.is_default_shipping" type="checkbox" class="accent-neutral-950 size-4" />
          Set as default shipping address
        </label>

        <div class="flex flex-wrap justify-end gap-3 pt-2 md:col-span-2">
          <UButton color="neutral" variant="soft" size="xl" :disabled="saving" label="Cancel" class="min-w-30 bg-[#f4f4f4] text-neutral-950" @click="formOpen = false" />
          <UButton type="submit" size="xl" :loading="saving" icon="i-lucide-check" label="Save address" class="min-w-40 bg-neutral-950 text-white hover:bg-neutral-800" />
        </div>
      </form>
    </div>

    <!-- 2-column Address Cards Grid matching AccountAddress.vue -->
    <div v-if="addresses.length" class="grid gap-4 md:grid-cols-2">
      <article
        v-for="addr in addresses"
        :key="addr.id"
        class="flex h-full flex-col gap-4 rounded-lg border border-[#ededed] bg-white p-6"
      >
        <div class="flex min-h-6 items-center justify-between gap-3">
          <h3 class="text-[15px] font-medium text-neutral-950">
            {{ addr.recipient_name }}
          </h3>
          <span
            v-if="addr.is_default_shipping"
            class="inline-flex h-6 items-center rounded-full bg-[#f4f4f4] px-2.5 text-xs font-medium text-[#393c41]"
          >
            Default
          </span>
        </div>

        <address class="grow text-sm/[1.7] text-[#5c5e62] not-italic">
          <span class="block">{{ addr.line1 }}</span>
          <span v-if="addr.line2" class="block">{{ addr.line2 }}</span>
          <span class="block">{{ addr.city }}, {{ addr.postal_code }}</span>
          <span class="block">{{ addr.country_code }}</span>
          <span v-if="addr.phone" class="block">{{ addr.phone }}</span>
        </address>

        <div class="flex flex-wrap gap-2">
          <UButton
            color="neutral"
            variant="soft"
            icon="i-lucide-pencil"
            label="Edit"
            size="sm"
            class="bg-[#f4f4f4] text-neutral-950 hover:bg-[#eeeeee]"
            @click="openEditForm(addr)"
          />
          <UButton
            v-if="!addr.is_default_shipping"
            color="neutral"
            variant="ghost"
            icon="i-lucide-star"
            label="Set as default"
            size="sm"
            class="text-[#393c41] hover:text-neutral-950"
            @click="setDefault(addr)"
          />
          <UButton
            color="error"
            variant="ghost"
            icon="i-lucide-trash-2"
            label="Delete"
            size="sm"
            @click="deletingId = addr.id"
          />
        </div>
      </article>
    </div>

    <div v-else-if="!loading && !formOpen" class="py-16 text-center space-y-3">
      <UIcon name="i-lucide-map-pin-off" class="size-10 mx-auto text-neutral-400" />
      <p class="text-[15px] text-[#5c5e62]">You haven't saved any addresses yet.</p>
    </div>

    <!-- Delete Confirmation Modal -->
    <UModal
      :open="Boolean(deletingId)"
      title="Delete address"
      description="Are you sure you want to remove this address?"
      :ui="{ content: 'bg-white text-neutral-950' }"
      @update:open="(v) => { if (!v) deletingId = null }"
    >
      <template #footer>
        <div class="flex w-full justify-end gap-3">
          <UButton color="neutral" variant="soft" size="xl" label="Cancel" class="bg-[#f4f4f4] text-neutral-950" @click="deletingId = null" />
          <UButton color="error" size="xl" icon="i-lucide-trash-2" label="Delete" @click="confirmDelete" />
        </div>
      </template>
    </UModal>
  </section>
</template>
