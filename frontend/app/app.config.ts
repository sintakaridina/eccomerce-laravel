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
          class: 'text-inverted bg-inverted/90 hover:bg-inverted active:bg-inverted',
        },
        {
          variant: 'glass' as const,
          class: 'text-highlighted bg-default/75 backdrop-blur-sm hover:bg-default/95 active:bg-default/95',
        },
      ],
    },
  },
});
