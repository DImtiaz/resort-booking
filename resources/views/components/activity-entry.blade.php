@props(['log'])
{{-- One activity log line: who did what, when, and the changed fields (before → after). Owner only. --}}
@php
    $changes = $log->changes ?? [];
    $before = $changes['before'] ?? [];
    $after = $changes['after'] ?? [];
    $fields = array_unique(array_merge(array_keys((array) $before), array_keys((array) $after)));
    $show = fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (is_bool($v) ? ($v ? __('app.yes') : __('app.no')) : (string) ($v ?? '—'));
    // A deleted booking keeps its whole snapshot; show it collapsed instead of field-by-field.
    $isSnapshot = $log->action === 'deleted' && $log->subject_type === 'booking';
@endphp
<div {{ $attributes->merge(['class' => 'rounded-lg border border-zinc-100 p-3 text-sm dark:border-zinc-800']) }}>
    <div class="flex flex-wrap items-baseline gap-x-2">
        <span class="font-semibold">{{ $log->user?->name ?? __('activity.system') }}</span>
        <span>{{ __('activity.actions.'.$log->action) }}</span>
        <span class="font-medium">{{ __('activity.types.'.$log->subject_type) }}</span>
        <span class="text-zinc-600 dark:text-zinc-300">{{ $log->description }}</span>
        <span class="ms-auto text-xs text-zinc-500">{{ format_date($log->created_at) }} {{ \App\Support\Format::digits($log->created_at->format('H:i')) }}</span>
    </div>

    @if ($isSnapshot)
        <details class="mt-2">
            <summary class="cursor-pointer text-xs text-zinc-500">{{ __('activity.before') }}</summary>
            <pre class="mt-1 overflow-x-auto whitespace-pre-wrap rounded bg-zinc-50 p-2 text-xs dark:bg-zinc-900">{{ json_encode($before, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
        </details>
    @elseif ($fields)
        <dl class="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
            @foreach ($fields as $field)
                <dt class="text-zinc-500">{{ $field }}</dt>
                <dd class="break-words">
                    @if (array_key_exists($field, (array) $before))
                        <span class="text-rose-700 line-through dark:text-rose-300">{{ $show($before[$field]) }}</span>
                        →
                    @endif
                    <span class="text-emerald-700 dark:text-emerald-300">{{ array_key_exists($field, (array) $after) ? $show($after[$field]) : '—' }}</span>
                </dd>
            @endforeach
        </dl>
    @endif
</div>
