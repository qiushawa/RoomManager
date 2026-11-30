{{-- 申請已送出（寄給申請人）；舊版沒有此信，依舊版風格撰寫 --}}
@extends('emails.layout', ['buttonUrl' => $cancelUrl ?? null])

@section('heading'){{ $tpl['heading'] }}@endsection

@section('body')
    @include('emails.partials.rows', ['rows' => [
        ['教室', trim(($booking->classroom->code ?? '') . ' ' . ($booking->classroom->name ?? ''))],
        ['申請狀態', '待審核'],
    ]])
@endsection
