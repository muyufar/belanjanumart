<?php

namespace App\Support;

/** URL CSS/JS + ?v=waktu ubah berkas: server & browser menyimpan berkas 7 hari, jadi alamat harus berubah saat isinya berubah. */
class VersionedAsset
{
    public static function url(string $path): string
    {
        $time = @filemtime(public_path($path));

        return asset($path).($time ? '?v='.$time : '');
    }
}
