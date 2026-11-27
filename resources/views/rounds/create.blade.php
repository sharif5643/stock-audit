@extends('layouts.app', ['title' => 'เริ่มรอบนับ'])

@section('content')
    <h1>เริ่มรอบนับ</h1>
    <form method="POST" action="{{ route('rounds.store') }}" class="card" data-once>
        @csrf
        <label for="warehouse_id">สาขา / คลัง</label>
        <select id="warehouse_id" name="warehouse_id" required>
            @foreach ($branches as $b)
                @foreach ($b['warehouses'] as $w)
                    <option value="{{ $w['warehouse_id'] }}">{{ $b['name'] }}{{ count($b['warehouses']) > 1 ? ' · '.$w['name'] : '' }}</option>
                @endforeach
            @endforeach
        </select>
        <label>นับอะไร</label>
        <label class="row" style="font-weight:400"><input type="radio" name="scope" value="full" checked style="width:auto;min-height:0"> ทั้งร้าน (ทุกสินค้าที่มีในระบบ)</label>
        <label class="row" style="font-weight:400"><input type="radio" name="scope" value="phones" style="width:auto;min-height:0"> เฉพาะมือถือ (สแกน IMEI ใช้เวลาไม่นาน)</label>
        <p class="muted">ร้านขายต่อได้ตามปกติระหว่างนับ ระบบเทียบกับยอด ณ ตอนที่นับแต่ละรายการ</p>
        <button type="submit" class="btn btn-go btn-block">เริ่มนับ</button>
    </form>
    <a href="{{ route('rounds.index') }}">กลับ</a>
    @push('end')<script src="{{ asset('app.js') }}?v=1" defer></script>@endpush
@endsection
