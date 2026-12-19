<?php

use App\Http\Controllers\Admin\CommandCenterController;
use App\Http\Controllers\Admin\DepartmentAccessController;
use App\Http\Controllers\Admin\PollManagementController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\MunicipalBudgetController;
use App\Http\Controllers\AssistanceVerificationController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Citizen\AssistanceController as CitizenAssistanceController;
use App\Http\Controllers\Citizen\CertificateController;
use App\Http\Controllers\Citizen\DocumentController;
use App\Http\Controllers\Citizen\EmergencyController;
use App\Http\Controllers\Citizen\MarketWatchController;
use App\Http\Controllers\Citizen\PaymentController;
use App\Http\Controllers\Citizen\PollController;
use App\Http\Controllers\Citizen\SectoralIdController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Directory\ExploreController;
use App\Http\Controllers\Directory\MyBusinessController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Responder\DispatchController;
use App\Http\Controllers\Responder\ReliefController;
use App\Http\Controllers\SectoralVerificationController;
use App\Http\Controllers\ServicesController;
use App\Http\Controllers\Staff\AssistanceReviewController;
use App\Http\Controllers\Staff\BusinessEndorsementController;
use App\Http\Controllers\Staff\BusinessReviewController;
use App\Http\Controllers\Staff\CounterController;
use App\Http\Controllers\Staff\DocumentReviewController;
use App\Http\Controllers\Staff\FeeAssessmentController;
use App\Http\Controllers\Staff\HouseholdController;
use App\Http\Controllers\Staff\MarketPriceController;
use App\Http\Controllers\Staff\RequirementReviewController;
use App\Http\Controllers\Staff\ResidentController;
use App\Http\Controllers\Staff\SectoralReviewController;
use App\Http\Controllers\Treasury\DisbursementController;
use App\Http\Controllers\Treasury\LedgerController;
use App\Http\Controllers\Treasury\SectoralPayrollController;
use App\Http\Controllers\VerificationController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Public pages
|--------------------------------------------------------------------------
*/

// Load balancer readiness & health probe (verifies database + cache store)
Route::get('/health', function () {
    $dbOk = false;
    $cacheOk = false;

    try {
        DB::connection()->getPdo();
        $dbOk = true;
    } catch (\Throwable) {
        $dbOk = false;
    }

    try {
        Cache::put('health:ping', 'ok', now()->addSeconds(10));
        $cacheOk = Cache::get('health:ping') === 'ok';
    } catch (\Throwable) {
        $cacheOk = false;
    }

    $healthy = $dbOk && $cacheOk;

    return response()->json([
        'status' => $healthy ? 'ok' : 'degraded',
        'checks' => [
            'database' => $dbOk,
            'cache'    => $cacheOk,
        ],
    ], $healthy ? 200 : 503);
})->name('health');

// The welcome page is the first page visitors see
Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin'    => Route::has('login'),
        'canRegister' => Route::has('register'),
        'news'        => \App\Support\NewsFeed::all(),
    ]);
})->name('home');

// Installed-app entry point (Desktop PWA & Android TWA): skip the marketing page
Route::get('/app', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('app.launch');

Route::get('/privacy', fn () => Inertia::render('Privacy', [
    'version' => config('nagasync.privacy_notice_version'),
]))->name('privacy');

// Explore Market: public business directory (citizens and barangay staff can both open it)
Route::middleware('throttle:60,1')->prefix('explore')->name('explore.')->group(function () {
    Route::get('/', [ExploreController::class, 'index'])->name('index');
    Route::get('/{business:slug}', [ExploreController::class, 'show'])->name('show');
});

Route::get('/verify/{documentRequest:tracking_number}', [VerificationController::class, 'show'])
    ->middleware(['signed', 'throttle:30,1'])->name('documents.verify');

Route::get('/verify-assistance/{assistanceApplication:tracking_number}', [AssistanceVerificationController::class, 'show'])
    ->middleware(['signed', 'throttle:30,1'])->name('assistance.verify');

Route::get('/verify-sectoral-id/{sectoralRegistration:tracking_number}', [SectoralVerificationController::class, 'show'])
    ->middleware(['signed', 'throttle:30,1'])->name('sectoral.verify');

/*
|--------------------------------------------------------------------------
| Authenticated
|--------------------------------------------------------------------------
| Access map (enforced here on the server; hiding menu items is only cosmetic):
|
|   EVERY SIGNED-IN ACCOUNT (including citizens who are not verified yet)
|     - Guide     (/guide)     -> guidelines and how to request
|     - News      (/news)      -> city news and announcements
|     - Services  (/services)  -> every page the role can open; citizens also get a button
|                                 grid of the document types they can request
|     - Profile   (/profile)
|
|   CITIZEN
|     - Request Documents  (/documents)  -> verified residents only
|     - Market Prices      (/market)
|     - Community Polls    (/polls)      -> verified residents only
|     - Explore Market     (/explore)    -> public
|
|   BARANGAY STAFF
|     - Request Documents  (/documents)
|     - Payments           (/payments)
|     - Emergency          (/emergency)
|     - Document Queues    (/staff/documents and related review routes)
|
|   ADMIN
|     - Everything above, plus all remaining pages (command center, poll management,
|       treasury ledger, dispatch, My Businesses, resident/business review, staff market prices)
|
| 'resident.verified' only gates citizens; staff, treasury, MDRRMO and admin accounts pass through.
*/

// 'verified' here is Laravel's email-verification alias; it is separate from 'resident.verified'.
// Unverified citizens are redirected from the dashboard to the Guide, which is their home page.
Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', 'verified', 'resident.verified'])->name('dashboard');

Route::middleware('auth')->group(function () {

    // ---- Shared account pages (any signed-in user, not menu items) --------------------------
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Guidelines and how-to-request: the landing area for unverified accounts
    Route::get('/guide', GuideController::class)->name('guide.index');

    // City news and announcements (separate from the Guide; also open to unverified accounts)
    Route::get('/news', NewsController::class)->name('news.index');

    // Services: every page the signed-in role can open, grouped (the mobile bottom bar's "Services" tab).
    // Citizens also get the list of document types they can request (barangay and City Hall).
    Route::get('/services', ServicesController::class)->name('services.index');

    // Private requirement files: owner or reviewing staff only (authorised in the controller)
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');
    Route::get('/residents/{resident}/valid-id', [AttachmentController::class, 'residentValidId'])->name('residents.valid-id');
    Route::get('/residents/{resident}/id-photo', [AttachmentController::class, 'residentIdPhoto'])->name('residents.id-photo');
    Route::get('/assistance-attachments/{attachment}', [CitizenAssistanceController::class, 'attachment'])->name('assistance.attachments.show');
    Route::get('/sectoral-attachments/{attachment}', [SectoralIdController::class, 'attachment'])->name('sectoral.attachments.show');
    Route::get('/sectoral-id/{sectoralRegistration}/qr', [SectoralIdController::class, 'qr'])->name('sectoral.qr');

    // ---- CITIZEN (+ admin): Educational & AICS Assistance Applications ----------------------
    Route::middleware(['role:citizen,admin', 'resident.verified'])->group(function () {
        Route::get('/assistance', [CitizenAssistanceController::class, 'index'])->name('assistance.index');
        Route::post('/assistance', [CitizenAssistanceController::class, 'store'])
            ->middleware('throttle:10,1')->name('assistance.store');
        Route::post('/assistance/eligibility-check', [CitizenAssistanceController::class, 'checkEligibility'])
            ->middleware('throttle:10,1')->name('assistance.eligibility-check');
        Route::post('/assistance/{application}/submit-requirements', [CitizenAssistanceController::class, 'submitRequirements'])
            ->middleware('throttle:10,1')->name('assistance.submit-requirements');

        Route::get('/sectoral-id', [SectoralIdController::class, 'index'])->name('sectoral.index');
        Route::post('/sectoral-id', [SectoralIdController::class, 'store'])
            ->middleware('throttle:10,1')->name('sectoral.store');
    });

    // ---- CITIZEN (+ admin): Market Prices + Community Polls ---------------------------------
    Route::middleware('role:citizen,admin')->group(function () {
        Route::get('/market', [MarketWatchController::class, 'index'])->name('market.index');

        // Community Polls require a verified resident
        Route::middleware('resident.verified')->group(function () {
            Route::get('/polls', [PollController::class, 'index'])->name('polls.index');
            Route::get('/polls/{poll}/image', [PollController::class, 'image'])->name('polls.image');
            Route::post('/polls/{poll}/vote', [PollController::class, 'vote'])
                ->middleware('throttle:10,1')->name('polls.vote');
        });
    });

    // ---- CITIZEN + BARANGAY STAFF (+ admin): Request Documents ------------------------------
    Route::middleware(['role:citizen,barangay_staff,admin', 'resident.verified'])->group(function () {
        Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::post('/documents', [DocumentController::class, 'store'])
            ->middleware('throttle:10,1')->name('documents.store');
        Route::get('/documents/{documentRequest}/qr', [DocumentController::class, 'qr'])->name('documents.qr');

        // Upload / replace one requirement on the user's own request
        Route::post('/documents/{documentRequest}/requirements/{requirement}', [DocumentController::class, 'resubmit'])
            ->middleware('throttle:20,1')->name('documents.resubmit');

        // Link one of the user's approved documents (e.g. a Barangay Clearance) to a requirement
        Route::post('/documents/{documentRequest}/requirements/{requirement}/link', [DocumentController::class, 'link'])
            ->middleware('throttle:20,1')->name('documents.link');
    });

    // ---- ADMIN ONLY: My Businesses (not in the citizen or barangay staff menus) -------------
    Route::middleware(['role:admin', 'resident.verified'])->group(function () {
        Route::get('/my-businesses', [MyBusinessController::class, 'index'])->name('businesses.index');
        Route::get('/my-businesses/create', [MyBusinessController::class, 'create'])->name('businesses.create');
        Route::post('/my-businesses', [MyBusinessController::class, 'store'])->middleware('throttle:6,1')->name('businesses.store');
        Route::get('/my-businesses/{business}/edit', [MyBusinessController::class, 'edit'])->name('businesses.edit');
        Route::put('/my-businesses/{business}', [MyBusinessController::class, 'update'])->name('businesses.update');
        Route::delete('/my-businesses/{business}', [MyBusinessController::class, 'destroy'])->name('businesses.destroy');
    });

    // ---- BARANGAY STAFF (+ admin): Payments + Emergency -------------------------------------
    Route::middleware('role:barangay_staff,admin')->group(function () {
        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::post('/payments', [PaymentController::class, 'store'])->name('payments.store');
        Route::post('/payments/{payment:reference_no}/resume', [PaymentController::class, 'resume'])->name('payments.resume');

        Route::get('/emergency', [EmergencyController::class, 'index'])->name('emergency.index');
        Route::post('/emergency', [EmergencyController::class, 'store'])
            ->middleware('throttle:3,1')->name('emergency.store');
    });
});

/*
|--------------------------------------------------------------------------
| Role-based areas
|--------------------------------------------------------------------------
*/

// BARANGAY STAFF: Document Queues
// city_staff = City Hall clerks (handle city-level requests such as business permits)
Route::middleware(['auth', 'role:barangay_staff,city_staff,admin'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('/documents', [DocumentReviewController::class, 'index'])->name('documents.index');
    Route::patch('/documents/{documentRequest}', [DocumentReviewController::class, 'update'])->name('documents.update');

    Route::post('/documents/{documentRequest}/assess', [FeeAssessmentController::class, 'store'])->name('documents.assess');

    // Requirement verification (route names: staff.documents.review, staff.attachments.verify/reject)
    Route::get('/documents/{documentRequest}/review', [RequirementReviewController::class, 'show'])->name('documents.review');
    Route::post('/attachments/{attachment}/verify', [RequirementReviewController::class, 'verify'])->name('attachments.verify');
    Route::post('/attachments/{attachment}/reject', [RequirementReviewController::class, 'reject'])->name('attachments.reject');

    // Parallel departmental endorsements for business permits (Zoning, City Health, Engineering, BFP)
    Route::patch('/endorsements/{endorsement}', [BusinessEndorsementController::class, 'update'])
        ->middleware('role:city_staff,admin')
        ->name('endorsements.update');

    // Educational Assistance & AICS two-tier review workflow (Eligibility -> Barangay -> CSWDO -> Budget/Mayor)
    Route::get('/assistance', [AssistanceReviewController::class, 'index'])->name('assistance.index');
    Route::patch('/assistance/{application}/approve-eligibility', [AssistanceReviewController::class, 'approveEligibility'])->name('assistance.approve-eligibility');
    Route::patch('/assistance/{application}/endorse', [AssistanceReviewController::class, 'endorse'])->name('assistance.endorse');
    Route::patch('/assistance/{application}/assess', [AssistanceReviewController::class, 'assess'])->name('assistance.assess');
    Route::patch('/assistance/{application}/approve', [AssistanceReviewController::class, 'approve'])->name('assistance.approve');
    Route::patch('/assistance/{application}/reject', [AssistanceReviewController::class, 'reject'])->name('assistance.reject');

    // Sectoral ID Registry (Senior Citizen, PWD, Solo Parent)
    Route::get('/sectoral', [SectoralReviewController::class, 'index'])->name('sectoral.index');
    Route::patch('/sectoral/{registration}/confirm-barangay', [SectoralReviewController::class, 'confirmBarangay'])->name('sectoral.confirm-barangay');
    Route::patch('/sectoral/{registration}/validate', [SectoralReviewController::class, 'validateSector'])->name('sectoral.validate');
    Route::patch('/sectoral/{registration}/issue', [SectoralReviewController::class, 'issueId'])->name('sectoral.issue');
    Route::patch('/sectoral/{registration}/reject', [SectoralReviewController::class, 'reject'])->name('sectoral.reject');
});

// Staff-only printable certificate / permit PDF (prevents citizen self-download tampering)
Route::middleware(['auth', 'role:barangay_staff,city_staff,admin', 'throttle:20,1'])
    ->get('/documents/{documentRequest}/pdf', [CertificateController::class, 'show'])
    ->name('documents.pdf');

// Not part of the citizen or barangay-staff menus: admin (and city staff, as before)
Route::middleware(['auth', 'role:city_staff,admin'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('/market-prices', [MarketPriceController::class, 'index'])->name('market.index');
    Route::post('/market-prices', [MarketPriceController::class, 'store'])->name('market.store');

    Route::get('/businesses', [BusinessReviewController::class, 'index'])->name('businesses.index');
    Route::patch('/businesses/{business}', [BusinessReviewController::class, 'update'])->name('businesses.update');
});

// Counter: payment collected and document handed over (approved -> released), for both levels.
// ReviewAccess limits each role to what it handles: a barangay's documents, or a City Hall office.
Route::middleware(['auth', 'role:barangay_staff,city_staff,admin'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('/', [CounterController::class, 'index'])->name('index');
    Route::post('/{documentRequest}/release', [CounterController::class, 'release'])->name('release');
});

// Resident verification unlocks a citizen's account. Barangay staff verify residents of their own
// barangay (the controller scopes it); admins can verify anyone.
Route::middleware(['auth', 'role:barangay_staff,admin'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('/residents', [ResidentController::class, 'index'])->name('residents.index');
    Route::post('/residents/walk-in', [ResidentController::class, 'storeWalkIn'])->name('residents.walk-in');
    Route::patch('/residents/{resident}', [ResidentController::class, 'update'])->name('residents.update');

    Route::get('/households', [HouseholdController::class, 'index'])->name('households.index');
    Route::post('/households', [HouseholdController::class, 'store'])->name('households.store');
    Route::patch('/households/{household}', [HouseholdController::class, 'update'])->name('households.update');
    Route::post('/households/{household}/members', [HouseholdController::class, 'storeMember'])->name('households.members.store');
    Route::delete('/households/{household}/members/{member}', [HouseholdController::class, 'destroyMember'])->name('households.members.destroy');
});

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/command-center', [CommandCenterController::class, 'index'])->name('command-center');
    Route::get('/access', [DepartmentAccessController::class, 'index'])->name('access.index');
    Route::patch('/access', [DepartmentAccessController::class, 'update'])->name('access.update');
    Route::get('/polls', [PollManagementController::class, 'index'])->name('polls.index');
    Route::post('/polls', [PollManagementController::class, 'store'])->name('polls.store');
    Route::patch('/polls/{poll}/publish', [PollManagementController::class, 'publish'])->name('polls.publish');
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update');
});

Route::middleware(['auth', 'role:treasury,admin'])->prefix('treasury')->name('treasury.')->group(function () {
    Route::get('/payments', [LedgerController::class, 'index'])->name('payments');
    Route::get('/disbursements', [DisbursementController::class, 'index'])->name('disbursements');
    Route::post('/disbursements/{application}/release', [DisbursementController::class, 'release'])->name('disbursements.release');
    Route::get('/disbursements/export', [DisbursementController::class, 'export'])->name('disbursements.export');

    Route::get('/payrolls', [SectoralPayrollController::class, 'index'])->name('payrolls');
    Route::post('/payrolls', [SectoralPayrollController::class, 'store'])->name('payrolls.store');
    Route::post('/payrolls/items/{item}/disburse', [SectoralPayrollController::class, 'disburse'])->name('payrolls.disburse');
    Route::get('/payrolls/{payroll}/export', [SectoralPayrollController::class, 'export'])->name('payrolls.export');
});

// Municipal Budget Lifecycle (RA 7160): Proposals (Departments) -> LEP & Allotments (Budget Office)
// -> Submission (Mayor) -> Ordinance (Council/Admin) -> OBR Certification (Budget) -> Cash Release (Treasurer)
Route::middleware(['auth', 'role:treasury,admin,city_staff,barangay_staff'])->prefix('treasury/budget')->name('treasury.budget')->group(function () {
    Route::get('/', [MunicipalBudgetController::class, 'index']);
    Route::patch('/allocations', [MunicipalBudgetController::class, 'updateAllocations'])->name('.allocate');
    Route::post('/proposals', [MunicipalBudgetController::class, 'storeProposal'])->name('.proposals.store');
    Route::patch('/proposals/{id}/review', [MunicipalBudgetController::class, 'reviewProposal'])->name('.proposals.review');
    Route::post('/submit-to-council', [MunicipalBudgetController::class, 'submitToCouncil'])->name('.submit-council');
    Route::post('/enact-ordinance', [MunicipalBudgetController::class, 'enactOrdinance'])->name('.enact-ordinance');
    Route::post('/start-cycle', [MunicipalBudgetController::class, 'startCycle'])->name('.start-cycle');
    Route::post('/allotments/release', [MunicipalBudgetController::class, 'releaseAllotment'])->name('.allotments.release');
    Route::post('/expenses', [MunicipalBudgetController::class, 'storeExpense'])->name('.expenses.store');
    Route::post('/expenses/{id}/certify-obr', [MunicipalBudgetController::class, 'certifyObr'])->name('.expenses.certify');
    Route::post('/expenses/{id}/release-cash', [MunicipalBudgetController::class, 'releaseCash'])->name('.expenses.release-cash');
    Route::delete('/expenses/{id}', [MunicipalBudgetController::class, 'destroyExpense'])->name('.expenses.destroy');
    Route::get('/export', [MunicipalBudgetController::class, 'export'])->name('.export');
});

Route::middleware(['auth', 'role:mdrrmo,admin'])->prefix('dispatch')->name('dispatch.')->group(function () {
    Route::get('/', [DispatchController::class, 'index'])->name('index');
    Route::patch('/{emergencyAlert}', [DispatchController::class, 'update'])->name('update');
});

Route::middleware(['auth', 'role:barangay_staff,mdrrmo,admin'])->prefix('relief')->name('relief.')->group(function () {
    Route::get('/', [ReliefController::class, 'index'])->name('index');
    Route::post('/damage', [ReliefController::class, 'storeDamage'])->name('damage.store');
    Route::post('/waves/{wave}/claim', [ReliefController::class, 'claimPack'])->name('waves.claim');
});

Route::middleware(['auth', 'role:mdrrmo,admin'])->prefix('relief')->name('relief.')->group(function () {
    Route::post('/events', [ReliefController::class, 'storeEvent'])->name('events.store');
    Route::post('/waves', [ReliefController::class, 'storeWave'])->name('waves.store');
    Route::get('/liquidation/export', [ReliefController::class, 'exportLiquidation'])->name('liquidation.export');
});

require __DIR__ . '/auth.php';