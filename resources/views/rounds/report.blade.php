@extends('layouts.app', ['title' => 'รายงาน '.$round->audit_no])

@section('content')
    @php($s = $cmp['summary'])
    <div class="report card">
        <h1>รายงานการตรวจนับสต็อก</h1>
        <table style="margin-bottom:12px">
            <tr><th>ร้าน</th><td>{{ $round->shop->name }}</td></tr>
            <tr><th>สาขา / คลัง</th><td>{{ $round->location_name }} ({{ $round->warehouse_code }})</td></tr>
            <tr><th>รอบนับ</th><td>{{ $round->audit_no }} · {{ $round->scope === 'phones' ? 'เฉพาะมือถือ' : 'ทั้งร้าน' }}</td></tr>
            <tr><th>เริ่มนับ</th><td>{{ \App\Support\ThaiDate::long($round->snapshot_at) }}</td></tr>
            <tr><th>ผู้ตรวจนับ</th><td>{{ $round->counter_name }}</td></tr>
            <tr><th>สถานะ</th><td>{{ $round->statusLabel() }}{{ $round->main_count_no ? ' · ใบนับ '.$round->main_count_no : '' }}{{ $round->main_adjustment_no ? ' · ใบปรับปรุง '.$round->main_adjustment_no : '' }}</td></tr>
            <tr><th>สรุป</th><td>ตรง {{ $s['match'] }} · ขาด {{ $s['short'] }} · เกิน {{ $s['over'] }} · ยังไม่นับ {{ $s['not_counted'] }} · เครื่องไม่พบ {{ $s['missing_units'] }}</td></tr>
        </table>
        <table>
            <thead><tr><th>สินค้า</th><th class="n">ระบบตอนนับ</th><th class="n">นับได้</th><th class="n">ผลต่าง</th></tr></thead>
            <tbody>
                @foreach ($cmp['rows'] as $r)
                    <tr>
                        <td>{{ $r['name'] }}<br><span class="muted">{{ $r['sku'] }}</span>
                            @foreach ($r['missing'] as $imei)<br><span class="diff-short">ไม่พบเครื่อง {{ $imei }}</span>@endforeach</td>
                        <td class="n">{{ $r['system'] }}</td>
                        <td class="n">{{ $r['counted'] ?? 'ไม่ได้นับ' }}</td>
                        <td class="n {{ ($r['diff'] ?? 0) < 0 ? 'diff-short' : (($r['diff'] ?? 0) > 0 ? 'diff-over' : '') }}">{{ $r['diff'] === null ? '—' : (($r['diff'] > 0 ? '+' : '').$r['diff']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($cmp['extra'])
            <h2>สแกนแล้วไม่ตรงกับระบบ</h2>
            <table>@foreach ($cmp['extra'] as $e)<tr><td>{{ $e['value'] }}</td><td>{{ $e['note'] }}</td></tr>@endforeach</table>
        @endif
        <p class="muted" style="margin-top:16px">เทียบกับยอดในระบบร้าน ณ ตอนที่นับแต่ละรายการ · การปรับยอดจริงทำโดยเจ้าของร้านในระบบร้าน</p>
    </div>
    <div class="no-print row">
        <button class="btn btn-go grow" type="button" onclick="window.print()">พิมพ์ / บันทึกเป็น PDF</button>
        <a class="btn" href="{{ route('rounds.show', $round) }}">กลับ</a>
    </div>
@endsection
