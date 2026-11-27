@extends('layouts.app', ['title' => 'รอบนับของฉัน'])

@section('content')
    <a href="{{ route('rounds.create') }}" class="btn btn-go btn-block">+ เริ่มรอบนับใหม่</a>
    <h2>รอบนับของฉัน</h2>
    @forelse ($rounds as $r)
        <a class="card row" style="text-decoration:none;color:inherit" href="{{ $r->isCounting() ? route('rounds.count', $r) : route('rounds.show', $r) }}">
            <div class="grow">
                <b>{{ $r->location_name }}</b> <span class="muted">· {{ $r->scope === 'phones' ? 'เฉพาะมือถือ' : 'ทั้งร้าน' }}</span>
                <div class="muted">{{ $r->audit_no }} · {{ \App\Support\ThaiDate::short($r->created_at) }}</div>
            </div>
            <span @class(['chip', 'chip-go' => in_array($r->status, ['approved', 'matched']), 'chip-over' => in_array($r->status, ['counting', 'submitted']), 'chip-short' => $r->status === 'rejected'])>{{ $r->statusLabel() }}</span>
        </a>
    @empty
        <p class="muted">ยังไม่มีรอบนับ กด "เริ่มรอบนับใหม่" เพื่อเริ่ม</p>
    @endforelse
@endsection
