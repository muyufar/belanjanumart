@extends('layouts.app')

@section('page_class', 'page--auth')
@section('title', 'Daftar member — '.config('marketplace.name'))

@section('content')
    <div class="panel reg">
        <h1 class="reg__title">Daftar member</h1>
        <p class="muted reg__lead">Isi data sesuai KTP. Admin gudang NUMART memeriksa pendaftaran Anda, lalu nomor kartu member diterbitkan.</p>

        <div class="toast toast--err reg__error" id="regError" role="alert" tabindex="-1" @if(! $errors->any()) hidden @endif>{{ $errors->first() }}</div>

        <form method="post" action="{{ route('register.store') }}" enctype="multipart/form-data" id="regForm" data-regions="{{ url('/daftar/wilayah') }}">
            @csrf
            <input type="hidden" name="ref" value="{{ $ref }}">

            <fieldset class="reg__kinds">
                <legend>Mendaftar sebagai</legend>
                <label><input type="radio" name="jenis" value="perorangan" @checked(old('jenis', 'perorangan') === 'perorangan')><span><b>Perorangan</b>Belanja rumah tangga</span></label>
                <label><input type="radio" name="jenis" value="warung" @checked(old('jenis') === 'warung')><span><b>Warung / toko</b>Belanja untuk dijual lagi</span></label>
            </fieldset>

            <div class="field"><label for="r_nama">Nama sesuai KTP</label><input id="r_nama" name="nama" value="{{ old('nama') }}" maxlength="255" autocomplete="name" required></div>
            <div class="field" data-warung><label for="r_warung">Nama warung</label><input id="r_warung" name="nama_warung" value="{{ old('nama_warung') }}" maxlength="150" required></div>
            <div class="field"><label for="r_hp">No. HP / WhatsApp</label><input id="r_hp" type="tel" name="hp" value="{{ old('hp') }}" maxlength="30" autocomplete="tel" inputmode="tel" placeholder="081234567890" required></div>
            <div class="field"><label for="r_email">Email (opsional)</label><input id="r_email" type="email" name="email" value="{{ old('email') }}" maxlength="255" autocomplete="email"></div>
            <div class="field"><label for="r_referral">Kode referral (opsional)</label><input id="r_referral" name="kode_referral" value="{{ old('kode_referral', $referral) }}" maxlength="20" placeholder="KDR-XXXXXX" autocomplete="off" style="text-transform:uppercase" aria-describedby="r_referral_hint"><p class="muted" id="r_referral_hint" style="margin:6px 0 0">Isi bila Anda diajak oleh mitra kader NUMART.</p></div>

            <h2 class="reg__sub">Alamat</h2>
            <div class="reg__grid">
                @foreach(['provinsi' => ['Provinsi', '33'], 'kabupaten' => ['Kabupaten / kota', '33.08'], 'kecamatan' => ['Kecamatan', ''], 'desa' => ['Desa / kelurahan', '']] as $level => [$label, $default])
                    <div class="field">
                        <label for="r_{{ $level }}">{{ $label }}</label>
                        <select id="r_{{ $level }}" name="wilayah[kode_{{ $level }}]" data-level="{{ $level }}" data-value="{{ old("wilayah.kode_$level", $default) }}" required disabled><option value="">Pilih</option></select>
                        <input type="hidden" name="wilayah[{{ $level }}]" value="{{ old("wilayah.$level") }}">
                    </div>
                @endforeach
            </div>
            <div class="field"><label for="r_alamat">Jalan / dusun, RT/RW, atau patokan</label><textarea id="r_alamat" name="alamat" rows="2" maxlength="500" required>{{ old('alamat') }}</textarea></div>

            <h2 class="reg__sub">Foto dokumen</h2>
            <div class="reg__grid">
                <div class="field reg__photo"><label for="r_ktp">Foto KTP</label><input id="r_ktp" type="file" name="ktp" accept="image/*" required><img alt="Pratinjau foto KTP" hidden></div>
                <div class="field reg__photo" data-warung><label for="r_foto">Foto warung (tampak depan)</label><input id="r_foto" type="file" name="foto_warung" accept="image/*" required><img alt="Pratinjau foto warung" hidden></div>
            </div>

            <label class="reg__agree"><input type="checkbox" name="setuju" value="1" required><span>Data ini benar, dan saya setuju data serta foto KTP dipakai NUMART untuk memeriksa pendaftaran member.</span></label>
            <button class="btn block" type="submit" id="regSubmit">Kirim pendaftaran</button>
        </form>
        <p class="muted reg__foot">Sudah mendaftar? <a href="{{ route('register.status') }}">Cek status pendaftaran</a><br>Sudah punya kartu? <a href="{{ route('login') }}">Masuk</a></p>
    </div>
    <script src="{{ \App\Support\VersionedAsset::url('js/register.js') }}" defer></script>
@endsection
