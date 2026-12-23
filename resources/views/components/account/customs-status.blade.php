{{-- Where a truck's customs file stands. --}}
@props(['status'])
<x-badge :variant="match ($status->getColor()) { 'gray' => 'neutral', default => $status->getColor() }" {{ $attributes }}>{{ $status->label() }}</x-badge>
