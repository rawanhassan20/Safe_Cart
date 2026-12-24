<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DisputeController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SellerVerificationController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

// ---- Public pages ----
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/about', [HomeController::class, 'about'])->name('about');
Route::get('/how-it-works', [HomeController::class, 'howItWorks'])->name('howItWorks');
Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog.index');

// ---- Authentication ----
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// ---- Shared transaction link (seller shares this with the buyer) ----
Route::get('/t/{token}', [TransactionController::class, 'showByToken'])->name('transactions.byToken');

// ---- Protected pages ----
Route::middleware('auth')->group(function () {

    // Dashboards
    Route::get('/buyer/dashboard', [DashboardController::class, 'buyer'])->middleware('role:buyer')->name('buyer.dashboard');
    Route::get('/seller/dashboard', [DashboardController::class, 'seller'])->middleware('role:seller')->name('seller.dashboard');

    // Seller verification (status/submission page; seller only)
    Route::middleware('role:seller')->group(function () {
        Route::get('/seller/verification', [SellerVerificationController::class, 'index'])->name('seller.verification');
        Route::post('/seller/verification', [SellerVerificationController::class, 'store'])->name('seller.verification.store');
        Route::post('/seller/verification/documents', [SellerVerificationController::class, 'uploadDocument'])->name('seller.verification.documents.store');
    });

    // Products (seller only; publishing/editing also requires a verified seller profile)
    Route::middleware('role:seller')->group(function () {
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/create', [ProductController::class, 'create'])->middleware('verified_seller')->name('products.create');
        Route::post('/products', [ProductController::class, 'store'])->middleware('verified_seller')->name('products.store');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->middleware('verified_seller')->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->middleware('verified_seller')->name('products.update');
        Route::patch('/products/{product}', [ProductController::class, 'update'])->middleware('verified_seller')->name('products.update');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
    });

    // Transactions
    Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::get('/transactions/create', [TransactionController::class, 'create'])->middleware(['role:seller', 'verified_seller'])->name('transactions.create');
    Route::get('/transactions/external/create', [TransactionController::class, 'createExternal'])->middleware('role:buyer')->name('transactions.external.create');
    Route::post('/transactions/external', [TransactionController::class, 'storeExternal'])->middleware('role:buyer')->name('transactions.external.store');
    Route::post('/transactions', [TransactionController::class, 'store'])->middleware(['role:seller', 'verified_seller'])->name('transactions.store');
    Route::post('/sample-products/{product}/buy', [TransactionController::class, 'buySample'])->middleware('role:buyer')->name('transactions.buySample');
    Route::get('/transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');

    // Agreement (buyer only)
    Route::post('/transactions/{transaction}/accept', [TransactionController::class, 'accept'])->middleware('role:buyer')->name('transactions.accept');
    Route::post('/transactions/{transaction}/reject', [TransactionController::class, 'reject'])->middleware('role:buyer')->name('transactions.reject');

    // Delivery (seller updates, buyer confirms with OTP)
    Route::post('/transactions/{transaction}/delivery', [TransactionController::class, 'updateDelivery'])->middleware('role:seller')->name('transactions.updateDelivery');
    Route::post('/transactions/{transaction}/request-otp', [TransactionController::class, 'requestOtp'])->middleware('role:buyer')->name('transactions.requestOtp');
    Route::post('/transactions/{transaction}/confirm', [TransactionController::class, 'confirmDelivery'])->middleware('role:buyer')->name('transactions.confirmDelivery');

    // Safe Cart local checkout (buyer only)
    Route::get('/transactions/{transaction}/pay', [PaymentController::class, 'show'])->middleware('role:buyer')->name('payments.show');
    Route::post('/transactions/{transaction}/pay', [PaymentController::class, 'process'])->middleware('role:buyer')->name('payments.process');

    // Disputes (buyer / seller respond, admin resolves)
    Route::get('/disputes', [DisputeController::class, 'index'])->name('disputes.index');
    Route::get('/transactions/{transaction}/disputes/create', [DisputeController::class, 'create'])->name('disputes.create');
    Route::post('/transactions/{transaction}/disputes', [DisputeController::class, 'store'])->name('disputes.store');
    Route::get('/disputes/{dispute}', [DisputeController::class, 'show'])->name('disputes.show');
    Route::post('/disputes/{dispute}/respond', [DisputeController::class, 'respond'])->name('disputes.respond');
    Route::post('/disputes/{dispute}/evidence', [DisputeController::class, 'uploadEvidence'])->name('disputes.evidence');
    Route::post('/disputes/{dispute}/resolve', [DisputeController::class, 'resolve'])->middleware('role:admin')->name('disputes.resolve');

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])->name('notifications.markAllRead');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.markRead');

    // Profile (per-role view; role is never editable here)
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');

    // Admin area
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/users', [AdminController::class, 'users'])->name('users');
        Route::patch('/users/{user}/role', [AdminController::class, 'updateUserRole'])->name('users.role');
        Route::get('/transactions', [AdminController::class, 'transactions'])->name('transactions');
        Route::get('/verifications', [AdminController::class, 'verifications'])->name('verifications');
        Route::get('/verifications/{verification}', [AdminController::class, 'verificationShow'])->name('verifications.show');
        Route::get('/verifications/{verification}/documents/{document}', [AdminController::class, 'verificationDocument'])->name('verifications.document');
        Route::post('/verifications/{verification}/review', [AdminController::class, 'review'])->name('verifications.review');
    });
});
