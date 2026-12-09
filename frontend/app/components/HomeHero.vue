<script setup lang="ts">
export interface HeroSlide {
  title: string;
  text?: string;
  imageUrl?: string | null;
  primary: { label: string; to: string };
  secondary?: { label: string; to: string };
}

const props = defineProps<{ slides: HeroSlide[] }>();
const active = ref(0);
let timer: ReturnType<typeof setInterval> | null = null;

function next() {
  if (!props.slides.length) return;
  active.value = (active.value + 1) % props.slides.length;
}
function prev() {
  if (!props.slides.length) return;
  active.value = (active.value - 1 + props.slides.length) % props.slides.length;
}

onMounted(() => {
  if (props.slides.length > 1) {
    timer = setInterval(next, 6000);
  }
});
onBeforeUnmount(() => {
  if (timer) clearInterval(timer);
});
</script>

<template>
  <section class="group relative h-[calc(100svh-3.75rem)] min-h-[520px] w-full overflow-hidden bg-[#eeeeee]">
    <div
      v-for="(slide, idx) in slides"
      :key="slide.title + idx"
      class="absolute inset-0 transition-opacity duration-700"
      :class="idx === active ? 'opacity-100 z-10' : 'opacity-0 z-0 pointer-events-none'"
    >
      <img
        v-if="slide.imageUrl"
        :src="slide.imageUrl"
        :alt="slide.title"
        class="absolute inset-0 size-full object-cover transition-transform duration-[6000ms] ease-out"
        :class="idx === active ? 'scale-100' : 'scale-105'"
      />
      <div aria-hidden="true" class="absolute inset-0 image-scrim" />

      <div class="relative z-10 flex h-full flex-col items-center justify-between px-6 pt-16 pb-20 text-center">
        <div class="flex flex-1 flex-col items-center justify-center pb-8">
          <h2 class="text-5xl/[1.05] sm:text-6xl/[1.05] font-semibold tracking-[-0.02em] text-white">
            {{ slide.title }}
          </h2>
          <p v-if="slide.text" class="mx-auto mt-4 max-w-xl text-lg font-medium text-white/95">
            {{ slide.text }}
          </p>
        </div>

        <div class="flex w-full max-w-90 flex-col gap-4 md:w-auto md:max-w-none md:flex-row">
          <UButton size="xl" :label="slide.primary.label" :to="slide.primary.to" class="md:min-w-60 bg-neutral-950/90 text-white hover:bg-neutral-950" />
          <UButton
            v-if="slide.secondary"
            size="xl"
            :label="slide.secondary.label"
            :to="slide.secondary.to"
            class="md:min-w-60 bg-white/80 text-neutral-950 backdrop-blur-sm hover:bg-white"
          />
        </div>
      </div>
    </div>

    <template v-if="slides.length > 1">
      <button
        type="button"
        aria-label="Previous slide"
        class="absolute left-6 top-1/2 z-20 -translate-y-1/2 hidden md:flex size-11 items-center justify-center rounded-full bg-white/75 text-neutral-950 backdrop-blur-sm opacity-0 group-hover:opacity-100 transition hover:bg-white"
        @click="prev"
      >
        <UIcon name="i-lucide-chevron-left" class="size-5" />
      </button>
      <button
        type="button"
        aria-label="Next slide"
        class="absolute right-6 top-1/2 z-20 -translate-y-1/2 hidden md:flex size-11 items-center justify-center rounded-full bg-white/75 text-neutral-950 backdrop-blur-sm opacity-0 group-hover:opacity-100 transition hover:bg-white"
        @click="next"
      >
        <UIcon name="i-lucide-chevron-right" class="size-5" />
      </button>

      <div class="absolute bottom-8 left-1/2 z-20 -translate-x-1/2 flex items-center gap-2">
        <button
          v-for="(_, i) in slides"
          :key="i"
          type="button"
          :aria-label="`Go to slide ${i + 1}`"
          class="h-1 rounded-xs transition-all duration-300"
          :class="i === active ? 'w-10 bg-white' : 'w-6 bg-white/40 hover:bg-white/70'"
          @click="active = i"
        />
      </div>
    </template>
  </section>
</template>
