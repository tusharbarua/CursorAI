<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

class PdfQrCode
{
    public static function dataUri(string $data, int $size = 110): ?string
    {
        $data = trim($data);
        if ($data === '') {
            return null;
        }

        try {
            $response = Http::timeout(6)
                ->retry(1, 250)
                ->get('https://api.qrserver.com/v1/create-qr-code/', [
                    'size' => "{$size}x{$size}",
                    'data' => $data,
                    'format' => 'png',
                ]);

            if (! $response->successful()) {
                return null;
            }

            $body = $response->body();
            if ($body === '') {
                return null;
            }

            return 'data:image/png;base64,' . base64_encode($body);
        } catch (\Throwable) {
            return null;
        }
    }
}
