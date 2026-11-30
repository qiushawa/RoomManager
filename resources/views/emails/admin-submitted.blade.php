{{-- 新申請通知（寄給管理員），文字沿用舊版「教室申請單」 --}}
@extends('emails.layout', ['buttonUrl' => url('/admin/login')])

@php
    $classroomLabel = trim(($booking->classroom->code ?? '') . ' ' . ($booking->classroom->name ?? ''));
    // 標題中的教室以粗體強調（取代舊版的紅字）
    $heading = e($tpl['heading']);
    if ($classroomLabel !== '') {
        $heading = str_replace(e($classroomLabel), '<strong>' . e($classroomLabel) . '</strong>', $heading);
    }
@endphp

@section('heading'){!! $heading !!}@endsection

@section('body')
    @include('emails.partials.rows', ['rows' => [
        ['申請人', $booking->borrower->name ?? ''],
        ['學號', $booking->borrower->identity_code ?? ''],
        ['聯絡電話', $booking->borrower->phone ?? ''],
        ['Email', $booking->borrower->email ?? ''],
        ['指導老師', $booking->teacher ?? ''],
        ['申請事由', $booking->reason ?? ''],
        ['教室', $classroomLabel],
    ]])
@endsection
