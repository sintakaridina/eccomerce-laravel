<script setup lang="ts">
import type { ProductVariant } from '~/types/shop';

const props = defineProps<{
  variants: ProductVariant[];
  modelValue: string;
}>();

const emit = defineEmits<{
  'update:modelValue': [variantId: string];
}>();

const COLOR_MAP: Record<string, string> = {
  black: '#171717',
  'matte black': '#1f1f1f',
  white: '#ffffff',
  cream: '#f5f0e6',
  ivory: '#faf6ed',
  beige: '#d8cbb8',
  sand: '#cbb99e',
  khaki: '#b8a98a',
  brown: '#6f4e37',
  tan: '#c29b6c',
  gray: '#8a8d91',
  grey: '#8a8d91',
  charcoal: '#36393d',
  silver: '#c5c9ce',
  navy: '#1d2d44',
  blue: '#2563eb',
  'light blue': '#7dd3fc',
  sky: '#38bdf8',
  green: '#2d6a4f',
  olive: '#556b2f',
  sage: '#9caf88',
  forest: '#1b4332',
  red: '#dc2626',
  burgundy: '#722f37',
  maroon: '#6b1d2a',
  pink: '#f472b6',
  rose: '#fb7185',
  orange: '#ea580c',
  yellow: '#eab308',
  gold: '#d4af37',
  purple: '#7c3aed',
  clear: 'linear-gradient(135deg, #f8fafc 0%, #e2e8f0 50%, #ffffff 100%)',
};

function resolveSwatchColor(name: string): string {
  const key = name.trim().toLowerCase();
  if (COLOR_MAP[key]) return COLOR_MAP[key];
  for (const [k, hex] of Object.entries(COLOR_MAP)) {
    if (key.includes(k)) return hex;
  }
  return '#d4d4d8';
}

const activeVariant = computed(
  () => props.variants.find((v) => v.id === props.modelValue) ?? props.variants[0],
);

const optionGroups = computed(() => {
  const map = new Map<string, Set<string>>();
  for (const v of props.variants) {
    const entries = Object.entries(v.options || {});
    for (const [optName, optVal] of entries) {
      if (!map.has(optName)) map.set(optName, new Set());
      map.get(optName)!.add(optVal);
    }
  }
  return Array.from(map.entries()).map(([name, vals]) => {
    const values = Array.from(vals);
    const lower = name.toLowerCase();
    const isColor = lower.includes('color') || lower.includes('colour');
    const isShort = values.every((v) => v.length <= 8);
    return {
      name,
      values,
      kind: isColor ? ('color' as const) : isShort ? ('tile' as const) : ('card' as const),
      selected: activeVariant.value?.options?.[name] ?? values[0],
    };
  });
});

function selectOption(optionName: string, optionValue: string) {
  const currentOpts = { ...(activeVariant.value?.options ?? {}), [optionName]: optionValue };
  const exact = props.variants.find((v) =>
    Object.entries(currentOpts).every(([k, val]) => v.options?.[k] === val),
  );
  if (exact) {
    emit('update:modelValue', exact.id);
    return;
  }
  const fallback = props.variants.find((v) => v.options?.[optionName] === optionValue);
  if (fallback) {
    emit('update:modelValue', fallback.id);
  }
}

function isAvailable(optionName: string, optionValue: string): boolean {
  const currentOpts = { ...(activeVariant.value?.options ?? {}), [optionName]: optionValue };
  const exact = props.variants.find((v) =>
    Object.entries(currentOpts).every(([k, val]) => v.options?.[k] === val),
  );
  if (exact) return exact.stock_available > 0;
  return props.variants.some((v) => v.options?.[optionName] === optionValue && v.stock_available > 0);
}
</script>

<template>
  <div v-if="optionGroups.length" class="flex flex-col gap-6">
    <fieldset v-for="group in optionGroups" :key="group.name" class="min-w-0">
      <legend class="mb-3 w-full text-center text-lg font-medium text-neutral-950">
        {{ group.name }}
      </legend>

      <!-- Circular Color Swatches -->
      <template v-if="group.kind === 'color'">
        <div class="flex flex-wrap justify-center gap-3">
          <button
            v-for="val in group.values"
            :key="val"
            type="button"
            :aria-label="val"
            :title="val"
            class="relative size-10 rounded-full transition-shadow duration-200"
            :class="[
              group.selected === val ? 'ring-2 ring-neutral-950 ring-offset-2' : 'ring-1 ring-neutral-950/15 hover:ring-neutral-950/40',
              !isAvailable(group.name, val) ? 'opacity-35' : '',
            ]"
            :style="{ background: resolveSwatchColor(val) }"
            @click="selectOption(group.name, val)"
          />
        </div>
        <p class="mt-3 text-center text-sm text-[#5c5e62]">
          {{ group.selected }}
        </p>
      </template>

      <!-- Size / Short Tile Grid -->
      <div v-else-if="group.kind === 'tile'" class="grid grid-cols-4 gap-2.5">
        <button
          v-for="val in group.values"
          :key="val"
          type="button"
          class="h-11 rounded-md px-2 text-sm text-neutral-950 transition"
          :class="[
            group.selected === val
              ? 'ring-2 ring-inset ring-neutral-950 font-medium bg-white'
              : 'ring-1 ring-inset ring-[#d0d1d2] hover:ring-neutral-950/50 bg-white',
            !isAvailable(group.name, val) ? 'opacity-40 line-through' : '',
          ]"
          @click="selectOption(group.name, val)"
        >
          {{ val }}
        </button>
      </div>

      <!-- Full-width Card Options -->
      <div v-else class="flex flex-col gap-2.5">
        <button
          v-for="val in group.values"
          :key="val"
          type="button"
          class="flex h-12 w-full items-center justify-between rounded-md px-4 text-[15px] text-neutral-950 transition"
          :class="[
            group.selected === val
              ? 'ring-2 ring-inset ring-neutral-950 font-medium bg-white'
              : 'ring-1 ring-inset ring-[#d0d1d2] hover:ring-neutral-950/50 bg-white',
            !isAvailable(group.name, val) ? 'opacity-40 line-through' : '',
          ]"
          @click="selectOption(group.name, val)"
        >
          <span>{{ val }}</span>
        </button>
      </div>
    </fieldset>
  </div>
</template>
