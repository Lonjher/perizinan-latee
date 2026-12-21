@blaze(fold: true)

@php
$classes = Flux::classes()
    ->add('[:where(&)]:min-w-36 p-1')
    ->add('rounded-xl shadow-lg shadow-slate-900/10 dark:shadow-black/30')
    ->add('border border-slate-200 dark:border-zinc-700')
    ->add('bg-white dark:bg-zinc-900')
    ->add('focus:outline-hidden')
    ;
@endphp

<ui-menu
    {{ $attributes->class($classes) }}
    popover="manual"
    data-flux-menu
>
    {{ $slot }}
</ui-menu>