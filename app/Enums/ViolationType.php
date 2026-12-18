<?php

namespace App\Enums;

use Spatie\Enum\Laravel\Enum;

/**
 * @method static self LAMBAT_KEMBALI()
 * @method static self LAMBAT_PERPANJANG()
 * @method static self LAMBAT_VERIFIKASI()
 */
final class ViolationType extends Enum
{
    /**
     * @return array<string, string>
     */
    protected static function values(): array
    {
        return [
            'LAMBAT_KEMBALI' => 'lambat_kembali',
            'LAMBAT_PERPANJANG' => 'lambat_perpanjang',
            'LAMBAT_VERIFIKASI' => 'lambat_verifikasi',
        ];
    }

    
    /**
     * @return array<string, string>
     */
    protected static function labels(): array
    {
        return [
            'LAMBAT_KEMBALI' => 'Lambat Kembali',
            'LAMBAT_PERPANJANG' => 'Lambat Perpanjang',
            'LAMBAT_VERIFIKASI' => 'Lambat Verifikasi',
        ];
    }
}
