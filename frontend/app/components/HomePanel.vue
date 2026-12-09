<script setup lang="ts">
defineProps<{
  title: string;
  text?: string;
  imageUrl?: string | null;
  to: string;
  label: string;
}>();
</script>

<template>
  <section class="group relative flex min-h-[540px] md:min-h-[680px] flex-col items-center justify-between overflow-hidden bg-[#eeeeee] px-6 pt-14 pb-14 text-center">
    <img
      v-if="imageUrl"
      :src="imageUrl"
      :alt="title"
      loading="lazy"
      class="absolute inset-0 size-full object-cover transition-transform duration-[1200ms] ease-out group-hover:scale-105"
    />
    <div aria-hidden="true" class="absolute inset-0 image-scrim" />

    <div class="relative z-10 flex flex-1 flex-col items-center justify-center pb-10">
      <h2 class="text-4xl sm:text-5xl/[1.05] font-semibold tracking-[-0.02em] text-white">
        {{ title }}
      </h2>
      <p v-if="text" class="mx-auto mt-3 max-w-md text-lg font-medium text-white/95">
        {{ text }}
      </p>
    </div>

    <UButton
      size="xl"
      :label="label"
      :to="to"
      class="relative z-10 w-full max-w-90 md:w-auto md:min-w-60 bg-neutral-950/90 text-white hover:bg-neutral-950"
    />
  </section>
</template>
