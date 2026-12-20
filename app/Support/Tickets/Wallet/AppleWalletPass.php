<?php

namespace App\Support\Tickets\Wallet;

use App\Models\Ticket;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Apple Wallet event ticket (.pkpass): a zip of pass.json, images, a SHA-1
 * manifest and a detached PKCS#7 signature of the manifest made with the Pass
 * Type ID certificate and Apple's WWDR intermediate.
 */
class AppleWalletPass
{
    /**
     * @param  array{pass_type_id: string|null, team_id: string|null, certificate: string|null, certificate_password: string|null, wwdr_certificate: string|null}  $config
     */
    public function __construct(private array $config) {}

    public function enabled(): bool
    {
        return filled($this->config['pass_type_id']) && filled($this->config['team_id'])
            && is_file((string) $this->config['certificate']) && is_file((string) $this->config['wwdr_certificate']);
    }

    /**
     * Finish the pass data and images before creating the manifest. Changing a file after
     * signing would invalidate the pass.
     */
    public function build(Ticket $ticket): string
    {
        $ticket->loadMissing(['event.venue', 'ticketType', 'seat']);

        $files = [
            'pass.json' => json_encode($this->passJson($ticket), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'icon.png' => $this->squarePng(29),
            'icon@2x.png' => $this->squarePng(58),
            'logo.png' => $this->squarePng(50),
        ];
        $files['manifest.json'] = json_encode(array_map('sha1', $files), JSON_UNESCAPED_SLASHES);
        $files['signature'] = $this->sign($files['manifest.json']);

        return $this->zip($files);
    }

    /**
     * @return array<string, mixed>
     */
    private function passJson(Ticket $ticket): array
    {
        $event = $ticket->event;
        $startsAt = $event->starts_at->timezone(config('brand.display_timezone'));

        return [
            'formatVersion' => 1,
            'passTypeIdentifier' => $this->config['pass_type_id'],
            'teamIdentifier' => $this->config['team_id'],
            'serialNumber' => $ticket->ulid,
            'organizationName' => config('brand.name'),
            'description' => $event->title,
            'foregroundColor' => 'rgb(255, 255, 255)',
            'labelColor' => 'rgb(255, 255, 255)',
            'backgroundColor' => self::rgb((string) config('brand.colors.primary')),
            'relevantDate' => $event->starts_at->toIso8601String(),
            'expirationDate' => ($event->ends_at ?? $event->starts_at->copy()->addHours(6))->toIso8601String(),
            'voided' => ! in_array($ticket->status->value, ['valid', 'used'], true),
            'barcodes' => [[
                'format' => 'PKBarcodeFormatQR',
                'message' => $ticket->qrPayload(),
                'messageEncoding' => 'iso-8859-1',
                'altText' => $ticket->short_code,
            ]],
            'eventTicket' => [
                'primaryFields' => [['key' => 'event', 'label' => $ticket->ticketType->name, 'value' => $event->title]],
                'secondaryFields' => [
                    ['key' => 'date', 'label' => __('Date'), 'value' => $startsAt->format('j M Y, g:i A')],
                    ['key' => 'venue', 'label' => __('Venue'), 'value' => $event->is_online ? __('Online event') : (string) $event->venue?->name],
                ],
                'auxiliaryFields' => array_values(array_filter([
                    ['key' => 'holder', 'label' => __('Name'), 'value' => (string) $ticket->holder_name],
                    $ticket->seat ? ['key' => 'seat', 'label' => __('Seat'), 'value' => $ticket->seat->label] : null,
                ])),
                'backFields' => [['key' => 'code', 'label' => __('Ticket code'), 'value' => $ticket->short_code]],
            ],
        ];
    }

    private function sign(string $manifest): string
    {
        if (! openssl_pkcs12_read((string) file_get_contents((string) $this->config['certificate']), $credentials, (string) $this->config['certificate_password'])) {
            throw new RuntimeException('Could not read the Apple Wallet certificate.');
        }

        $directory = storage_path('app/private/pkpass/'.Str::random(16));
        File::ensureDirectoryExists($directory);

        try {
            file_put_contents("{$directory}/manifest.json", $manifest);
            $signed = openssl_pkcs7_sign(
                "{$directory}/manifest.json",
                "{$directory}/signature",
                $credentials['cert'],
                $credentials['pkey'],
                [],
                PKCS7_BINARY | PKCS7_DETACHED,
                (string) $this->config['wwdr_certificate'],
            );

            if (! $signed) {
                throw new RuntimeException('Signing the Apple Wallet pass failed.');
            }

            return self::smimeToDer((string) file_get_contents("{$directory}/signature"));
        } finally {
            File::deleteDirectory($directory);
        }
    }

    /**
     * openssl_pkcs7_sign writes S/MIME; Wallet wants the raw DER signature.
     */
    private static function smimeToDer(string $smime): string
    {
        $marker = 'filename="smime.p7s"';
        $body = substr($smime, strpos($smime, $marker) + strlen($marker));
        $body = substr($body, 0, (int) strpos($body, '------'));

        return (string) base64_decode(trim($body));
    }

    /**
     * @param  array<string, string>  $files
     */
    private function zip(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pkpass');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    private function squarePng(int $size): string
    {
        $image = imagecreatetruecolor($size, $size);
        [$red, $green, $blue] = sscanf(ltrim((string) config('brand.colors.primary'), '#'), '%02x%02x%02x');
        imagefill($image, 0, 0, imagecolorallocate($image, $red ?? 0, $green ?? 0, $blue ?? 0));

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private static function rgb(string $hex): string
    {
        [$red, $green, $blue] = sscanf(ltrim($hex, '#'), '%02x%02x%02x');

        return "rgb({$red}, {$green}, {$blue})";
    }
}
