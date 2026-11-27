<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/** Thai dates with the Buddhist year, e.g. "28 พ.ย. 2569 04:29". */
class ThaiDate
{
    private const SHORT = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

    private const LONG = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

    public static function short(?DateTimeInterface $d, bool $time = true): string
    {
        return $d ? self::make($d, self::SHORT, $time) : '—';
    }

    public static function long(?DateTimeInterface $d, bool $time = true): string
    {
        return $d ? self::make($d, self::LONG, $time) : '—';
    }

    private static function make(DateTimeInterface $d, array $months, bool $time): string
    {
        $d = Carbon::instance($d)->setTimezone(config('app.timezone'));

        return $d->day.' '.$months[$d->month - 1].' '.($d->year + 543).($time ? ' '.$d->format('H:i') : '');
    }
}
