<?php

namespace Tests\Feature\Tickets;

use App\Support\Tickets\TicketLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

/**
 * Wallet passes are signed with throwaway keys here; real Apple and Google
 * credentials are only configured in production.
 */
class WalletPassTest extends TestCase
{
    use IssuesTickets, RefreshDatabase;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = storage_path('framework/testing/wallet-'.uniqid());
        File::ensureDirectoryExists($this->directory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_wallet_buttons_are_hidden_without_credentials(): void
    {
        $ticket = $this->paidOrder(eventAttributes: ['rotating_qr' => false])->tickets()->sole();

        $this->get(TicketLinks::ticket($ticket))->assertInertia(fn (Assert $page) => $page
            ->where('tickets.0.links.apple', null)
            ->where('tickets.0.links.google', null));
        $this->get(route('tickets.wallet.apple', [$ticket, TicketLinks::token($ticket->ulid)]))->assertNotFound();
    }

    public function test_apple_wallet_pass_is_a_signed_pkpass(): void
    {
        [$certificate, $key] = $this->selfSignedCertificate();
        openssl_pkcs12_export($certificate, $p12, $key, 'secret');
        file_put_contents("{$this->directory}/pass.p12", $p12);
        openssl_x509_export($certificate, $pem);
        file_put_contents("{$this->directory}/wwdr.pem", $pem);
        config(['services.apple_wallet' => [
            'pass_type_id' => 'pass.test.tickets', 'team_id' => 'TEAM123456',
            'certificate' => "{$this->directory}/pass.p12", 'certificate_password' => 'secret', 'wwdr_certificate' => "{$this->directory}/wwdr.pem",
        ]]);
        $ticket = $this->paidOrder(eventAttributes: ['rotating_qr' => false])->tickets()->sole();

        $response = $this->get(route('tickets.wallet.apple', [$ticket, TicketLinks::token($ticket->ulid)]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.apple.pkpass');

        file_put_contents("{$this->directory}/ticket.pkpass", $response->getContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open("{$this->directory}/ticket.pkpass"));
        $pass = json_decode($zip->getFromName('pass.json'), true);
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $signature = $zip->getFromName('signature');
        $zip->close();

        $this->assertSame($ticket->qrPayload(), $pass['barcodes'][0]['message']);
        $this->assertSame('pass.test.tickets', $pass['passTypeIdentifier']);
        $this->assertSame(sha1(json_encode($pass, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), $manifest['pass.json']);
        $this->assertNotEmpty($signature);
        $this->assertSame("\x30", $signature[0], 'Signature must be DER (ASN.1 SEQUENCE), not S/MIME text.');
    }

    public function test_google_wallet_link_carries_a_verifiable_jwt(): void
    {
        [, $key] = $this->selfSignedCertificate();
        openssl_pkey_export($key, $privatePem, null, ['config' => $this->opensslConfig()]);
        file_put_contents("{$this->directory}/google.json", json_encode(['client_email' => 'wallet@test.iam.gserviceaccount.com', 'private_key' => $privatePem]));
        config(['services.google_wallet' => ['issuer_id' => '3388000000012345', 'service_account' => "{$this->directory}/google.json"]]);
        $ticket = $this->paidOrder(eventAttributes: ['rotating_qr' => false])->tickets()->sole();

        $location = $this->get(route('tickets.wallet.google', [$ticket, TicketLinks::token($ticket->ulid)]))->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('https://pay.google.com/gp/v/save/', $location);
        [$header, $claims, $signature] = explode('.', substr($location, strlen('https://pay.google.com/gp/v/save/')));
        $decode = fn (string $part) => base64_decode(strtr($part, '-_', '+/'));
        $this->assertSame(1, openssl_verify("{$header}.{$claims}", $decode($signature), openssl_pkey_get_details($key)['key'], OPENSSL_ALGO_SHA256));
        $payload = json_decode($decode($claims), true);
        $this->assertSame('savetowallet', $payload['typ']);
        $this->assertSame($ticket->qrPayload(), $payload['payload']['eventTicketObjects'][0]['barcode']['value']);
    }

    /**
     * @return array{\OpenSSLCertificate, \OpenSSLAsymmetricKey}
     */
    private function selfSignedCertificate(): array
    {
        $options = ['config' => $this->opensslConfig(), 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
        $key = openssl_pkey_new($options);
        $certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'Wallet Test'], $key, $options), null, $key, 1, $options);

        return [$certificate, $key];
    }

    /**
     * PHP on Windows ships without a default openssl.cnf.
     */
    private function opensslConfig(): string
    {
        $path = "{$this->directory}/openssl.cnf";
        file_put_contents($path, "[ req ]\ndistinguished_name = dn\n[ dn ]\n");

        return $path;
    }
}
