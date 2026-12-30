/* Form daftar member: wilayah berjenjang, foto diperkecil di HP, kirim tanpa kehilangan isian bila ada yang salah. */
(function () {
    var form = document.getElementById('regForm');
    if (!form) return;
    var errorBox = document.getElementById('regError'), submit = document.getElementById('regSubmit');
    var levels = ['provinsi', 'kabupaten', 'kecamatan', 'desa'];
    var sel = {}, photos = {}, preparing = 0;
    levels.forEach(function (l) { sel[l] = form.querySelector('[data-level="' + l + '"]'); });

    function showError(msg) {
        errorBox.textContent = msg; errorBox.hidden = false;
        errorBox.scrollIntoView({ block: 'center' }); errorBox.focus({ preventScroll: true });
    }

    /* Jenis: isian warung hanya aktif untuk warung */
    function kind() {
        var warung = form.jenis.value === 'warung';
        form.querySelectorAll('[data-warung]').forEach(function (el) {
            el.hidden = !warung;
            el.querySelectorAll('input').forEach(function (i) { i.disabled = !warung; });
        });
    }
    form.querySelectorAll('[name="jenis"]').forEach(function (r) { r.addEventListener('change', kind); });
    kind();

    /* Wilayah */
    var seq = 0;
    function reset(l, text) { sel[l].replaceChildren(new Option(text || 'Pilih', '')); sel[l].disabled = true; sel[l].nextElementSibling.value = ''; }
    function syncName(l) { var o = sel[l].selectedOptions[0]; sel[l].nextElementSibling.value = o && o.value ? o.textContent : ''; }
    async function load(i, wanted) {
        var mine = ++seq;
        for (var j = i; j < levels.length; j++) reset(levels[j]);
        for (; i < levels.length; i++) {
            var l = levels[i], parent = i ? sel[levels[i - 1]].value : '';
            if (i && !parent) return;
            reset(l, 'Memuat…');
            try {
                var res = await fetch(form.dataset.regions + '/' + l + (parent ? '?induk=' + encodeURIComponent(parent) : ''), { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error();
                var rows = (await res.json()).data;
                if (mine !== seq) return;
                reset(l);
                rows.forEach(function (r) { sel[l].add(new Option(r.nama, r.kode)); });
                sel[l].disabled = false;
                if (wanted && wanted[l]) sel[l].value = wanted[l];
                if (sel[l].selectedIndex < 0) sel[l].value = '';
                syncName(l);
            } catch (e) {
                if (mine !== seq) return;
                reset(l, 'Gagal dimuat');
                showError('Daftar wilayah belum bisa dimuat. Periksa koneksi, lalu muat ulang halaman.');
                return;
            }
        }
    }
    levels.forEach(function (l, i) { sel[l].addEventListener('change', function () { syncName(l); if (i < 3) load(i + 1); }); });
    var initial = {};
    levels.forEach(function (l) { initial[l] = sel[l].dataset.value; });
    load(0, initial);

    /* Foto kamera HP bisa > 5 MB: perkecil ke sisi terpanjang 1600 px (JPEG) sebelum dikirim. */
    async function shrink(file) {
        var url = URL.createObjectURL(file);
        try {
            var img = new Image(); img.src = url; await img.decode();
            var s = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight));
            var c = document.createElement('canvas');
            c.width = Math.round(img.naturalWidth * s); c.height = Math.round(img.naturalHeight * s);
            var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
            return await new Promise(function (ok) { c.toBlob(ok, 'image/jpeg', 0.85); });
        } finally { URL.revokeObjectURL(url); }
    }
    form.querySelectorAll('input[type="file"]').forEach(function (input) {
        input.addEventListener('change', async function () {
            var preview = input.parentElement.querySelector('img'), file = input.files[0];
            delete photos[input.name]; preview.hidden = true;
            if (!file) return;
            preparing++; submit.disabled = true;
            try {
                var blob = await shrink(file);
                if (input.files[0] !== file) return;
                photos[input.name] = blob; preview.src = URL.createObjectURL(blob); preview.hidden = false;
            } catch (e) {
                input.value = ''; showError('Foto tidak bisa dibaca. Pilih foto JPG atau PNG.');
            } finally { if (--preparing === 0) submit.disabled = false; }
        });
    });

    form.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        if (submit.disabled) return;
        errorBox.hidden = true;
        var data = new FormData(form), label = submit.textContent;
        Object.keys(photos).forEach(function (k) { if (data.has(k)) data.set(k, photos[k], k + '.jpg'); });
        submit.disabled = true; submit.textContent = 'Mengirim…';
        try {
            var res = await fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
            var json = await res.json().catch(function () { return {}; });
            if (res.ok) { location.href = json.url; return; }
            if (res.status === 419) showError('Halaman sudah terlalu lama dibuka. Muat ulang halaman, lalu isi kembali.');
            else if (res.status === 429) showError('Terlalu banyak percobaan. Tunggu beberapa menit, lalu kirim lagi.');
            else showError(json.errors ? Object.values(json.errors)[0][0] : 'Pendaftaran gagal dikirim. Coba lagi beberapa saat lagi.');
        } catch (e) {
            showError('Koneksi terputus. Isian Anda masih ada; coba kirim lagi.');
        }
        submit.disabled = false; submit.textContent = label;
    });
    /* Kembali dari halaman status: minta formulir baru (ref lama sudah terpakai). */
    window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
})();
