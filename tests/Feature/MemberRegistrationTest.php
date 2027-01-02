<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Pendaftaran member dari web → ERP (dipalsukan): tidak ada akun/nomor kartu sebelum admin gudang menyetujui. */
class MemberRegistrationTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{path:string, body:array}> */
    private array $calls = [];

    private array $application = ['kode' => 'DFT-ABCD2345', 'nama' => 'Bu Rina', 'status' => 'pending', 'catatan' => null, 'kartu' => null];

    private ?array $error = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.numart_source' => 'erp', 'services.numart_erp' => array_merge(config('services.numart_erp'), ['url' => 'http://erp.test', 'client_id' => 'nmc_uji', 'secret' => 'rahasia-uji'])]);
        Http::fake(function (HttpRequest $r) {
            $path = str_replace('/api/v1/integrasi', '', parse_url($r->url(), PHP_URL_PATH));
            $body = json_decode($r->body() ?: '[]', true) ?: [];
            $this->calls[] = ['path' => $path, 'body' => $body];
            if ($this->error) {
                return Http::response(['error' => ['code' => $this->error[1], 'message' => $this->error[2]]], $this->error[0]);
            }

            return match ($path) {
                '/pelanggan/pendaftaran' => Http::response(['data' => $this->application], 201),
                '/pelanggan/pendaftaran/status' => $body['kode'] === $this->application['kode'] && $body['hp'] === '081234567001' ? Http::response(['data' => $this->application])
                    : Http::response(['error' => ['code' => 'NOT_FOUND', 'message' => 'Pendaftaran tidak ditemukan.']], 404),
                '/wilayah/kabupaten' => Http::response(['data' => [['kode' => '33.08', 'nama' => 'Kabupaten Magelang']]]),
                default => Http::response(['error' => ['code' => 'NOT_FOUND', 'message' => $path]], 404),
            };
        });
    }

    private function isian(array $ganti = []): array
    {
        return array_merge(['ref' => 'web-ref-0001', 'jenis' => 'warung', 'nama' => 'Bu Rina', 'nama_warung' => 'Warung Rina', 'hp' => '081234567001', 'alamat' => 'Krajan RT 02/03', 'setuju' => '1',
            'wilayah' => ['provinsi' => 'Jawa Tengah', 'kode_provinsi' => '33', 'kabupaten' => 'Kabupaten Magelang', 'kode_kabupaten' => '33.08', 'kecamatan' => 'Mertoyudan', 'kode_kecamatan' => '33.08.15', 'desa' => 'Danurejo', 'kode_desa' => '33.08.15.2001'],
            'ktp' => UploadedFile::fake()->image('ktp.jpg', 40, 30), 'foto_warung' => UploadedFile::fake()->image('warung.png', 40, 30)], $ganti);
    }

    public function test_registration_is_sent_to_erp_and_waits_for_approval(): void
    {
        $this->get('/daftar')->assertOk()->assertSee('Kirim pendaftaran');
        $this->get('/daftar')->assertSee('css/marketplace.css?v='.filemtime(public_path('css/marketplace.css')), false);   // CSS lama tidak tertinggal di cache browser
        $this->get('/masuk')->assertOk()->assertSee('/daftar', false);
        $this->get('/daftar?referral=KDR-UJI001')->assertOk()->assertSee('value="KDR-UJI001"', false);
        $this->postJson('/daftar', $this->isian(['kode_referral' => 'KDR-UJI001']))->assertCreated()->assertJson(['url' => route('register.status')]);

        $body = $this->calls[0]['body'];
        $this->assertSame(['web-ref-0001', 'warung', 'Warung Rina', '33.08.15.2001'], [$body['ref'], $body['jenis'], $body['nama_warung'], $body['wilayah']['kode_desa']]);
        $this->assertSame('KDR-UJI001', $body['kode_referral']);
        $this->assertSame([true, true], [getimagesizefromstring(base64_decode($body['ktp_base64'])) !== false, getimagesizefromstring(base64_decode($body['foto_warung_base64'])) !== false]);
        $this->assertSame(0, User::count(), 'belum ada akun sebelum disetujui');
        $this->assertGuest();

        $this->get('/daftar/status')->assertOk()->assertSee('Menunggu persetujuan')->assertSee('DFT-ABCD2345');
        $this->application = ['status' => 'approved', 'kartu' => 'NUBLJ00000091'] + $this->application;
        $this->get('/daftar/status')->assertOk()->assertSee('Disetujui')->assertSee('NUBLJ00000091');
    }

    public function test_status_lookup_needs_matching_code_and_phone(): void
    {
        $this->application = ['status' => 'rejected', 'catatan' => 'Foto KTP buram'] + $this->application;
        $this->get('/daftar/status')->assertOk()->assertSee('Masukkan kode pendaftaran');
        $this->post('/daftar/status', ['kode' => 'DFT-ABCD2345', 'hp' => '0800'])->assertRedirect(route('register.status'));
        $this->get('/daftar/status')->assertOk()->assertSee('tidak ditemukan')->assertDontSee('Foto KTP buram');
        $this->post('/daftar/status', ['kode' => 'DFT-ABCD2345', 'hp' => '081234567001']);
        $this->get('/daftar/status')->assertOk()->assertSee('Foto KTP buram')->assertSee('Daftar ulang');
    }

    public function test_invalid_input_never_reaches_erp_and_erp_errors_are_readable(): void
    {
        $this->postJson('/daftar', $this->isian(['foto_warung' => null]))->assertStatus(422)->assertJsonValidationErrors('foto_warung');
        $this->postJson('/daftar', $this->isian(['ktp' => UploadedFile::fake()->create('ktp.pdf', 10, 'application/pdf')]))->assertStatus(422)->assertJsonValidationErrors('ktp');
        $this->postJson('/daftar', $this->isian(['hp' => '12345']))->assertStatus(422)->assertJsonValidationErrors('hp');
        $this->postJson('/daftar', $this->isian(['wilayah' => ['provinsi' => 'Jawa Tengah', 'kode_provinsi' => '33']]))->assertStatus(422)->assertJsonValidationErrors('wilayah.kode_desa');
        $this->postJson('/daftar', $this->isian(['setuju' => null]))->assertStatus(422)->assertJsonValidationErrors('setuju');
        $this->assertSame([], $this->calls);

        // perorangan: isian warung diabaikan
        $this->postJson('/daftar', $this->isian(['jenis' => 'perorangan', 'foto_warung' => null, 'nama_warung' => '']))->assertCreated();
        $this->assertArrayNotHasKey('nama_warung', $this->calls[0]['body']);
        $this->assertArrayNotHasKey('kode_referral', $this->calls[0]['body']);

        $this->error = [422, 'VALIDATION', 'Nomor HP ini sudah terdaftar sebagai member.'];
        $this->postJson('/daftar', $this->isian())->assertStatus(422)->assertJsonPath('errors.form.0', 'Nomor HP ini sudah terdaftar sebagai member.');
        $this->error = [401, 'INVALID_SIGNATURE', 'Autentikasi integrasi gagal.'];
        $this->assertStringNotContainsString('integrasi', $this->postJson('/daftar', $this->isian())->assertStatus(422)->json('errors.form.0'));
    }

    public function test_regions_proxy_and_closed_when_source_is_pos(): void
    {
        $this->getJson('/daftar/wilayah/kabupaten?induk=33')->assertOk()->assertJsonPath('data.0.kode', '33.08');
        $this->getJson('/daftar/wilayah/kabupaten')->assertStatus(422);
        $this->getJson('/daftar/wilayah/negara')->assertNotFound();
        config(['marketplace.numart_source' => 'pos']);
        $this->get('/daftar')->assertRedirect(route('login'));
        $this->postJson('/daftar', $this->isian())->assertNotFound();
        $this->get('/masuk')->assertOk()->assertDontSee('Daftar member');
    }
}
