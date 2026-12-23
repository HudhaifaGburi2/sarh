{{-- Where a trip stands, in the colour of its stage. --}}
@props(['status'])
<x-badge data-status="{{ $status->value }}" :variant="['gray' => 'neutral', 'info' => 'info', 'warning' => 'warning', 'success' => 'success', 'danger' => 'danger'][$status->getColor()]">{{ $status->label() }}</x-badge>
