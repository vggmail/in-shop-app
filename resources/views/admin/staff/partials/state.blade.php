@php $color = ['Present' => 'success', 'Half day' => 'warning', 'Absent' => 'danger', 'Leave' => 'info', 'Not marked' => 'secondary'][$state] ?? 'light'; @endphp
<span class="badge bg-{{ $color }}-subtle text-{{ $color }}-emphasis">{{ $state }}</span>
