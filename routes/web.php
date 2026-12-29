<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DisputeController as AdminDisputeController;
use App\Http\Controllers\Admin\MatchingWeightsController;
use App\Http\Controllers\Admin\ModerationLogController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PayoutRequestController as AdminPayoutRequestController;
use App\Http\Controllers\Admin\PromoCodeController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\ServiceCategoryController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\VerificationController as AdminVerificationController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CertificationController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\Customer\BookingController;
use App\Http\Controllers\Customer\DashboardController as CustomerDashboardController;
use App\Http\Controllers\Customer\InstantBookingController;
use App\Http\Controllers\Customer\QuotationController as CustomerQuotationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DisputeController;
use App\Http\Controllers\DisputeEvidenceController;
use App\Http\Controllers\JobStatusController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationPreferenceController;
use App\Http\Controllers\PaymentCallbackController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PortfolioItemController;
use App\Http\Controllers\PromoRedemptionController;
use App\Http\Controllers\Provider\AvailabilityController;
use App\Http\Controllers\Provider\BookingController as ProviderBookingController;
use App\Http\Controllers\Provider\DashboardController as ProviderDashboardController;
use App\Http\Controllers\Provider\DayOffController;
use App\Http\Controllers\Provider\InstantJobController;
use App\Http\Controllers\Provider\JobBoardController;
use App\Http\Controllers\Provider\OnlineStatusController;
use App\Http\Controllers\Provider\PaymentController as ProviderPaymentController;
use App\Http\Controllers\Provider\QuotationController as ProviderQuotationController;
use App\Http\Controllers\Provider\ScheduleController;
use App\Http\Controllers\Provider\VerificationController as ProviderVerificationController;
use App\Http\Controllers\ProviderComparisonController;
use App\Http\Controllers\ProviderDiscoveryController;
use App\Http\Controllers\ProviderEarningsController;
use App\Http\Controllers\ProviderProfileController;
use App\Http\Controllers\ProviderServiceController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ServiceAreaController;
use App\Http\Controllers\ServiceRequestController;
use App\Http\Controllers\VerificationDocumentController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| Public pages: F1 catalog
|--------------------------------------------------------------------------
*/

Route::get('/', [CatalogController::class, 'index'])->name('home');
Route::get('/services', [CatalogController::class, 'search'])->name('catalog.search');
Route::get('/categories/{category:slug}', [CatalogController::class, 'category'])->name('catalog.category');
// F2: Location-based provider discovery (list and map)
Route::get('/providers', [ProviderDiscoveryController::class, 'index'])->name('providers.index');
// F13: Public provider profile
// F3: compare 2–4 providers side by side (before /providers/{providerProfile})
Route::get('/providers/compare', [ProviderComparisonController::class, 'show'])->name('providers.compare');
Route::get('/providers/{providerProfile}', [ProviderProfileController::class, 'show'])
    ->name('providers.show');

/*
|--------------------------------------------------------------------------
| Guests: register, log in, reset password (supporting work)
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);

    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.store');
});

/*
|--------------------------------------------------------------------------
| Logged in, before email verification
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')->name('verification.send');
});

/*
|--------------------------------------------------------------------------
| Logged in, active and verified
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'active', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/account', [AccountController::class, 'edit'])->name('account.edit');
    Route::put('/account', [AccountController::class, 'update'])->name('account.update');
    Route::put('/account/password', [AccountController::class, 'updatePassword'])->name('account.password');
    Route::post('/account/deactivate', [AccountController::class, 'deactivate'])->name('account.deactivate');

    // Customers: dashboard and F4 service requests
    Route::middleware('role:customer')->group(function () {
        Route::get('/customer/dashboard', CustomerDashboardController::class)->name('customer.dashboard');

        Route::resource('requests', ServiceRequestController::class)
            ->except('destroy')
            ->parameters(['requests' => 'serviceRequest']);
        Route::post('/requests/{serviceRequest}/cancel', [ServiceRequestController::class, 'cancel'])->name('requests.cancel');

        // F5: Customer reviews, accepts or rejects quotations
        Route::post('/requests/{serviceRequest}/quotes/{quotation}/accept', [CustomerQuotationController::class, 'accept'])->name('requests.quotes.accept');
        Route::post('/requests/{serviceRequest}/quotes/{quotation}/reject', [CustomerQuotationController::class, 'reject'])->name('requests.quotes.reject');

        // F7: Appointment scheduling, rescheduling and cancellation
        Route::get('/providers/{providerProfile}/book', [BookingController::class, 'create'])->name('bookings.create');
        Route::post('/providers/{providerProfile}/book', [BookingController::class, 'store'])->name('bookings.store');
        Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');
        Route::get('/bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
        Route::get('/bookings/{booking}/reschedule', [BookingController::class, 'edit'])->name('bookings.edit');
        Route::patch('/bookings/{booking}/reschedule', [BookingController::class, 'update'])->name('bookings.update');
        Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
        Route::get('/bookings/{booking}/book-again', [BookingController::class, 'again'])->name('bookings.again');

        // F15: the customer confirms the job is done
        Route::post('/bookings/{booking}/confirm', [JobStatusController::class, 'confirm'])->name('bookings.confirm');

        // F9: apply a promo code before paying
        Route::post('/bookings/{booking}/promo-code', [PromoRedemptionController::class, 'store'])->name('bookings.promo.store');

        // F10: review a completed, paid booking
        Route::post('/bookings/{booking}/reviews', [ReviewController::class, 'store'])->name('bookings.reviews.store');

        // F6: Instant service booking
        Route::get('/instant', [InstantBookingController::class, 'create'])->name('instant.create');
        Route::post('/instant', [InstantBookingController::class, 'store'])->name('instant.store');
        Route::get('/instant/{serviceRequest}', [InstantBookingController::class, 'show'])->name('instant.show');
        Route::post('/instant/{serviceRequest}/cancel', [InstantBookingController::class, 'cancel'])->name('instant.cancel');

        // F8: Online payments and receipts
        Route::post('/bookings/{booking}/pay', [PaymentController::class, 'store'])->name('payments.store');
        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('/payments/{payment}/test-gateway', [PaymentController::class, 'testGateway'])->name('payments.gateway.test');
    });

    // Providers: F13, F14 and F17 add their pages here
    Route::middleware('role:provider')->prefix('provider')->name('provider.')->group(function () {
        Route::get('/dashboard', ProviderDashboardController::class)->name('dashboard');

        // F14: Availability & Schedule Management
        Route::get('/schedule', [ScheduleController::class, 'week'])->name('schedule.week');
        Route::get('/availability', [AvailabilityController::class, 'edit'])->name('availability.edit');
        Route::put('/availability', [AvailabilityController::class, 'update'])->name('availability.update');
        Route::patch('/online-status', [OnlineStatusController::class, 'toggle'])->name('online-status.toggle');
        Route::get('/days-off', [DayOffController::class, 'index'])->name('days-off.index');
        Route::post('/days-off', [DayOffController::class, 'store'])->name('days-off.store');
        Route::delete('/days-off/{dayOff}', [DayOffController::class, 'destroy'])->name('days-off.destroy');

        // F7: bookings customers made in this provider's slots
        Route::get('/bookings', [ProviderBookingController::class, 'index'])->name('bookings.index');
        Route::post('/bookings/{booking}/cancel', [ProviderBookingController::class, 'cancel'])->name('bookings.cancel');
        Route::post('/bookings/{booking}/complete', [ProviderBookingController::class, 'complete'])->name('bookings.complete');

        // F15: one job, its timeline and the next status step
        Route::get('/bookings/{booking}', [JobStatusController::class, 'show'])->name('bookings.show');
        Route::patch('/bookings/{booking}/status', [JobStatusController::class, 'update'])->name('bookings.status');

        // F10: reply once to a review
        Route::post('/reviews/{review}/reply', [ReviewController::class, 'reply'])->name('reviews.reply');

        // F16: Earnings and payout requests
        Route::get('/earnings', [ProviderEarningsController::class, 'index'])
            ->name('earnings.index');

        Route::post('/payout-requests', [ProviderEarningsController::class, 'store'])
            ->name('payout-requests.store');

        // F6: Instant jobs offered to this provider
        Route::get('/instant', [InstantJobController::class, 'index'])->name('instant.index');
        Route::post('/instant/{dispatchOffer}/accept', [InstantJobController::class, 'accept'])->name('instant.accept');
        Route::post('/instant/{dispatchOffer}/decline', [InstantJobController::class, 'decline'])->name('instant.decline');

        // F8: Payments received and cash confirmation
        Route::get('/payments', [ProviderPaymentController::class, 'index'])->name('payments.index');
        Route::post('/payments/{payment}/confirm-cash', [ProviderPaymentController::class, 'confirmCash'])->name('payments.confirm-cash');

        // F13: Professional Profile & Portfolio
        Route::get('/profile', [ProviderProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [ProviderProfileController::class, 'update'])->name('profile.update');

        Route::put('/profile/services', [ProviderServiceController::class, 'update'])->name('services.update');

        Route::put('/profile/area', [ServiceAreaController::class, 'update'])->name('area.update');

        Route::post('/certifications', [CertificationController::class, 'store'])->name('certifications.store');
        Route::get('/certifications/{certification}/edit', [CertificationController::class, 'edit'])->name('certifications.edit');
        Route::get('/certifications/{certification}/file', [CertificationController::class, 'download'])->name('certifications.file');
        Route::put('/certifications/{certification}', [CertificationController::class, 'update'])->name('certifications.update');
        Route::delete('/certifications/{certification}', [CertificationController::class, 'destroy'])->name('certifications.destroy');

        Route::post('/portfolio', [PortfolioItemController::class, 'store'])->name('portfolio.store');
        Route::delete('/portfolio/{portfolioItem}', [PortfolioItemController::class, 'destroy'])->name('portfolio.destroy');

        // F5: Job board & provider quotations
        Route::get('/jobs', [JobBoardController::class, 'index'])->name('jobs.index');
        Route::get('/jobs/{serviceRequest}', [JobBoardController::class, 'show'])->name('jobs.show');
        Route::get('/quotations', [ProviderQuotationController::class, 'index'])->name('quotations.index');
        Route::patch('/quotations/{quotation}/withdraw', [ProviderQuotationController::class, 'withdraw'])->name('quotations.withdraw');

        Route::middleware('verified.provider')->group(function () {
            Route::get('/jobs/{serviceRequest}/quote', [ProviderQuotationController::class, 'create'])->name('quotations.create');
            Route::post('/jobs/{serviceRequest}/quote', [ProviderQuotationController::class, 'store'])->name('quotations.store');
            Route::get('/quotations/{quotation}/edit', [ProviderQuotationController::class, 'edit'])->name('quotations.edit');
            Route::put('/quotations/{quotation}', [ProviderQuotationController::class, 'update'])->name('quotations.update');
        });

        // F17: Provider verification (NID upload)
        Route::get('/verification', [ProviderVerificationController::class, 'show'])->name('verification.show');
        Route::post('/verification', [ProviderVerificationController::class, 'store'])->name('verification.store');
    });

    // Admins: dashboard and F1 catalog management
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', AdminDashboardController::class)->name('dashboard');
        Route::resource('categories', ServiceCategoryController::class)->except('show');
        Route::resource('services', ServiceController::class)->except('show');

        // F17: Verification queue
        Route::get('/verifications', [AdminVerificationController::class, 'index'])->name('verifications.index');
        Route::get('/verifications/{verificationRequest}', [AdminVerificationController::class, 'show'])->name('verifications.show');
        Route::post('/verifications/{verificationRequest}/approve', [AdminVerificationController::class, 'approve'])->name('verifications.approve');
        Route::post('/verifications/{verificationRequest}/reject', [AdminVerificationController::class, 'reject'])->name('verifications.reject');

        // F8: Payments, commission and refunds
        Route::get('/payments', [AdminPaymentController::class, 'index'])->name('payments.index');
        Route::post('/payments/{payment}/refund', [AdminPaymentController::class, 'refund'])->name('payments.refund');

        // F16: Admin payout management
        Route::get('/payout-requests', [AdminPayoutRequestController::class, 'index'])
            ->name('payout-requests.index');

        Route::post('/payout-requests/{payoutRequest}/approve', [AdminPayoutRequestController::class, 'approve'])
            ->name('payout-requests.approve');

        Route::post('/payout-requests/{payoutRequest}/reject', [AdminPayoutRequestController::class, 'reject'])
            ->name('payout-requests.reject');

        Route::post('/payout-requests/{payoutRequest}/mark-paid', [AdminPayoutRequestController::class, 'markPaid'])
            ->name('payout-requests.mark-paid');

        // F9: Promo codes
        Route::resource('promos', PromoCodeController::class)->except('show', 'destroy')->parameters(['promos' => 'promoCode']);
        Route::patch('/promos/{promoCode}/toggle', [PromoCodeController::class, 'toggle'])->name('promos.toggle');

        // F10: reported and hidden reviews
        Route::get('/reviews', [AdminReviewController::class, 'index'])->name('reviews.index');
        Route::post('/reviews/{review}/moderate', [AdminReviewController::class, 'moderate'])->name('reviews.moderate');

        // F20: Admin analytics and user moderation
        Route::get('/analytics', AnalyticsController::class)->name('analytics');
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
        Route::post('/users/{user}/moderate', [AdminUserController::class, 'moderate'])->name('users.moderate');
        Route::get('/moderation', ModerationLogController::class)->name('moderation.index');

        // F18: Smart Matching & Dispatch Engine weights & score inspector
        Route::get('/matching', [MatchingWeightsController::class, 'edit'])->name('matching.edit');
        Route::put('/matching', [MatchingWeightsController::class, 'update'])->name('matching.update');
        Route::post('/matching/reset', [MatchingWeightsController::class, 'reset'])->name('matching.reset');

        // F19: Admin dispute review & resolution
        Route::get('/disputes', [AdminDisputeController::class, 'index'])->name('disputes.index');
        Route::get('/disputes/{dispute}', [AdminDisputeController::class, 'show'])->name('disputes.show');
        Route::post('/disputes/{dispute}/review', [AdminDisputeController::class, 'startReview'])->name('disputes.review');
        Route::post('/disputes/{dispute}/resolve', [AdminDisputeController::class, 'resolve'])->name('disputes.resolve');

    });

    // F19: Customer & provider dispute submission, tracking and private evidence
    Route::get('/disputes', [DisputeController::class, 'index'])->name('disputes.index');
    Route::get('/bookings/{booking}/disputes/create', [DisputeController::class, 'create'])->name('bookings.disputes.create');
    Route::post('/bookings/{booking}/disputes', [DisputeController::class, 'store'])->name('bookings.disputes.store');
    Route::get('/disputes/{dispute}', [DisputeController::class, 'show'])->name('disputes.show');
    Route::post('/disputes/{dispute}/evidence', [DisputeController::class, 'storeEvidence'])->name('disputes.evidence.store');
    Route::get('/disputes/{dispute}/evidence/{evidence}', [DisputeEvidenceController::class, 'show'])->name('disputes.evidence.show');

    // F10: report a review to the admins
    Route::post('/reviews/{review}/report', [ReviewController::class, 'report'])->name('reviews.report');

    // F17: NID files, for the admin and the provider who uploaded them
    Route::get('/verification-documents/{verificationRequest}/{document}', [VerificationDocumentController::class, 'show'])
        ->name('verification-documents.show');

    // F8: a payment's page and PDF receipt, for its customer, its provider and admins
    Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
    Route::get('/payments/{payment}/receipt', [PaymentController::class, 'receipt'])->name('payments.receipt');
});

// ---------- F12: In-App Messaging ----------
// Same rules as the rest of the app: logged in, active and email verified.
Route::middleware(['auth', 'active', 'verified'])->group(function () {
    // Inbox and one chat
    Route::get('/messages', [ConversationController::class, 'index'])->name('conversations.index');
    Route::get('/messages/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');

    // Start a chat about a request (a provider, or the customer who owns the request)
    Route::post('/requests/{serviceRequest}/conversations', [ConversationController::class, 'store'])
        ->name('conversations.store');

    // Send a message (at most 30 per minute), check for new messages, open an attachment
    Route::post('/messages/{conversation}', [MessageController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('messages.store');
    Route::get('/messages/{conversation}/poll', [MessageController::class, 'poll'])->name('messages.poll');
    Route::get('/messages/{message}/attachment', [MessageController::class, 'attachment'])->name('messages.attachment');
    // F11: Real-Time Notification Center

    Route::get('/notifications', [NotificationController::class, 'index'])
        ->name('notifications.index');

    Route::get('/notifications/latest', [NotificationController::class, 'latest'])
        ->name('notifications.latest');

    Route::get('/notifications/{notification}/open', [NotificationController::class, 'open'])
        ->name('notifications.open');

    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->name('notifications.read');

    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])
        ->name('notifications.read-all');

    Route::get('/notification-preferences', [NotificationPreferenceController::class, 'edit'])
        ->name('notification-preferences.edit');

    Route::put('/notification-preferences', [NotificationPreferenceController::class, 'update'])
        ->name('notification-preferences.update');
});

// ---------- F8: Payment gateway callbacks ----------
// The gateway posts these from its own site, so they run without the session
// (a new session here would log the customer out) and without the CSRF check.
// PaymentCallbackController only trusts a payment the gateway confirms.
Route::withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])->group(function () {
    Route::post('/payments/gateway/{outcome}', PaymentCallbackController::class)
        ->whereIn('outcome', ['success', 'fail', 'cancel'])
        ->name('payments.callback');
    Route::post('/payments/gateway-ipn', [PaymentCallbackController::class, 'ipn'])->name('payments.ipn');
});
