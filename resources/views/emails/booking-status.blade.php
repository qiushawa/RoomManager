{{-- 審核結果（寄給申請人），文字沿用舊版「教室借用申請-審核結果」 --}}
@extends('emails.layout')

@php
    $result = match ($booking->status_enum) {
        \App\Models\Booking::STATUS_APPROVED => '通過',
        \App\Models\Booking::STATUS_REJECTED => '不通過',
        \App\Models\Booking::STATUS_CANCELLED => '已取消',
        default => $statusLabel,
    };
    $rows = [['教室', trim(($booking->classroom->code ?? '') . ' ' . ($booking->classroom->name ?? ''))]];
    // 不通過時附原因（與舊版相同）
    $afterRows = $booking->status_enum === \App\Models\Booking::STATUS_REJECTED && ! empty($booking->rejection_reason)
        ? [['原因', $booking->rejection_reason]]
        : [];
@endphp

@section('heading'){{ $tpl['heading'] }}：<strong>{{ $result }}</strong>@endsection

@section('body')
    @include('emails.partials.rows', ['rows' => $rows, 'afterRows' => $afterRows])
@endsection
