{{-- State label in the colours of the design: green done, blue under way, amber waiting for someone, grey for the rest. --}}
@props(['is', 'done' => null])
@php($tone = $is === $done ? 'good' : match ($is) {
    'approved', 'issued', 'planned', 'in_progress', 'partially_delivered', 'partially_paid', 'partial', 'confirmed' => 'blue',
    'submitted', 'requested', 'pending', 'pending_approval', 'awaiting_approval', 'counting', 'divergent', 'unmatched' => 'wait',
    default => 'grey',
})
<span class="flag {{ $tone }}">{{ $slot }}</span>
