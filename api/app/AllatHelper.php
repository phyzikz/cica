<?php

namespace App;

class AllatHelper
{
    public static function enrichRow(array $row): array
    {
        $honap = (int) $row['kor_honap'];
        $row['faj'] = (int) $row['faj'];
        if ($honap >= 1 && $honap <= 11) {
            $row['kor_cimke'] = 'kolyok';
        }
        $row['faj_szoveg'] = $row['faj'] === 1 ? 'kutya' : 'macska';

        return $row;
    }

    public static function korSzoveg(int $honap): string
    {
        if ($honap === 0) {
            return 'ismeretlen';
        }
        if ($honap < 12) {
            return $honap . ' hónap';
        }
        $ev = intdiv($honap, 12);
        $marad = $honap % 12;
        if ($marad === 0) {
            return $ev . ' év';
        }

        return $ev . ' év ' . $marad . ' hónap';
    }
}