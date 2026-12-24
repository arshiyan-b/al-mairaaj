@php
    $value = strtolower((string) ($status ?? ''));
    $tone = match (true) {
        in_array($value, ['active', 'approved', 'published', 'completed', 'paid']) => 'success',
        in_array($value, ['pending', 'upcoming', 'scheduled']) => 'warning',
        in_array($value, ['rejected', 'suspended', 'cancelled', 'expired', 'blocked']) => 'danger',
        default => 'secondary',
    };
@endphp
<span class="badge bg-{{ $tone }}">{{ $value === '' ? 'Not set' : ucfirst($value) }}</span>
