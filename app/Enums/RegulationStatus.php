<?php

namespace App\Enums;

use Spatie\Enum\Laravel\Enum;

/**
 * @method static self DIJADWALKAN()
 * @method static self MENUNGGU_VERIFIKASI_KAMTIB()
 * @method static self AKTIF()
 * @method static self SELESAI()
 * @method static self DITOLAK()
 * @method static self KADALUARSA()
 */
final class RegulationStatus extends Enum
{
    /**
     * @return array<string, string>
     */
    protected static function values(): array
    {
        return [
            'DIJADWALKAN' => 'dijadwalkan',
            'MENUNGGU_VERIFIKASI_KAMTIB' => 'menunggu_verifikasi_kamtib',
            'AKTIF' => 'aktif',
            'SELESAI' => 'selesai',
            'DITOLAK' => 'ditolak',
            'KADALUARSA' => 'kadaluarsa',
        ];
    }

    protected static function labels(): array
    {
        return [
            'DIJADWALKAN' => 'Dijadwalkan',
            'MENUNGGU_VERIFIKASI_KAMTIB' => 'Menunggu Verifikasi KAMTIB',
            'AKTIF' => 'Aktif',
            'SELESAI' => 'Selesai',
            'DITOLAK' => 'Ditolak',
            'KADALUARSA' => 'Kadaluarsa',
        ];
    }

    public function isTerminal(): bool
    {
        return $this->equals(self::SELESAI(), self::DITOLAK(), self::KADALUARSA());
    }
}