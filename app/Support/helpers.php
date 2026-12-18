<?php

if (! function_exists('rupiah')) {
    function rupiah(int|float|null $amount, bool $prefix = true): string
    {
        return ($prefix ? 'Rp' : '').number_format((float) $amount, 0, ',', '.');
    }
}

if (! function_exists('terbilang')) {
    /** 19800 → "sembilan belas ribu delapan ratus rupiah" (untuk bukti pembayaran). */
    function terbilang(int $amount, bool $withCurrency = true): string
    {
        $words = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        $say = function (int $n) use (&$say, $words): string {
            return match (true) {
                $n < 12 => $words[$n],
                $n < 20 => $words[$n - 10].' belas',
                $n < 100 => $words[intdiv($n, 10)].' puluh '.$say($n % 10),
                $n < 200 => 'seratus '.$say($n - 100),
                $n < 1000 => $words[intdiv($n, 100)].' ratus '.$say($n % 100),
                $n < 2000 => 'seribu '.$say($n - 1000),
                $n < 1000000 => $say(intdiv($n, 1000)).' ribu '.$say($n % 1000),
                $n < 1000000000 => $say(intdiv($n, 1000000)).' juta '.$say($n % 1000000),
                $n < 1000000000000 => $say(intdiv($n, 1000000000)).' miliar '.$say($n % 1000000000),
                default => $say(intdiv($n, 1000000000000)).' triliun '.$say($n % 1000000000000),
            };
        };

        $text = $amount === 0 ? 'nol' : trim(preg_replace('/\s+/', ' ', $say(abs($amount))));

        return ($amount < 0 ? 'minus ' : '').$text.($withCurrency ? ' rupiah' : '');
    }
}

if (! function_exists('asset_v')) {
    /**
     * URL aset dengan versi = waktu file diubah (app.css?v=1734500000), agar browser/cache hosting
     * selalu mengambil CSS/JS terbaru setelah git pull tanpa perlu hapus cache manual.
     */
    function asset_v(string $path): string
    {
        $file = public_path($path);

        return asset($path).(is_file($file) ? '?v='.filemtime($file) : '');
    }
}
