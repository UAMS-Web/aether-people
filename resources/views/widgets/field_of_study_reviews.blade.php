@php use function Statamic\trans as __; @endphp

{{-- Emulates Statamic v6 UI Panel + Header, as workday_gender_overrides does --}}
<div
    v-pre
    class="@container/panel relative bg-gray-150 dark:bg-gray-950/35 dark:inset-shadow-2xs dark:inset-shadow-black w-full rounded-2xl max-[600px]:p-1.25 p-1.75 focus-none starting-style-transition h-full flex flex-col overflow-hidden [&:has(>[data-ui-panel-header])]:pt-0"
    data-ui-panel
>
    <header class="px-4.5 py-3 flex items-center justify-between" data-ui-panel-header>
        <div data-ui-heading class="font-medium antialiased flex items-center gap-2 text-sm tracking-tight text-gray-700 dark:text-white">
            @cp_svg('icons/users', 'size-4 shrink-0 text-gray-500 dark:text-gray-500')
            <span>{{ __($title) }}</span>
        </div>
    </header>
    <div class="flex-1 px-4.5 py-3 text-sm">
        <p data-field-of-study-review-count="{{ $unreviewed }}">
            <span class="text-2xl font-medium">{{ $unreviewed }}</span>
            {{ __('unreviewed of :total uses', ['total' => $total]) }}
        </p>
        <p class="mt-2">
            <a href="{{ $url }}" class="text-blue dark:text-blue-400 hover:underline">{{ __('Review the free-text fields of study') }}</a>
        </p>
    </div>
</div>
