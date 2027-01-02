<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\NumartErpClient;
use App\Support\NumartSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/**
 * Pendaftaran member dari web. Data + foto KTP / warung diteruskan ke NUMART ERP dan TIDAK disimpan di sini;
 * pendaftar baru menjadi member (punya nomor kartu) setelah disetujui admin gudang di Backoffice ERP.
 */
class MarketplaceRegisterController extends Controller
{
    private const LEVELS = ['provinsi', 'kabupaten', 'kecamatan', 'desa'];

    /** Session: {kode, hp} pendaftaran yang sedang dilihat — tidak lewat URL agar nomor HP tidak tercatat di log. */
    private const SESSION = 'member_application';

    public function __construct(protected NumartErpClient $erp) {}

    public function create(Request $request): View|RedirectResponse
    {
        if (! NumartSource::erp()) {
            return redirect()->route('login')->with('error', 'Pendaftaran member lewat website belum dibuka. Silakan daftar di toko NUMART terdekat.');
        }

        $referral = $request->query('referral');   // tautan yang dibagikan kader: /daftar?referral=KDR-…

        return view('auth.register', ['cartCount' => 0, 'referral' => is_string($referral) ? mb_substr($referral, 0, 20) : '', 'ref' => old('ref') ?: 'web-'.Str::uuid()]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless(NumartSource::erp(), 404);

        $rules = ['ref' => 'required|string|min:8|max:64', 'jenis' => ['required', Rule::in(['perorangan', 'warung'])], 'nama' => 'required|string|max:255',
            'nama_warung' => 'exclude_unless:jenis,warung|required|string|max:150', 'hp' => ['required', 'string', 'max:30', 'regex:/^[\s\-.()]*(\+?62|0)?[\s\-.()]*8[\d\s\-.()]{7,20}$/'],
            'email' => 'nullable|email|max:255', 'kode_referral' => 'nullable|string|max:20', 'alamat' => 'required|string|min:5|max:500',
            'ktp' => 'required|image|mimes:jpg,jpeg,png,webp|max:3000', 'foto_warung' => 'exclude_unless:jenis,warung|required|image|mimes:jpg,jpeg,png,webp|max:3000', 'setuju' => 'accepted'];
        foreach (self::LEVELS as $l) {
            $rules["wilayah.$l"] = 'required|string|max:100';
            $rules["wilayah.kode_$l"] = 'required|string|max:13|regex:/^[0-9.]+$/';
        }
        $d = $request->validate($rules, [
            'required' => ':attribute wajib diisi.', 'accepted' => 'Centang persetujuan untuk melanjutkan.', 'hp.regex' => 'Isi nomor HP yang benar, mis. 081234567890.',
            'email' => 'Alamat email tidak benar.', 'min' => ':attribute terlalu pendek.', 'max' => ':attribute terlalu panjang.', 'regex' => ':attribute tidak benar.', 'in' => ':attribute tidak benar.',
            'image' => ':attribute harus berupa gambar.', 'mimes' => ':attribute harus JPG, PNG, atau WebP.', 'uploaded' => ':attribute gagal diunggah, coba foto yang lebih kecil.',
            'ktp.max' => 'Foto KTP maksimal 3 MB.', 'foto_warung.max' => 'Foto warung maksimal 3 MB.',
        ], ['jenis' => 'Jenis member', 'nama' => 'Nama', 'nama_warung' => 'Nama warung', 'kode_referral' => 'Kode referral', 'hp' => 'Nomor HP', 'alamat' => 'Alamat', 'ktp' => 'Foto KTP', 'foto_warung' => 'Foto warung',
            'wilayah.provinsi' => 'Provinsi', 'wilayah.kabupaten' => 'Kabupaten / kota', 'wilayah.kecamatan' => 'Kecamatan', 'wilayah.desa' => 'Desa / kelurahan',
            'wilayah.kode_provinsi' => 'Provinsi', 'wilayah.kode_kabupaten' => 'Kabupaten / kota', 'wilayah.kode_kecamatan' => 'Kecamatan', 'wilayah.kode_desa' => 'Desa / kelurahan']);

        try {
            $a = $this->erp->submitMemberApplication([
                'ref' => $d['ref'], 'nama' => $d['nama'], 'hp' => $d['hp'], 'email' => $d['email'] ?? null, 'alamat' => $d['alamat'],
                'wilayah' => $d['wilayah'], 'jenis' => $d['jenis'], 'nama_warung' => $d['nama_warung'] ?? null, 'kode_referral' => $d['kode_referral'] ?? null,
            ], $request->file('ktp')->get(), isset($d['foto_warung']) ? $request->file('foto_warung')->get() : null);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['form' => $this->message($e, 'Pendaftaran gagal dikirim.')]);
        }

        $request->session()->put(self::SESSION, ['kode' => $a['kode'], 'hp' => $d['hp']]);
        $url = route('register.status');

        return $request->expectsJson() ? response()->json(['url' => $url], 201) : redirect($url);
    }

    public function status(Request $request): View|RedirectResponse
    {
        if (! NumartSource::erp()) {
            return redirect()->route('login');
        }
        $key = $request->session()->get(self::SESSION);
        $application = null;
        $error = null;
        if ($key) {
            try {
                $application = $this->erp->memberApplicationStatus($key['kode'], $key['hp']);
            } catch (RuntimeException $e) {
                $error = $e->getCode() === 404 ? 'Pendaftaran tidak ditemukan. Periksa kode pendaftaran dan nomor HP.' : $this->message($e, 'Status belum bisa dimuat.');
                if ($e->getCode() === 404) {
                    $request->session()->forget(self::SESSION);
                }
            }
        }

        return view('auth.register-status', ['cartCount' => 0, 'application' => $application, 'statusError' => $error, 'kode' => $key['kode'] ?? '']);
    }

    /** Cek pendaftaran memakai kode + nomor HP (mis. dari HP lain). */
    public function lookup(Request $request): RedirectResponse
    {
        abort_unless(NumartSource::erp(), 404);
        $d = $request->validate(['kode' => 'required|string|max:20', 'hp' => 'required|string|max:30'], ['required' => 'Isi kode pendaftaran dan nomor HP.']);
        $request->session()->put(self::SESSION, $d);

        return redirect()->route('register.status');
    }

    /** Pilihan alamat berjenjang dari ERP (data publik Kemendagri). */
    public function regions(Request $request, string $level): JsonResponse
    {
        abort_unless(NumartSource::erp(), 404);
        $parent = $request->validate(['induk' => ['nullable', 'string', 'max:13', 'regex:/^[0-9.]+$/', Rule::requiredIf($level !== 'provinsi')]])['induk'] ?? null;
        try {
            $rows = Cache::remember("wilayah:$level:$parent", now()->addDay(), fn () => $this->erp->regions($level, $parent));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $this->message($e, 'Daftar wilayah belum bisa dimuat.')], 503);
        }

        return response()->json(['data' => $rows]);
    }

    /** Pesan ERP yang ditujukan ke pengguna hanya dari penolakan 422; selain itu dicatat di log. */
    private function message(RuntimeException $e, string $prefix): string
    {
        if ($e->getCode() === 422) {
            return (string) preg_replace('/^\[[A-Z0-9_]+\]\s*/', '', $e->getMessage());
        }
        Log::error('Pendaftaran member: ERP bermasalah', ['exception' => $e]);

        return $prefix.' Layanan member sedang bermasalah, silakan coba lagi beberapa saat lagi.';
    }
}
