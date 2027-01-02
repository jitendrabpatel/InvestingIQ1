<?php

use App\Http\Controllers\AdminComplianceController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminPaymentController;
use App\Http\Controllers\AdminSettingsController;
use App\Http\Controllers\AdminSupportController;
use App\Http\Controllers\AdminSystemController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AngelDownloadController;
use App\Http\Controllers\AngelHistoryController;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\ArchiveController;
use App\Http\Controllers\ArchiveImportController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrokerConnectionController;
use App\Http\Controllers\ClientOnboardingController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataExportController;
use App\Http\Controllers\DataImportController;
use App\Http\Controllers\DateMatrixController;
use App\Http\Controllers\DemergerController;
use App\Http\Controllers\DisplaySettingsController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\FeatureAccessController;
use App\Http\Controllers\FundFlowSignalController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstrumentSuggestionController;
use App\Http\Controllers\InvestmentScannerController;
use App\Http\Controllers\MomentumController;
use App\Http\Controllers\MutualFundController;
use App\Http\Controllers\MutualFundSyncController;
use App\Http\Controllers\OtpLoginController;
use App\Http\Controllers\PasswordChangeController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PhoneVerificationController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\PortfolioInsightController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\ReEmergenceController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\ResearchReportController;
use App\Http\Controllers\RiskCalculatorController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SimulationLabController;
use App\Http\Controllers\StockChartController;
use App\Http\Controllers\TermsController;
use App\Http\Controllers\TradeJournalController;
use App\Http\Controllers\TradingEngineController;
use App\Http\Controllers\VolumeGainersController;
use App\Http\Controllers\WatchlistController;
use Illuminate\Support\Facades\Route;

Route::get('/api/instrument-suggestions', [InstrumentSuggestionController::class, 'index'])
    ->middleware('throttle:60,1')
    ->name('api.instrument-suggestions');

// Public Risk Calculator
Route::get('/risk-calculator', [RiskCalculatorController::class, 'index'])->middleware('feature:risk_calculator')->name('risk-calculator.index');

// User Authentication Routes
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Sign-up (email + SMS codes), one-time-code sign-in, Google and password reset.
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegistrationController::class, 'show'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:8,1')->name('register.post');
    Route::get('/register/verify', [RegistrationController::class, 'verifyForm'])->name('register.verify');
    Route::post('/register/verify', [RegistrationController::class, 'verify'])->middleware('throttle:10,1')->name('register.verify.post');
    Route::post('/register/resend', [RegistrationController::class, 'resend'])->middleware('throttle:6,1')->name('register.resend');

    Route::post('/login/code', [OtpLoginController::class, 'send'])->middleware('throttle:6,1')->name('login.code.send');
    Route::get('/login/code', [OtpLoginController::class, 'form'])->name('login.code');
    Route::post('/login/code/verify', [OtpLoginController::class, 'verify'])->middleware('throttle:10,1')->name('login.code.verify');
    Route::post('/login/code/cancel', [OtpLoginController::class, 'cancel'])->name('login.code.cancel');

    Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->middleware('throttle:20,1')->name('auth.google');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->middleware('throttle:20,1')->name('auth.google.callback');

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:8,1')->name('password.update');
});

// Confirm the signed-in user's email with a code (starts the free trial for password sign-ups).
Route::middleware('auth')->prefix('account/email')->name('email.')->group(function () {
    Route::get('/', [EmailVerificationController::class, 'show'])->name('verify');
    Route::post('/send', [EmailVerificationController::class, 'send'])->middleware('throttle:5,1')->name('send');
    Route::post('/confirm', [EmailVerificationController::class, 'confirm'])->middleware('throttle:10,1')->name('confirm');
});

Route::middleware('auth')->prefix('account/phone')->name('phone.')->group(function () {
    Route::get('/', [PhoneVerificationController::class, 'show'])->name('verify');
    Route::post('/send', [PhoneVerificationController::class, 'send'])->middleware('throttle:5,1')->name('send');
    Route::post('/confirm', [PhoneVerificationController::class, 'confirm'])->middleware('throttle:10,1')->name('confirm');
});

// User Profile & Subscription Management (Authenticated)
Route::middleware('auth')->group(function () {
    Route::get('/profile', [AuthController::class, 'profile'])->name('profile');
    Route::get('/account/referral', [ReferralController::class, 'status'])->name('referral.status');
    Route::post('/account/referral', [ReferralController::class, 'submit'])->middleware('throttle:8,1')->name('referral.submit');
    Route::get('/stocks/demergers', DemergerController::class)->middleware('throttle:20,1')->name('demergers.index');

    foreach (['watchlists', 'portfolio'] as $module) {
        Route::prefix($module)->name($module.'.')->middleware(['feature:'.$module, 'feature:portfolio_insights'])->group(function () {
            Route::get('/scanner', [InvestmentScannerController::class, 'index'])->name('scanner');
            Route::post('/scanner/{selection}', [InvestmentScannerController::class, 'scan'])->whereNumber('selection')->middleware('throttle:6,1')->name('scanner.run');
            Route::get('/scanner/{selection}/status', [InvestmentScannerController::class, 'status'])->whereNumber('selection')->name('scanner.status');
        });
    }
    Route::get('/profile/switch-tier', [AuthController::class, 'switchTierDev'])->name('profile.switch-tier');
    Route::get('/settings/display', [DisplaySettingsController::class, 'edit'])->name('settings.display');
    Route::put('/settings/display', [DisplaySettingsController::class, 'update'])->name('settings.display.update');
    Route::post('/settings/display/theme', [DisplaySettingsController::class, 'theme'])->middleware('throttle:30,1')->name('settings.display.theme');

    Route::get('/mutual-funds', [MutualFundController::class, 'index'])->middleware('feature:mutual_funds')->name('mutual-funds.index');
    Route::get('/mutual-funds/signals', [FundFlowSignalController::class, 'index'])->middleware('feature:fund_flow_signals')->name('mutual-funds.signals');
    Route::get('/mutual-funds/signals/schemes', [FundFlowSignalController::class, 'schemes'])->middleware(['feature:fund_flow_signals', 'throttle:120,1'])->name('mutual-funds.signals.schemes');
    Route::get('/mutual-funds/signals/history', [FundFlowSignalController::class, 'schemeHistory'])->middleware(['feature:fund_flow_signals_advanced', 'throttle:120,1'])->name('mutual-funds.signals.history');
    Route::get('/mutual-funds/signals/sector', [FundFlowSignalController::class, 'sectorStocks'])->middleware(['feature:fund_flow_signals_advanced', 'throttle:120,1'])->name('mutual-funds.signals.sector');
    Route::get('/mutual-funds/stock-activity', [MutualFundController::class, 'stockActivity'])->middleware(['feature:mutual_funds', 'throttle:120,1'])->name('mutual-funds.stock-activity');

    Route::prefix('portfolio')->name('portfolio.')->middleware('feature:portfolio')->group(function () {
        Route::get('/', [PortfolioController::class, 'index'])->name('index');
        Route::post('/', [PortfolioController::class, 'store'])->name('store');
        Route::delete('/{portfolio}', [PortfolioController::class, 'destroy'])->name('destroy');
        Route::post('/{portfolio}/transactions', [PortfolioController::class, 'storeTransaction'])->name('transactions.store');
        Route::delete('/{portfolio}/transactions/{transaction}', [PortfolioController::class, 'destroyTransaction'])->name('transactions.destroy');
        Route::post('/{portfolio}/prices', [PortfolioController::class, 'storePrice'])->name('prices.store');
        Route::post('/{portfolio}/price-imports', [PortfolioController::class, 'importPrices'])->name('prices.imports.store');
        Route::post('/{portfolio}/imports', [PortfolioController::class, 'import'])->name('imports.store');
    });

    // 360 portfolio analyser: trend, fund-house activity, large deals and news sentiment per stock.
    Route::middleware('feature:portfolio_insights')->group(function () {
        Route::post('/portfolio/{portfolio}/insights/refresh', [PortfolioInsightController::class, 'refresh'])->middleware('throttle:6,1')->name('insights.refresh');
        Route::get('/portfolio/{portfolio}/insights/status', [PortfolioInsightController::class, 'status'])->name('insights.status');
        Route::get('/insights/daily-status', [PortfolioInsightController::class, 'dailyStatus'])->name('insights.daily.status');
        Route::get('/stocks/{stock:symbol}/chart', StockChartController::class)->middleware('throttle:120,1')->name('stocks.chart');
        Route::get('/stocks/{stock:symbol}/insights', [PortfolioInsightController::class, 'show'])->name('insights.stock');
        Route::post('/stocks/{stock:symbol}/insights/scan', [PortfolioInsightController::class, 'scanStock'])->middleware('throttle:10,1')->name('insights.stock.scan');
        Route::post('/stocks/{stock:symbol}/track', [PortfolioInsightController::class, 'track'])->middleware('throttle:30,1')->name('insights.stock.track');
        Route::post('/stocks/{stock:symbol}/insights/refresh', [PortfolioInsightController::class, 'refreshStock'])->middleware('throttle:10,1')->name('insights.stock.refresh');
    });

    // Company analysis reports: a monthly allowance per plan (config/plans.php); ratings and targets follow config/compliance.php.
    Route::middleware(['feature:research_reports', 'research.client'])->group(function () {
        Route::get('/stocks/{stock:symbol}/research', [ResearchReportController::class, 'show'])->name('research.show');
        Route::post('/stocks/{stock:symbol}/research/open', [ResearchReportController::class, 'open'])->middleware('throttle:20,1')->name('research.open');
        Route::post('/stocks/{stock:symbol}/research', [ResearchReportController::class, 'generate'])->middleware('throttle:6,1')->name('research.generate');
        Route::get('/stocks/{stock:symbol}/research/download', [ResearchReportController::class, 'download'])->middleware('throttle:20,1')->name('research.download');
        Route::get('/stocks/{stock:symbol}/research/status', [ResearchReportController::class, 'status'])->middleware('throttle:60,1')->name('research.status');
    });

    // Broker portfolio sync: the user logs in on the broker's own site (OAuth); no passwords pass through us.
    Route::prefix('brokers')->name('brokers.')->middleware('feature:broker_sync')->group(function () {
        Route::get('/', [BrokerConnectionController::class, 'index'])->name('index');
        Route::get('/{provider}/start', [BrokerConnectionController::class, 'start'])->name('start');
        Route::post('/{provider}/authorize', [BrokerConnectionController::class, 'authorizeLogin'])->middleware('throttle:10,1')->name('authorize');
        Route::get('/{connection}/review', [BrokerConnectionController::class, 'review'])->name('review');
        Route::get('/{provider}/connect', [BrokerConnectionController::class, 'connect'])->middleware('throttle:10,1')->name('connect');
        Route::post('/{provider}/direct', [BrokerConnectionController::class, 'connectDirect'])->middleware('throttle:6,1')->name('direct');
        Route::get('/{provider}/callback', [BrokerConnectionController::class, 'callback'])->middleware('throttle:10,1')->name('callback');
        Route::post('/{connection}/sync', [BrokerConnectionController::class, 'sync'])->middleware('throttle:6,1')->name('sync');
        Route::delete('/{connection}', [BrokerConnectionController::class, 'destroy'])->name('destroy');
    });

    Route::get('/password/change', [PasswordChangeController::class, 'edit'])->name('password.change');
    Route::put('/password/change', [PasswordChangeController::class, 'update'])->middleware('throttle:10,1')->name('password.change.update');

    Route::prefix('watchlists')->name('watchlists.')->middleware('feature:watchlists')->group(function () {
        Route::get('/', [WatchlistController::class, 'index'])->name('index');
        Route::post('/', [WatchlistController::class, 'store'])->name('store');
        Route::delete('/{watchlist}', [WatchlistController::class, 'destroy'])->name('destroy');
        Route::post('/{watchlist}/stocks', [WatchlistController::class, 'addStock'])->name('stocks.store');
        Route::get('/{watchlist}/stocks/{stock}/funds', [WatchlistController::class, 'funds'])->name('stocks.funds');
        Route::delete('/{watchlist}/stocks/{stock}', [WatchlistController::class, 'removeStock'])->name('stocks.destroy');
    });
});

// No session cookies. This endpoint accepts only the dedicated scheduler bearer token.
Route::post('/api/angel-history/tick', [AngelDownloadController::class, 'external'])
    ->withoutMiddleware('web')->middleware('throttle:12,1,angel-external')->name('angel.external');

// Admin Subscription Analytics & User Management Panel (Admin Only)
Route::middleware(['auth', 'check.tier:admin'])->prefix('admin')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('admin.dashboard');
    Route::get('/subscriptions', [AdminController::class, 'index'])->name('admin.subscriptions');
    Route::get('/referrals', [ReferralController::class, 'index'])->name('admin.referrals.index');
    Route::put('/referrals/mode', [ReferralController::class, 'mode'])->name('admin.referrals.mode');
    Route::post('/referrals/{user}/review', [ReferralController::class, 'review'])->name('admin.referrals.review');
    Route::post('/users/{user}/update-tier', [AdminController::class, 'updateUserTier'])->name('admin.users.update-tier');
    Route::get('/export-transactions', [AdminController::class, 'exportTransactionsCsv'])->name('admin.export-transactions');

    Route::get('/payments', [AdminPaymentController::class, 'index'])->name('admin.payments.index');
    Route::put('/payments/settings', [AdminPaymentController::class, 'updateSettings'])->name('admin.payments.settings');
    Route::post('/payments/test', [AdminPaymentController::class, 'testConnection'])->middleware('throttle:6,1')->name('admin.payments.test');
    Route::get('/compliance', [AdminComplianceController::class, 'index'])->name('admin.compliance.index');
    Route::put('/compliance/holdings', [AdminComplianceController::class, 'updateHoldings'])->name('admin.compliance.holdings');
    Route::get('/compliance/log.csv', [AdminComplianceController::class, 'exportLog'])->name('admin.compliance.export');
    Route::get('/system', [AdminSystemController::class, 'index'])->name('admin.system.index');
    Route::get('/system/diagnostics/download', [AdminSystemController::class, 'downloadDiagnostics'])
        ->middleware('throttle:6,1')->name('admin.system.diagnostics.download');
    Route::post('/system/warm-mutual-funds', [AdminSystemController::class, 'warmMutualFunds'])->middleware('throttle:6,1')->name('admin.system.warm-mutual-funds');
    Route::post('/imports/angel/manager/{action}', [AngelDownloadController::class, 'control'])
        ->whereIn('action', ['start', 'stop', 'retry'])->middleware('throttle:30,1,angel-manager')->name('admin.angel.manager');
    Route::post('/imports/angel/tick', [AngelDownloadController::class, 'tick'])->middleware('throttle:20,1,angel-tick')->name('admin.angel.tick');
    Route::post('/imports/angel/token/{action}', [AngelDownloadController::class, 'token'])
        ->whereIn('action', ['issue', 'revoke'])->middleware('throttle:6,1,angel-token')->name('admin.angel.token');
    Route::get('/imports/angel/history', [AngelHistoryController::class, 'index'])->name('admin.angel.index');
    Route::get('/imports/angel/progress', [AngelHistoryController::class, 'progress'])->middleware('throttle:60,1,angel-progress')->name('admin.angel.progress');
    Route::get('/imports/angel/export-52wh', [AngelHistoryController::class, 'export52wHighs'])->middleware('throttle:30,1,angel-export')->name('admin.angel.export-52wh');
    Route::post('/imports/angel/sync-ohlcv', [AngelHistoryController::class, 'syncOhlcv'])->middleware('throttle:6,1,angel-sync-ohlcv')->name('admin.angel.sync-ohlcv');
    Route::post('/imports/angel/check', [AngelHistoryController::class, 'check'])->middleware('throttle:3,1,angel-check')->name('admin.angel.check');
    Route::post('/imports/angel/history', [AngelHistoryController::class, 'store'])->middleware('throttle:10,1,angel-start')->name('admin.angel.start');
    Route::post('/imports/angel/{stock}/{action}', [AngelHistoryController::class, 'control'])->whereIn('action', ['pause', 'resume', 'daily', 'manual'])->middleware('throttle:60,1,angel-control')->name('admin.angel.control');
    // Data Imports. Each group has its own throttle counter, so polling cannot use up the upload's allowance.
    Route::get('/imports', [DataImportController::class, 'index'])->name('admin.imports.index');
    Route::get('/imports/export/{dataset}', DataExportController::class)->middleware('throttle:60,1,data-export')->name('admin.imports.export');
    Route::get('/imports/list', [DataImportController::class, 'list'])->middleware('throttle:120,1,data-status')->name('admin.imports.list');
    Route::post('/imports', [DataImportController::class, 'begin'])->middleware('throttle:30,1,data-begin')->name('admin.imports.begin');
    Route::post('/imports/{import}/chunks/{index}', [DataImportController::class, 'uploadChunk'])->whereNumber('index')->middleware('throttle:900,1,data-chunk')->name('admin.imports.chunk');
    Route::get('/imports/{import}/status', [DataImportController::class, 'status'])->middleware('throttle:120,1,data-status')->name('admin.imports.status');
    Route::get('/imports/{import}/errors', [DataImportController::class, 'errors'])->name('admin.imports.errors');
    Route::post('/imports/{import}/{action}', [DataImportController::class, 'control'])->whereIn('action', ['pause', 'resume', 'cancel'])->middleware('throttle:60,1,data-control')->name('admin.imports.control');
    Route::post('/mutual-funds/sync/{run}/retry-failed', [MutualFundSyncController::class, 'retryFailed'])->middleware('throttle:6,1')->name('admin.mutual-funds.sync.retry');
    Route::post('/mutual-funds/sync/{run}/cancel', [MutualFundSyncController::class, 'cancel'])->middleware('throttle:6,1')->name('admin.mutual-funds.sync.cancel');
    Route::post('/mutual-funds/sync', [MutualFundSyncController::class, 'start'])->middleware('throttle:6,1')->name('admin.mutual-funds.sync');
    Route::get('/mutual-funds/sync/status', [MutualFundSyncController::class, 'status'])->middleware('throttle:120,1')->name('admin.mutual-funds.sync.status');
    Route::post('/fund-flows/refresh-ipos', [FundFlowSignalController::class, 'refreshIpos'])->middleware('throttle:6,1')->name('admin.fund-flows.refresh-ipos');
    Route::post('/system/retry-failed-jobs', [AdminSystemController::class, 'retryFailedJobs'])->middleware('throttle:6,1')->name('admin.system.retry-failed-jobs');
    Route::get('/support', [AdminSupportController::class, 'index'])->name('admin.support.index');
    Route::put('/support/settings', [AdminSupportController::class, 'settings'])->name('admin.support.settings');
    Route::get('/support/{ticket}', [AdminSupportController::class, 'show'])->name('admin.support.show');
    Route::put('/support/{ticket}', [AdminSupportController::class, 'update'])->name('admin.support.update');
    Route::get('/settings', [AdminSettingsController::class, 'index'])->name('admin.settings.index');
    Route::post('/settings/import-env', [AdminSettingsController::class, 'importEnv'])->name('admin.settings.import-env');
    Route::post('/settings/test-mail', [AdminSettingsController::class, 'testMail'])->middleware('throttle:5,1')->name('admin.settings.test-mail');
    Route::put('/settings/{group}', [AdminSettingsController::class, 'update'])->name('admin.settings.update');
    Route::get('/create-users', [AdminUserController::class, 'index'])->name('admin.created-users.index');
    Route::post('/create-users', [AdminUserController::class, 'store'])->middleware('throttle:30,1')->name('admin.created-users.store');
    Route::post('/create-users/{user}/reset-password', [AdminUserController::class, 'resetPassword'])->name('admin.created-users.reset');
    Route::delete('/create-users/{user}', [AdminUserController::class, 'destroy'])->name('admin.created-users.destroy');
    Route::get('/features', [FeatureAccessController::class, 'index'])->name('admin.features.index');
    Route::put('/features', [FeatureAccessController::class, 'update'])->name('admin.features.update');
    Route::delete('/features/{feature}', [FeatureAccessController::class, 'reset'])->name('admin.features.reset');
});

// Public home page (plans for visitors; signed-in users are sent to their dashboard)
Route::get('/', [HomeController::class, 'index'])->name('home');

// Site-wide search: every module's data for a stock, sector, fund or page, as the user's plan allows.
Route::get('/search', [SearchController::class, 'index'])->middleware('throttle:60,1')->name('search');

// User guide: a static help page explaining every facility and the terms it uses (pp, streaks, etc.).
Route::view('/help', 'help.index')->name('help.index');

// The terms are public. Only signed-in users can record a decision.
Route::get('/terms', [TermsController::class, 'show'])->name('terms.show');
Route::post('/terms/accept', [TermsController::class, 'accept'])->middleware(['auth', 'throttle:30,1'])->name('terms.accept');
Route::post('/terms/decline', [TermsController::class, 'decline'])->middleware(['auth', 'throttle:30,1'])->name('terms.decline');

// Contact Us: complaints, data errors, suggestions and feedback, followed by reference number.
// Registered (SEBI Research Analyst) mode: client KYC and acceptance of the client terms.
Route::middleware('auth')->group(function () {
    Route::get('/client-onboarding', [ClientOnboardingController::class, 'show'])->name('client-onboarding.show');
    Route::post('/client-onboarding', [ClientOnboardingController::class, 'store'])->middleware('throttle:10,1')->name('client-onboarding.store');
});

Route::get('/contact', [ContactController::class, 'create'])->name('contact.create');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,10')->name('contact.store');
Route::get('/contact/track', [ContactController::class, 'track'])->name('contact.track');
Route::post('/contact/track', [ContactController::class, 'lookup'])->middleware('throttle:10,1')->name('contact.lookup');
Route::get('/contact/requests/{ticket}', [ContactController::class, 'show'])->name('contact.show');
Route::post('/contact/requests/{ticket}/reply', [ContactController::class, 'reply'])->middleware('throttle:10,1')->name('contact.reply');
Route::get('/contact/mine', [ContactController::class, 'mine'])->middleware('auth')->name('contact.mine');

// Pricing & Subscription Landing Page (Public)
Route::get('/pricing', [PricingController::class, 'index'])->name('pricing.index');
Route::get('/pricing/checkout', [PricingController::class, 'checkout'])->name('pricing.checkout');

// Razorpay Standard Checkout: the server creates the order, the browser pays, the server verifies the
// signature and confirms with Razorpay. The webhook (signature-checked, no login) covers closed browsers.
Route::middleware('auth')->group(function () {
    Route::post('/payment/order', [PaymentController::class, 'order'])->middleware('throttle:10,1')->name('payment.order');
    Route::post('/payment/verify', [PaymentController::class, 'verify'])->middleware('throttle:20,1')->name('payment.verify');
    Route::get('/payment/{payment}/receipt', [PaymentController::class, 'receipt'])->name('payment.receipt');
});
Route::post('/payment/webhook', [PaymentController::class, 'webhook'])->middleware('throttle:120,1')->name('payment.webhook');

// Starter Tier Facilities (Starter, Pro, Elite, Admin)
Route::middleware('auth')->group(function () {
    Route::middleware('feature:momentum_dashboard')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/consistent-gainers', MomentumController::class)->name('momentum.gainers');
        Route::get('/dashboard/consistent-losers', MomentumController::class)->name('momentum.losers');
    });

    Route::get('/volume-gainers', [VolumeGainersController::class, 'index'])->middleware('feature:volume_gainers')->name('volume-gainers.index');

    Route::prefix('date-matrix')->middleware('feature:date_matrix')->group(function () {
        Route::get('/', [DateMatrixController::class, 'index'])->name('date-matrix.index');
        Route::get('/export', [DateMatrixController::class, 'exportCsv'])->middleware('check.tier:admin')->name('date-matrix.export');
    });

    Route::prefix('trade-journal')->middleware('feature:trade_journal')->group(function () {
        Route::get('/', [TradeJournalController::class, 'index'])->name('journal.index');
        Route::post('/', [TradeJournalController::class, 'store'])->name('journal.store');
        Route::put('/{id}', [TradeJournalController::class, 'update'])->name('journal.update');
        Route::delete('/{id}', [TradeJournalController::class, 'destroy'])->name('journal.destroy');
    });

    // Re-Emergence (Tab 5 accessible to Starter; Tab 10/15 & CSV export guarded in controller)
    Route::prefix('re-emergence')->middleware('feature:re_emergence')->group(function () {
        Route::get('/', [ReEmergenceController::class, 'index'])->name('re-emergence.index');
        Route::get('/export', [ReEmergenceController::class, 'exportCsv'])->middleware('check.tier:admin')->name('re-emergence.export');
    });

    // Simulation Lab: pay-per-run backtesting funded by credits.
    Route::prefix('simulation-lab')->name('simulation-lab.')->middleware('feature:simulation_lab')->group(function () {
        Route::get('/', [SimulationLabController::class, 'index'])->name('index');
        Route::post('/quote', [SimulationLabController::class, 'quote'])->middleware('throttle:40,1')->name('quote');
        Route::post('/runs', [SimulationLabController::class, 'run'])->middleware('throttle:12,1')->name('run');
        Route::get('/runs/{run}', [SimulationLabController::class, 'show'])->name('show');
        Route::get('/runs/{run}/export', [SimulationLabController::class, 'export'])->name('export');
    });

    Route::prefix('credits')->name('credits.')->middleware('feature:simulation_lab')->group(function () {
        Route::get('/', [CreditController::class, 'index'])->name('index');
        Route::post('/purchase', [CreditController::class, 'purchase'])->middleware('throttle:10,1')->name('purchase');
    });
});

// Research and data facilities. Who may use each one is managed in Admin > Feature Access.
Route::middleware('auth')->group(function () {
    Route::prefix('trading-engine')->middleware(['feature:trading_engine', 'research.client'])->group(function () {
        Route::get('/candidates', [TradingEngineController::class, 'candidates'])->name('trading-engine.candidates');
        Route::get('/breakouts', [TradingEngineController::class, 'breakouts'])->name('trading-engine.breakouts');
        Route::get('/pullbacks', [TradingEngineController::class, 'pullbacks'])->name('trading-engine.pullbacks');
        Route::get('/avoid', [TradingEngineController::class, 'avoidList'])->name('trading-engine.avoid');
        Route::post('/avoid/news', [TradingEngineController::class, 'scanMarketNews'])->middleware('throttle:6,1')->name('trading-engine.avoid.news');
        Route::middleware(['feature:portfolio', 'feature:portfolio_insights'])->group(function () {
            Route::get('/avoid/portfolio/{selection}', [TradingEngineController::class, 'avoidList'])->whereNumber('selection')->name('trading-engine.avoid.portfolio');
            Route::post('/avoid/portfolio/{selection}/news', [InvestmentScannerController::class, 'scan'])->whereNumber('selection')->middleware('throttle:6,1')->name('trading-engine.avoid.portfolio.run');
        });
        Route::get('/patterns', [TradingEngineController::class, 'patterns'])->name('trading-engine.patterns');
    });

    // Raw date-wise data files are for the admin only; no plan or Feature Access setting opens them.
    Route::prefix('archives')->middleware('check.tier:admin')->group(function () {
        Route::get('/', [ArchiveController::class, 'index'])->name('archives.index');
        // Import a missed day from an NSE file (JSON, CSV or Excel): preview first, then add missing stocks.
        Route::post('/import/preview', [ArchiveImportController::class, 'preview'])->middleware('throttle:20,1')->name('archives.import.preview');
        Route::post('/import', [ArchiveImportController::class, 'store'])->middleware('throttle:20,1')->name('archives.import.store');
        Route::get('/bulk-download', [ArchiveController::class, 'bulkDownload'])->middleware('throttle:10,1')->name('archives.bulk-download');
        Route::get('/{date}/raw/{type}', [ArchiveController::class, 'viewFile'])->name('archives.raw');
        Route::get('/{date}/download/{type}', [ArchiveController::class, 'downloadFile'])
            ->where([
                'date' => '[0-9]{4}-[0-9]{2}-[0-9]{2}',
                'type' => '52wh|vg|bhavcopy',
            ])
            ->name('archives.download');
        Route::post('/{date}/re-analyze', [ArchiveController::class, 'reAnalyze'])->name('archives.reanalyze');
    });
});

// Quick Action AJAX Endpoints
Route::prefix('api')->group(function () {
    Route::get('/stock-timeline/{symbol}', [ApiController::class, 'stockTimeline'])->name('api.stock-timeline');
    Route::get('/system/sync-status', [ApiController::class, 'getSystemSyncStatus'])->name('api.sync-status');

    // Scraper triggers: who may run them is managed in Admin > Feature Access.
    Route::middleware(['auth', 'feature:live_data_triggers'])->group(function () {
        Route::post('/trigger-download', [ApiController::class, 'triggerDownload']);
        Route::post('/trigger-vg-snapshot', [ApiController::class, 'triggerVgSnapshot']);
        Route::post('/system/global-sync', [ApiController::class, 'triggerGlobalSync'])->name('api.global-sync');
        Route::post('/archives/intraday-update', [ApiController::class, 'captureCumulativeIntradaySnapshot'])
            ->middleware('throttle:1,5')
            ->name('api.archives.intraday-update');
    });
});
