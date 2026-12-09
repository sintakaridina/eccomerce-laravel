const formWell =
  'h-11 ps-3.5 text-[15px] bg-[#f4f4f4] text-neutral-950 placeholder:text-[#5c5e62] hover:bg-[#eeeeee] focus:bg-[#f4f4f4] focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-neutral-950 focus-visible:outline-none transition-shadow';

export default defineAppConfig({
  ui: {
    colors: {
      primary: 'neutral',
      secondary: 'green',
      warning: 'amber',
      neutral: 'neutral',
    },
    container: {
      base: 'px-6 lg:px-6',
    },
    input: {
      slots: {
        root: 'w-full',
      },
      compoundVariants: [
        {
          color: 'neutral' as const,
          variant: 'soft' as const,
          size: 'xl' as const,
          class: formWell,
        },
        {
          color: 'neutral' as const,
          variant: 'soft' as const,
          size: 'xl' as const,
          leading: true,
          class: 'ps-10',
        },
      ],
      defaultVariants: {
        color: 'neutral' as const,
        variant: 'soft' as const,
        size: 'xl' as const,
      },
    },
    button: {
      variants: {
        variant: {
          glass: '',
        },
        size: {
          xl: {
            base: 'h-11 px-6 text-sm gap-2 justify-center',
          },
        },
      },
      compoundVariants: [
        {
          color: 'primary' as const,
          variant: 'solid' as const,
          class: 'text-white bg-neutral-950/90 hover:bg-neutral-950 active:bg-neutral-950',
        },
        {
          variant: 'glass' as const,
          class: 'text-neutral-950 bg-white/80 backdrop-blur-sm hover:bg-white active:bg-white',
        },
      ],
    },
  },
});
