<?php

namespace App\Support;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QROutputInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PdfQrCode
{
    public static function dataUri(string $data, int $size = 110): ?string
    {
        $data = trim($data);
        if ($data === '') {
            return null;
        }

        $local = self::localDataUri($data, $size);
        if ($local !== null) {
            return $local;
        }

        return self::remoteDataUri($data, $size);
    }

    protected static function localDataUri(string $data, int $size): ?string
    {
        try {
            if (! class_exists(QRCode::class)) {
                return null;
            }

            $options = new QROptions([
                'outputType' => QROutputInterface::GDIMAGE_PNG,
                'scale' => max(2, (int) ceil($size / 25)),
                'outputBase64' => true,
                'quietzoneSize' => 1,
            ]);

            $uri = (new QRCode($options))->render($data);

            return is_string($uri) && str_starts_with($uri, 'data:image') ? $uri : null;
        } catch (\Throwable $e) {
            Log::debug('Local QR generation failed', ['message' => $e->getMessage()]);

            return null;
        }
    }

    protected static function remoteDataUri(string $data, int $size): ?string
    {
        try {
            $response = Http::timeout(3)
                ->retry(1, 100)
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
