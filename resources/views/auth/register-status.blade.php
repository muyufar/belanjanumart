@extends('layouts.app')

@section('page_class', 'page--auth')
@section('title', 'Status pendaftaran — '.config('marketplace.name'))

@section('content')
    <div class="panel reg">
        <h1 class="reg__title">Status pendaftaran</h1>

        @if($statusError || $errors->any())
            <div class="toast toast--err reg__error" role="alert">{{ $statusError ?: $errors->first() }}</div>
        @endif

        @if($application)
            <div class="reg__status reg__status--{{ $application['status'] }}">
                @if($application['status'] === 'approved')
                    <b>Disetujui</b>
                    <p>Selamat datang, {{ $application['nama'] }}. Ini nomor kartu member Anda. Nomor ini dipakai untuk masuk, jadi simpan dan jangan dibagikan.</p>
                    <span class="reg__card">{{ $application['kartu'] }}</span>
                    @if($application['catatan'])<p>Catatan admin: {{ $application['catatan'] }}</p>@endif
                @elseif($application['status'] === 'rejected')
                    <b>Belum disetujui</b>
                    <p>Alasan: {{ $application['catatan'] }}</p>
                    <p>Perbaiki datanya, lalu kirim pendaftaran baru.</p>
                @else
                    <b>Menunggu persetujuan</b>
                    <p>Terima kasih, {{ $application['nama'] }}. Admin gudang NUMART sedang memeriksa data Anda.</p>
                    <p>Simpan kode ini untuk mengecek status bersama nomor HP Anda:</p>
                    <span class="reg__card">{{ $application['kode'] }}</span>
                @endif
            </div>
            @if($application['status'] === 'approved')
                <form method="post" action="{{ route('login') }}">@csrf<input type="hidden" name="card_number" value="{{ $application['kartu'] }}"><button class="btn block" type="submit">Masuk dan mulai belanja</button></form>
            @elseif($application['status'] === 'rejected')
                <a class="btn block" href="{{ route('register') }}">Daftar ulang</a>
            @else
                <a class="btn block secondary" href="{{ route('register.status') }}">Muat ulang status</a>
            @endif
        @endif

        <form method="post" action="{{ route('register.lookup') }}" class="reg__lookup">
            @csrf
            <h2 class="reg__sub">{{ $application ? 'Cek pendaftaran lain' : 'Masukkan kode pendaftaran' }}</h2>
            <div class="field"><label for="s_kode">Kode pendaftaran</label><input id="s_kode" name="kode" value="{{ old('kode', $application ? '' : $kode) }}" maxlength="20" placeholder="DFT-XXXXXXXX" autocomplete="off" style="text-transform:uppercase" required></div>
            <div class="field"><label for="s_hp">No. HP yang didaftarkan</label><input id="s_hp" type="tel" name="hp" value="{{ old('hp') }}" maxlength="30" inputmode="tel" required></div>
            <button class="btn block {{ $application ? 'secondary' : '' }}" type="submit">Cek status</button>
        </form>
        <p class="muted reg__foot"><a href="{{ route('register') }}">Daftar member</a> · <a href="{{ route('login') }}">Masuk</a></p>
    </div>
@endsection
