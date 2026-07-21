<?php

namespace Tests\Support;

/**
 * Lightweight text extraction from DomPDF output for layout assertions (not visual validation).
 */
trait ExtractsPdfText
{
    protected function extractPdfText(string $pdfBinary): string
    {
        $parts = [];

        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdfBinary, $streams)) {
            foreach ($streams[1] as $stream) {
                $decoded = @gzuncompress($stream);
                if ($decoded === false) {
                    $decoded = @gzinflate(substr($stream, 2));
                }
                if ($decoded !== false) {
                    $parts[] = $this->parsePdfContentStream($decoded);
                }
            }
        }

        if (preg_match_all('/\(([^\\\\)]*(?:\\\\.[^\\\\)]*)*)\)/s', $pdfBinary, $matches)) {
            foreach ($matches[1] as $literal) {
                $decoded = stripcslashes($literal);
                if ($decoded !== '' && preg_match('/[\x20-\x7E]/', $decoded)) {
                    $parts[] = $decoded;
                }
            }
        }

        return $this->normalizePdfText(implode(' ', $parts));
    }

    protected function normalizePdfText(string $text): string
    {
        if (str_contains($text, "\0")) {
            $text = str_replace("\0", '', $text);
        }

        return preg_replace('/\s+/', ' ', $text) ?? '';
    }

    protected function parsePdfContentStream(string $stream): string
    {
        $parts = [];

        if (preg_match_all('/<([0-9A-Fa-f]+)>/', $stream, $hexMatches)) {
            foreach ($hexMatches[1] as $hex) {
                if ($hex === '' || strlen($hex) % 2 !== 0) {
                    continue;
                }
                $bin = hex2bin($hex);
                if ($bin === false) {
                    continue;
                }
                if (str_contains($bin, "\0")) {
                    $parts[] = str_replace("\0", '', $bin);
                } else {
                    $utf16 = @mb_convert_encoding($bin, 'UTF-8', 'UTF-16BE');
                    if (is_string($utf16) && $utf16 !== '') {
                        $parts[] = $utf16;
                    }
                    if (preg_match('/[\x20-\x7E]{2,}/', $bin)) {
                        $parts[] = $bin;
                    }
                }
            }
        }

        if (preg_match_all('/\(([^\\\\)]*(?:\\\\.[^\\\\)]*)*)\)/s', $stream, $literalMatches)) {
            foreach ($literalMatches[1] as $literal) {
                $decoded = stripcslashes($literal);
                if ($decoded !== '') {
                    $parts[] = $decoded;
                }
            }
        }

        return implode(' ', $parts);
    }

    protected function pdfContains(string $pdfBinary, string $needle): bool
    {
        if (str_contains($pdfBinary, $needle)) {
            return true;
        }

        $text = $this->extractPdfText($pdfBinary);
        if (str_contains($text, $needle)) {
            return true;
        }

        $utf16Needle = @mb_convert_encoding($needle, 'UTF-16BE', 'UTF-8');
        if (is_string($utf16Needle) && str_contains($pdfBinary, $utf16Needle)) {
            return true;
        }

        return false;
    }

    protected function assertPdfContains(string $pdfBinary, string $needle): void
    {
        $this->assertTrue(
            $this->pdfContains($pdfBinary, $needle),
            "Expected PDF to contain [{$needle}]"
        );
    }

    protected function assertPdfValid(string $pdfBinary, int $minBytes = 500): void
    {
        $this->assertStringStartsWith('%PDF-', $pdfBinary);
        $this->assertGreaterThan($minBytes, strlen($pdfBinary));
    }
}
