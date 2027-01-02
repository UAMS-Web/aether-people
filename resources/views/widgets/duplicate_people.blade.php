@php use function Statamic\trans as __; @endphp

{{-- Emulates Statamic v6 UI Panel + Header (Panel.vue, Header.vue) --}}
{{-- `v-pre` on the root (UAMS-Web/uams-statamic-archive#2572): the dashboard compiles widget HTML as a Vue template, and the
     entry titles below are editor text, so a `{{ ... }}` in one would otherwise be evaluated. --}}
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
    <div class="flex-1 overflow-auto min-h-0">
        @if ($scanned_at === null)
            <p class="px-4.5 py-3 text-sm text-gray-600 dark:text-gray-400">{{ __('No scan has run yet. It runs on a schedule, or run php artisan people:scan-dashboard-lists.') }}</p>
        @elseif (empty($clusters))
            <p class="px-4.5 py-3 text-sm text-gray-600 dark:text-gray-400">{{ __('No likely-duplicate people detected.') }}</p>
        @else
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="group rounded-none">{{ __('Confidence') }}</th>
                        <th class="group rounded-none">{{ __('Candidate entries') }}</th>
                        <th class="group rounded-none">{{ __('Matched on') }}</th>
                        <th class="group rounded-none"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($clusters as $cluster)
                        <tr class="align-top">
                            <td>
                                @php
                                    $badge = match ($cluster['confidence']) {
                                        'high' => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200',
                                        'medium' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200',
                                        default => 'bg-gray-200 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
                                    };
                                @endphp
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $badge }}">
                                    {{ __(ucfirst($cluster['confidence'])) }}
                                </span>
                            </td>
                            <td>
                                <ul class="space-y-0.5">
                                    @foreach ($cluster['members'] as $member)
                                        <li>
                                            <a href="{{ $member['edit_url'] }}" class="title-index-field inline-flex items-center">{{ $member['title'] }}</a>
                                        </li>
                                    @endforeach
                                </ul>
                            </td>
                            <td>
                                <span class="text-gray-600 dark:text-gray-400">{{ $cluster['signals'] }}</span>
                                @foreach ($cluster['notes'] as $note)
                                    <p class="mt-1 text-xs text-amber-800 dark:text-amber-200">{{ $note }}</p>
                                @endforeach
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    <a href="{{ $cluster['merge_url'] }}" class="text-blue dark:text-blue-400 hover:underline whitespace-nowrap">
                                        {{ __('Review & merge') }}
                                    </a>
                                    <form
                                        method="POST"
                                        action="{{ $cluster['not_duplicates_url'] }}"
                                        onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('Mark these as different people? They will not be listed as duplicates again.').' '.implode(', ', array_column($cluster['members'], 'title'))) }})"
                                    >
                                        @csrf
                                        @foreach ($cluster['member_ids'] as $memberId)
                                            <input type="hidden" name="ids[]" value="{{ $memberId }}">
                                        @endforeach
                                        <button type="submit" class="text-blue dark:text-blue-400 hover:underline whitespace-nowrap">{{ __('Not duplicates') }}</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    @if ($scanned_at !== null)
        <p class="px-4.5 py-2 text-xs text-gray-500 dark:text-gray-500">
            {{ __('Scanned') }} {{ \Illuminate\Support\Carbon::parse($scanned_at)->diffForHumans() }}
            @if ($not_duplicates_list_url !== null)
                &middot; <a href="{{ $not_duplicates_list_url }}" class="text-blue dark:text-blue-400 hover:underline">{{ __('Pairs marked as not duplicates') }}</a>
            @endif
        </p>
    @endif
</div>
