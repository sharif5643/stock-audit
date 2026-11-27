@extends('layouts.app', ['title' => 'นับ '.$round->location_name])

@section('content')
    @php($done = $items->where('needs_recount', false)->count())
    <div class="row">
        <div class="grow">
            <h1 style="margin:0">{{ $round->location_name }}</h1>
            <div class="muted">{{ $round->audit_no }} · {{ $round->scope === 'phones' ? 'เฉพาะมือถือ' : 'ทั้งร้าน' }}</div>
        </div>
        <a class="btn btn-small" href="{{ route('rounds.show', $round) }}">ดูผล / ส่ง</a>
    </div>
    <div class="card" style="margin-top:12px">
        <div class="row"><span class="grow">นับแล้ว <b data-done>{{ $done }}</b> รายการ</span><span class="muted">เหลือ <b data-todo>{{ $todo }}</b></span></div>
        <div class="progress" aria-hidden="true"><span data-bar style="width: {{ $done + $todo ? round($done * 100 / ($done + $todo)) : 0 }}%"></span></div>
        <div class="muted">ไม่แสดงยอดในระบบ ให้นับตามของจริงบนชั้น</div>
    </div>
    @if ($recount)
        <div class="flash flash-err">มี {{ $recount }} รายการที่ต้องนับซ้ำ สแกนใหม่ตั้งแต่ชิ้นแรก</div>
    @endif

    <h2>นับแล้ว</h2>
    <ul class="list card" data-counted>
        @foreach ($items->where('needs_recount', false)->sortByDesc('counted_at') as $item)
            @php($snap = $snaps->firstWhere('main_variant_id', $item->main_variant_id))
            <li data-v="{{ $item->main_variant_id }}">
                <div class="name">{{ $snap->name }}<small>{{ $snap->sku }}{{ $item->round > 1 ? ' · นับซ้ำ' : '' }}</small>
                    @if ($snap->isUnit())
                        <details><summary class="muted">ดูเครื่องที่สแกน</summary>
                            @foreach ($item->scanned ?? [] as $v)
                                <form method="POST" action="{{ route('rounds.unit.remove', $round) }}" class="row" style="padding:4px 0">@csrf
                                    <input type="hidden" name="variant_id" value="{{ $item->main_variant_id }}"><input type="hidden" name="value" value="{{ $v }}">
                                    <span class="grow">{{ $v }}</span><button class="btn btn-small btn-danger" type="submit">เอาออก</button></form>
                            @endforeach
                        </details>
                    @else
                        <details><summary class="muted">แก้จำนวน</summary>
                            <form method="POST" action="{{ route('rounds.qty', $round) }}" class="row" style="padding:4px 0">@csrf
                                <input type="hidden" name="variant_id" value="{{ $item->main_variant_id }}">
                                <input name="qty" type="number" inputmode="numeric" min="0" value="{{ $item->counted_qty }}" aria-label="จำนวนที่นับได้">
                                <button class="btn btn-small btn-go" type="submit">บันทึก</button></form>
                        </details>
                    @endif
                </div>
                <span class="qty" data-qty>{{ $item->counted_qty }}</span>
            </li>
        @endforeach
        <li data-empty @if ($done) hidden @endif><span class="muted">ยังไม่ได้นับ สแกนบาร์โค้ดหรือ IMEI ที่ช่องด้านล่าง</span></li>
    </ul>

    @if ($round->extra_scans)
        <h2>สแกนแล้วไม่ตรงกับระบบ</h2>
        <ul class="list card">
            @foreach ($round->extra_scans as $e)
                <li><div class="name">{{ $e['value'] }}<small>{{ $e['note'] }}</small></div>
                    <form method="POST" action="{{ route('rounds.extra.remove', $round) }}">@csrf<input type="hidden" name="value" value="{{ $e['value'] }}"><button class="btn btn-small" type="submit">ลบ</button></form></li>
            @endforeach
        </ul>
    @endif

    <details class="card">
        <summary>รายการที่ยังไม่ได้นับ ({{ $todo }})</summary>
        <ul class="list">
            @foreach ($snaps as $snap)
                @if (($snap->system_qty !== 0 || $snap->added_during_count) && (! isset($items[$snap->main_variant_id]) || $items[$snap->main_variant_id]->needs_recount))
                    <li data-todo-v="{{ $snap->main_variant_id }}"><div class="name">{{ $snap->name }}<small>{{ $snap->sku }}{{ $snap->isUnit() ? ' · สแกน IMEI' : '' }}</small></div>
                        @unless ($snap->isUnit())
                            <form method="POST" action="{{ route('rounds.qty', $round) }}" class="row">@csrf
                                <input type="hidden" name="variant_id" value="{{ $snap->main_variant_id }}">
                                <input name="qty" type="number" inputmode="numeric" min="0" placeholder="จำนวน" style="width:96px" aria-label="จำนวนที่นับได้ของ {{ $snap->name }}">
                                <button class="btn btn-small" type="submit">บันทึก</button></form>
                        @endunless
                    </li>
                @endif
            @endforeach
        </ul>
    </details>

    <form method="POST" action="{{ route('rounds.cancel', $round) }}" onsubmit="return confirm('ยกเลิกรอบนี้? ที่นับไว้จะไม่ถูกส่ง')">@csrf
        <button class="btn btn-danger btn-small" type="submit">ยกเลิกรอบนี้</button></form>

    <div class="scanbar">
        <div class="feedback" data-feedback role="status" aria-live="polite"></div>
        <form class="inner" data-scan action="{{ route('rounds.scan', $round) }}">
            <input name="code" autocomplete="off" autocapitalize="characters" enterkeyhint="go" placeholder="ยิงบาร์โค้ด / IMEI แล้วกด Enter" aria-label="สแกนหรือพิมพ์บาร์โค้ด IMEI" autofocus>
            <button type="button" class="btn" data-camera hidden aria-label="สแกนด้วยกล้อง">กล้อง</button>
            <button type="submit" class="btn btn-go">นับ</button>
        </form>
    </div>
    @push('end')<script src="{{ asset('app.js') }}?v=1" defer></script>@endpush
@endsection
