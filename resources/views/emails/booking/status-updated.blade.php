<x-mail::message>
@php
    $classroomName = trim(($booking->classroom->code ?? '') . ' ' . ($booking->classroom->name ?? ''));
@endphp
{{-- 標題、內文與日期格式由「系統設定 → 系統郵件」設定 --}}

# {{ $tpl['heading'] }}

@if ($tpl['intro'] !== '')
{{ $tpl['intro'] }}
@endif

<x-mail::panel>
<div style="font-size: 15px; line-height: 1.8; color: #1f2937;">
    <div style="font-size: 18px; font-weight: 700; color: #111827; margin-bottom: 8px;">{{ $classroomName !== '' ? $classroomName : '教室資訊' }}</div>
    <div><strong>借用日期：</strong>{{ $dateSummary['summary'] ?: '-' }}</div>
    <div><strong>申請節數：</strong>共 {{ $totalSlotCount }} 節</div>
    <div><strong>審核結果：</strong><span style="color: {{ $statusColor }}; font-weight: 700;">{{ $statusLabel }}</span></div>
@if ($booking->status_enum === \App\Models\Booking::STATUS_REJECTED && ! empty($booking->rejection_reason))
    <div><strong>未通過原因：</strong>{{ $booking->rejection_reason }}</div>
@endif
</div>
</x-mail::panel>

@if ($mailFormat['show_schedule_detail'] && ! empty($dateSchedules))
## 借用日期與節數明細

@foreach ($dateSchedules as $schedule)
**{{ $schedule['date'] }}**｜第 {{ $schedule['slot_summary'] }} 節

@endforeach
@endif

@if ($tpl['outro'] !== '')
{{ $tpl['outro'] }}
@endif
</x-mail::message>
