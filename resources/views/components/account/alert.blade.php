{{-- A sentence that asks for something, or says why something is missing. --}}
@props(['tone' => 'warning', 'icon' => 'info'])
<p {{ $attributes->class(['flex items-start gap-s-3 rounded-md p-s-4 text-sm', $tone === 'warning' ? 'bg-amber-100 text-navy-900' : 'bg-surface-alt text-ink']) }}>
    <x-icon :name="$icon" :size="20" class="mt-px shrink-0" /><span>{{ $slot }}</span>
</p>
