<x-mail::message>
@php
	$classroomName = trim($booking->classroom->code . ' ' . $booking->classroom->name);
@endphp
{{-- 標題、內文、按鈕文字與日期格式由「系統設定 → 系統郵件」設定 --}}

# {{ $tpl['heading'] }}

@if ($tpl['intro'] !== '')
{{ $tpl['intro'] }}
@endif

<x-mail::panel>
<div style="font-size: 15px; line-height: 1.8; color: #1f2937;">
	<div style="font-size: 18px; font-weight: 700; color: #111827; margin-bottom: 8px;">{{ $classroomName }}</div>
	<div><strong>申請人：</strong>{{ $booking->borrower->name }} ({{ $booking->borrower->email }})</div>
	<div><strong>借用日期：</strong>{{ $dateSummary['summary'] ?: '-' }}</div>
	<div><strong>申請節數：</strong>共 {{ $totalSlotCount }} 節</div>
	<div><strong>申請事由：</strong>{{ $booking->reason ?: '無' }}</div>
</div>
</x-mail::panel>

@if ($mailFormat['show_schedule_detail'] && ! empty($dateSchedules))
## 借用日期與節數明細

@foreach ($dateSchedules as $schedule)
**{{ $schedule['date'] }}**｜第 {{ $schedule['slot_summary'] }} 節

@endforeach
@endif

@if ($tpl['button'] !== '')
<x-mail::button :url="url('/admin/login')" color="primary">
{{ $tpl['button'] }}
</x-mail::button>
@endif

@if ($tpl['outro'] !== '')
{{ $tpl['outro'] }}
@endif
</x-mail::message>
