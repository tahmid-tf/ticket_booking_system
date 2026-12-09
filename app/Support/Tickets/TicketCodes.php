<?php

namespace App\Support\Tickets;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;
use Picqer\Barcode\BarcodeGeneratorPNG;

/**
 * Server-side ticket codes for PDFs and wallet passes. QR uses error correction
 * level Q so a scuffed or partly covered code still scans; Code128 suits cheap
 * laser handhelds.
 */
final class TicketCodes
{
    public static function qrPng(string $payload, int $size = 360): string
    {
        return (new Builder(
            writer: new PngWriter,
            data: $payload,
            errorCorrectionLevel: ErrorCorrectionLevel::Quartile,
            size: $size,
            margin: 0,
        ))->build()->getString();
    }

    public static function barcodePng(string $value, int $height = 70): string
    {
        return (new BarcodeGeneratorPNG)->getBarcode($value, BarcodeGeneratorPNG::TYPE_CODE_128, 3, $height);
    }

    public static function dataUri(string $png): string
    {
        return 'data:image/png;base64,'.base64_encode($png);
    }
}
