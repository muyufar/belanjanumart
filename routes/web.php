<?php

use App\Http\Controllers\Admin\AffiliateCommissionAdminController;
use App\Http\Controllers\Admin\AffiliateKaderAdminController;
use App\Http\Controllers\Admin\MemberVerificationAdminController;
use App\Http\Controllers\Admin\OrderAdminController;
use App\Http\Controllers\Affiliate\AffiliateDashboardController;
use App\Http\Controllers\Backoffice\AuthController as BackofficeAuthController;
use App\Http\Controllers\Backoffice\AffiliateCommissionController as BackofficeAffiliateCommissionController;
use App\Http\Controllers\Backoffice\AffiliateKaderController as BackofficeAffiliateKaderController;
use App\Http\Controllers\Backoffice\DashboardController as BackofficeDashboardController;
use App\Http\Controllers\Auth\MarketplaceLoginController;
use App\Http\Controllers\Auth\MarketplaceRegisterController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\MemberVerificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ShopController;
use Illuminate\Support\Facades\Route;

Route::get('/masuk', [MarketplaceLoginController::class, 'create'])->name('login');
Route::post('/masuk', [MarketplaceLoginController::class, 'store']);
Route::post('/keluar', [MarketplaceLoginController::class, 'destroy'])->name('logout');

// Daftar member: diteruskan ke ERP, aktif setelah disetujui admin gudang
Route::get('/daftar', [MarketplaceRegisterController::class, 'create'])->name('register');
Route::post('/daftar', [MarketplaceRegisterController::class, 'store'])->middleware('throttle:10,10,daftar')->name('register.store');
Route::get('/daftar/status', [MarketplaceRegisterController::class, 'status'])->middleware('throttle:30,1,daftar-status')->name('register.status');
Route::post('/daftar/status', [MarketplaceRegisterController::class, 'lookup'])->middleware('throttle:10,5,daftar-cek')->name('register.lookup');
Route::get('/daftar/wilayah/{level}', [MarketplaceRegisterController::class, 'regions'])->whereIn('level', ['provinsi', 'kabupaten', 'kecamatan', 'desa'])->middleware('throttle:120,1,wilayah')->name('register.regions');
Route::redirect('/aktivasi', '/masuk');
Route::redirect('/lupa-password', '/masuk');
Route::redirect('/ganti-password', '/masuk');

Route::middleware('auth')->group(function () {
    Route::get('/', [ShopController::class, 'index'])->name('shop.index');
    Route::get('/kategori', [ShopController::class, 'categories'])->name('shop.categories');
    Route::get('/kategori/{kategoriId}', [ShopController::class, 'category'])->name('shop.category')->whereNumber('kategoriId');
    Route::get('/produk/{barangId}', [ShopController::class, 'show'])->name('shop.show')->whereNumber('barangId');

    Route::get('/verifikasi-akun', [MemberVerificationController::class, 'create'])->name('member.verification.create');
    Route::post('/verifikasi-akun', [MemberVerificationController::class, 'store'])->name('member.verification.store');

    Route::get('/keranjang', [CartController::class, 'index'])->name('cart.index');
    Route::post('/keranjang', [CartController::class, 'store'])->name('cart.store');
    Route::patch('/keranjang/{barangId}', [CartController::class, 'update'])->name('cart.update');
    Route::delete('/keranjang/{barangId}', [CartController::class, 'destroy'])->name('cart.destroy');

    Route::get('/checkout', [CheckoutController::class, 'create'])->name('checkout.create');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
    Route::post('/checkout/ongkir', [CheckoutController::class, 'requestShipping'])->middleware('throttle:10,1')->name('checkout.shipping');
    Route::post('/checkout/ongkir/{quote}/batal', [CheckoutController::class, 'cancelShipping'])->whereNumber('quote')->name('checkout.shipping.cancel');

    Route::get('/pesanan/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/pesanan/{order}/bukti-transfer', [OrderController::class, 'uploadProof'])->name('orders.upload-proof');

    Route::get('/profil', [ProfileController::class, 'show'])->name('profile.show');
    Route::post('/profil/kode-referral', [ProfileController::class, 'applyReferralCode'])->name('profile.referral.apply');

    Route::middleware('affiliate_kader')->prefix('mitra-kader')->name('affiliate.')->group(function () {
        Route::get('/', [AffiliateDashboardController::class, 'index'])->name('dashboard');
        Route::get('/mitra', [AffiliateDashboardController::class, 'referrals'])->name('referrals');
        Route::get('/mitra/daftar', [AffiliateDashboardController::class, 'createReferral'])->name('referrals.create');
        Route::post('/mitra/daftar', [AffiliateDashboardController::class, 'storeReferral'])->name('referrals.store');
        Route::get('/belanja', [AffiliateDashboardController::class, 'orders'])->name('orders');
    });
});

Route::middleware(['auth', 'admin'])->prefix('admin')->group(function () {
    Route::get('/pesanan', [OrderAdminController::class, 'index'])->name('admin.orders');
    Route::post('/pesanan/{order}/konfirmasi-lunas', [OrderAdminController::class, 'confirmPayment'])->name('admin.orders.confirm');
    Route::post('/pesanan/{order}/batal', [OrderAdminController::class, 'cancel'])->name('admin.orders.cancel');
    Route::get('/verifikasi-member', [MemberVerificationAdminController::class, 'index'])->name('admin.members.verify');
    Route::post('/verifikasi-member/{user}/setujui', [MemberVerificationAdminController::class, 'approve'])->name('admin.members.approve');
    Route::post('/verifikasi-member/{user}/tolak', [MemberVerificationAdminController::class, 'reject'])->name('admin.members.reject');

    Route::get('/affiliate/komisi', [AffiliateCommissionAdminController::class, 'commissions'])->name('admin.affiliate.commissions');
    Route::post('/affiliate/komisi/{commission}/bayar', [AffiliateCommissionAdminController::class, 'markPaid'])->name('admin.affiliate.commissions.pay');
    Route::get('/affiliate/pengaturan', [AffiliateCommissionAdminController::class, 'settings'])->name('admin.affiliate.settings');
    Route::post('/affiliate/pengaturan', [AffiliateCommissionAdminController::class, 'updateSettings'])->name('admin.affiliate.settings.update');

    Route::redirect('/affiliate/kader', '/backoffice/affiliate/kader')->name('admin.affiliate.kaders');
});

Route::middleware(['auth', 'super_admin'])->prefix('admin')->group(function () {
    Route::post('/affiliate/kader', [AffiliateKaderAdminController::class, 'store'])->name('admin.affiliate.kaders.store');
    Route::post('/affiliate/kader/{user}/toggle', [AffiliateKaderAdminController::class, 'toggleActive'])->name('admin.affiliate.kaders.toggle');
});

Route::prefix('backoffice')->name('backoffice.')->group(function () {
    Route::get('/masuk', [BackofficeAuthController::class, 'create'])->name('login');
    Route::post('/masuk', [BackofficeAuthController::class, 'store'])->name('login.store');

    Route::middleware(['auth', 'backoffice'])->group(function () {
        Route::post('/keluar', [BackofficeAuthController::class, 'destroy'])->name('logout');
        Route::get('/', [BackofficeDashboardController::class, 'index'])->name('dashboard');
        Route::get('/affiliate/kader', [BackofficeAffiliateKaderController::class, 'index'])->name('affiliate.kaders');
        Route::post('/affiliate/kader', [BackofficeAffiliateKaderController::class, 'store'])->name('affiliate.kaders.store');
        Route::post('/affiliate/kader/{user}/toggle', [BackofficeAffiliateKaderController::class, 'toggle'])->name('affiliate.kaders.toggle');
        Route::get('/affiliate/komisi', [BackofficeAffiliateCommissionController::class, 'settings'])->name('affiliate.settings');
        Route::post('/affiliate/komisi', [BackofficeAffiliateCommissionController::class, 'updateSettings'])->name('affiliate.settings.update');
        Route::get('/affiliate/pembayaran', [BackofficeAffiliateCommissionController::class, 'index'])->name('affiliate.commissions');
        Route::post('/affiliate/pembayaran/{commission}/bayar', [BackofficeAffiliateCommissionController::class, 'markPaid'])->name('affiliate.commissions.pay');
    });
});
