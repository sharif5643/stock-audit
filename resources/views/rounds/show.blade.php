@extends('layouts.app', ['title' => 'ผลนับ '.$round->location_name])

@section('content')
    @php($s = $cmp['summary'])
    <h1 style="margin-bottom:0">ผลการนับ · {{ $round->location_name }}</h1>
    <p class="muted">{{ $round->audit_no }} · <span @class(['chip', 'chip-go' => in_array($round->status, ['approved', 'matched']), 'chip-over' => in_array($round->status, ['counting', 'submitted']), 'chip-short' => $round->status === 'rejected'])>{{ $round->statusLabel() }}</span></p>

    <div class="stats">
        <div><b>{{ $s['match'] }}</b><span>ตรง</span></div>
        <div><b class="diff-short">{{ $s['short'] }}</b><span>ขาด</span></div>
        <div><b class="diff-over">{{ $s['over'] }}</b><span>เกิน</span></div>
        <div><b>{{ $s['not_counted'] }}</b><span>ยังไม่นับ</span></div>
    </div>
    @if ($s['moves_during_count'])
        <p class="muted">ระหว่างนับมีการขาย/รับเข้า/โอน {{ $s['moves_during_count'] }} รายการ ระบบเทียบให้แล้ว</p>
    @endif

    @php($diffRows = collect($cmp['rows'])->whereIn('status', ['short', 'over']))
    @if ($diffRows->isNotEmpty())
        <form method="POST" action="{{ route('rounds.recount', $round) }}" class="card">
            @csrf
            <h2 style="margin-top:0">รายการที่ไม่ตรง</h2>
            <ul class="list">
                @foreach ($diffRows as $r)
                    <li>
                        @if ($round->isCounting())<input type="checkbox" name="variant_ids[]" value="{{ $r['variant_id'] }}" checked style="width:22px;min-height:22px" aria-label="นับซ้ำ {{ $r['name'] }}">@endif
                        <div class="name">{{ $r['name'] }}
                            <small>ระบบตอนนับ {{ $r['system'] }} · นับได้ {{ $r['counted'] }}{{ $r['round'] > 1 ? ' · นับซ้ำแล้ว' : '' }}</small>
                            @foreach ($r['missing'] as $imei)<small class="diff-short">ไม่พบเครื่อง {{ $imei }}</small>@endforeach
                        </div>
                        <span @class(['qty', 'diff-short' => $r['diff'] < 0 || $r['missing'], 'diff-over' => $r['diff'] > 0])>{{ $r['diff'] > 0 ? '+' : '' }}{{ $r['diff'] }}</span>
                    </li>
                @endforeach
            </ul>
            @if ($round->isCounting())
                <button class="btn btn-block" type="submit" style="margin-top:8px">นับซ้ำรายการที่เลือก</button>
            @endif
        </form>
    @endif

    @if ($cmp['extra'])
        <div class="card"><h2 style="margin-top:0">สแกนแล้วไม่ตรงกับระบบ</h2>
            <ul class="list">@foreach ($cmp['extra'] as $e)<li><div class="name">{{ $e['value'] }}<small>{{ $e['note'] }}</small></div></li>@endforeach</ul></div>
    @endif

    @php($notCounted = collect($cmp['rows'])->where('status', 'not_counted'))
    @if ($notCounted->isNotEmpty())
        <details class="card"><summary>ยังไม่ได้นับ {{ $notCounted->count() }} รายการ (จะไม่ถูกส่ง)</summary>
            <ul class="list">@foreach ($notCounted as $r)<li><div class="name">{{ $r['name'] }}<small>{{ $r['sku'] }}</small></div></li>@endforeach</ul></details>
    @endif

    <details class="card"><summary>ตรงกับระบบ {{ $s['match'] }} รายการ</summary>
        <ul class="list">@foreach (collect($cmp['rows'])->where('status', 'match') as $r)<li><div class="name">{{ $r['name'] }}<small>{{ $r['sku'] }}</small></div><span class="qty">{{ $r['counted'] }}</span></li>@endforeach</ul></details>

    @if ($round->isCounting())
        <a class="btn btn-block" href="{{ route('rounds.count', $round) }}" style="margin-bottom:12px">กลับไปนับต่อ</a>
        <form method="POST" action="{{ route('rounds.submit', $round) }}" class="card" data-once
              onsubmit="return confirm('ส่งผลให้ร้าน? ส่งแล้วแก้ไม่ได้ เจ้าของร้านจะเป็นคนอนุมัติ')">
            @csrf
            <label for="notes">หมายเหตุถึงเจ้าของร้าน (ถ้ามี)</label>
            <textarea id="notes" name="notes" rows="2" maxlength="300"></textarea>
            @if ($s['not_counted'])<p class="muted">รายการที่ยังไม่นับจะไม่ถูกส่ง และยอดของรายการนั้นจะไม่ถูกปรับ</p>@endif
            <button class="btn btn-go btn-block" type="submit" style="margin-top:12px">ส่งผลให้ร้าน</button>
        </form>
    @else
        <div class="card">
            <div>ใบนับในระบบร้าน: <b>{{ $round->main_count_no ?? '—' }}</b></div>
            <div>ใบปรับปรุง: <b>{{ $round->main_adjustment_no ?? 'ไม่มี (ตรงทั้งหมด)' }}</b></div>
            @if ($round->main_result['reject_reason'] ?? null)<div class="diff-short">เหตุผลที่ไม่อนุมัติ: {{ $round->main_result['reject_reason'] }}</div>@endif
            <div class="muted">ส่งเมื่อ {{ \App\Support\ThaiDate::short($round->submitted_at) }}</div>
            @if ($round->status === 'submitted')
                <form method="POST" action="{{ route('rounds.refresh', $round) }}" style="margin-top:12px">@csrf<button class="btn btn-block" type="submit">เช็กว่าร้านอนุมัติหรือยัง</button></form>
            @endif
        </div>
    @endif
    <a class="btn btn-block" href="{{ route('rounds.report', $round) }}">รายงาน (พิมพ์ / บันทึก PDF)</a>
    <p><a href="{{ route('rounds.index') }}">รอบนับของฉัน</a></p>
    @push('end')<script src="{{ asset('app.js') }}?v=1" defer></script>@endpush
@endsection
