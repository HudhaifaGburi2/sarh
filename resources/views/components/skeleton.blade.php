{{-- Loading placeholder. shape: text (lines) | rect | circle. Shimmer stops under reduced motion. --}}
@props(['shape' => 'text', 'lines' => 3])
@if ($shape === 'text')
    <div {{ $attributes->class('flex flex-col gap-s-3') }} aria-hidden="true">
        @for ($i = 0; $i < $lines; $i++)
            <span class="skeleton block h-3.5 rounded-xs {{ $i === $lines - 1 && $lines > 1 ? 'w-3/5' : 'w-full' }}"></span>
        @endfor
    </div>
@else
    <span {{ $attributes->class(['skeleton block', 'rounded-md' => $shape === 'rect', 'rounded-pill' => $shape === 'circle']) }} aria-hidden="true"></span>
@endif
