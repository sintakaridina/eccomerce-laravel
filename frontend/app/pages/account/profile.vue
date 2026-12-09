<script setup lang="ts">
import type { Address } from '~/types/shop';

const { user, fetchMe } = useAuth();
const { request } = useShopApi();

const editing = ref(false);
const saving = ref(false);
const saved = ref(false);
const defaultAddress = ref<string>('');

const state = reactive({
  full_name: '',
  phone: '',
});

function syncFromUser() {
  if (!user.value) return;
  state.full_name = user.value.full_name;
  state.phone = user.value.phone ?? '';
}

onMounted(async () => {
  await fetchMe();
  syncFromUser();
  try {
    const res = await request<{ data: Address[] }>('/api/v1/me/addresses');
    const def = res.data.find((a) => a.is_default_shipping) ?? res.data[0];
    if (def) {
      defaultAddress.value = [def.line1, def.city, def.postal_code, def.country_code].filter(Boolean).join(', ');
    }
  } catch {
    // ignore
  }
});

const fields = computed(() => [
  { label: 'Name', value: user.value?.full_name },
  { label: 'Email', value: user.value?.email },
  { label: 'Phone', value: user.value?.phone },
  { label: 'Default address', value: defaultAddress.value },
]);

async function saveProfile() {
  saving.value = true;
  try {
    await request('/api/v1/me', {
      method: 'PUT',
      body: { full_name: state.full_name, phone: state.phone || null },
    });
    await fetchMe();
    editing.value = false;
    saved.value = true;
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <section>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
      <h2 class="text-2xl/[1.25] font-medium text-neutral-950">Profile</h2>

      <UButton
        v-if="!editing"
        color="neutral"
        variant="soft"
        size="lg"
        icon="i-lucide-pencil"
        label="Edit profile"
        class="bg-[#f4f4f4] text-neutral-950 hover:bg-[#eeeeee]"
        @click="syncFromUser(); saved = false; editing = true"
      />
    </div>

    <form v-if="editing" class="border-t border-[#ededed] pt-6" @submit.prevent="saveProfile">
      <div class="grid gap-x-4 gap-y-5 md:grid-cols-2">
        <div class="space-y-2">
          <label class="block text-sm text-[#393c41]">Full name</label>
          <UInput v-model="state.full_name" autocomplete="name" required />
        </div>
        <div class="space-y-2">
          <label class="block text-sm text-[#393c41]">Phone number</label>
          <UInput v-model="state.phone" type="tel" autocomplete="tel" placeholder="+1 555-0100" />
        </div>
      </div>

      <div class="mt-7 flex flex-wrap gap-3">
        <UButton type="submit" size="xl" :loading="saving" label="Save" class="min-w-40 bg-neutral-950 text-white hover:bg-neutral-800" />
        <UButton color="neutral" variant="soft" size="xl" :disabled="saving" label="Cancel" class="min-w-30 bg-[#f4f4f4] text-neutral-950" @click="editing = false" />
      </div>
    </form>

    <template v-else>
      <dl class="border-t border-[#ededed]">
        <div
          v-for="field in fields"
          :key="field.label"
          class="grid gap-1 border-b border-[#ededed] py-5 md:grid-cols-[220px_minmax(0,1fr)] md:gap-4"
        >
          <dt class="text-sm text-[#5c5e62]">{{ field.label }}</dt>
          <dd class="text-[15px] break-words" :class="field.value ? 'text-neutral-950' : 'text-[#5c5e62]'">
            {{ field.value || 'Not set' }}
          </dd>
        </div>
      </dl>

      <p v-if="saved" role="status" class="mt-5 flex items-center gap-2 text-sm text-[#393c41]">
        <span class="size-1.5 shrink-0 rounded-full bg-green-600" />
        Your profile has been updated.
      </p>
    </template>
  </section>
</template>
