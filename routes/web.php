<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AssetLoanController;
use App\Http\Controllers\AssetMaintenanceController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BookController;
use App\Http\Controllers\CafeteriaController;
use App\Http\Controllers\ClinicController;
use App\Http\Controllers\ClinicReferralController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\LibraryVisitController;
use App\Http\Controllers\PpdbDashboardController;
use App\Http\Controllers\PpdbImportController;
use App\Http\Controllers\PpdbReportController;
use App\Http\Controllers\PpdbSchoolDiscoveryController;
use App\Http\Controllers\PpdbTaskController;
use App\Http\Controllers\PpdbTargetSchoolController;
use App\Http\Controllers\PpdbVisitController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\SchoolController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StaffReportController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\TransportVehicleController;
use App\Models\ClinicReferral;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// Serve uploaded files from the public disk. Branding (logo/favicon) stays
// public so the login screen can show it; every other file needs a signed-in
// user, and sensitive folders get their own checks.
Route::get('/media/{path}', function (Request $request, string $path) {
    abort_if(str_contains($path, '..'), 404);

    // Staff report attachments are served by their own authorized route.
    abort_if(str_starts_with($path, 'reports/'), 404);

    if (! str_starts_with($path, 'photos/system/')) {
        $user = $request->user();

        if (! $user) {
            return redirect()->guest(route('login'));
        }

        if (str_starts_with($path, 'clinic-results/')) {
            abort_unless($user->hasPermission('clinic.view'), 403);

            $referral = ClinicReferral::query()->where('result_attachment_path', $path)->first();
            abort_unless(
                $referral && ($user->hasGroupScope() || $referral->school_id === $user->school_id),
                403,
            );
        }
    }

    abort_unless(Storage::disk('public')->exists($path), 404);

    return Storage::disk('public')->response($path);
})->where('path', '.*')->name('media.show');

Route::get('/verify/referral/{referral}', [ClinicReferralController::class, 'verify'])->middleware('throttle:60,1')->name('clinic.referrals.verify');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1')->name('login.store');
});

Route::middleware(['auth', 'activity'])->group(function () {
    // Token CSRF terbaru untuk permintaan fetch (mis. pemilih sekolah PPDB) setelah
    // sesi berganti atau halaman dipulihkan dari cache browser. Hanya untuk akun
    // yang sudah masuk, dan dibatasi supaya tidak dipakai membanjiri server.
    Route::get('/csrf-token', fn () => response()->json(['token' => csrf_token()]))
        ->name('csrf.token')
        ->middleware('throttle:60,1');

    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/search', GlobalSearchController::class)->name('search')->middleware('throttle:120,1');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Global identity - students
    Route::get('/students', [StudentController::class, 'index'])->name('students.index')->middleware('permission:students.view');
    Route::get('/students/create', [StudentController::class, 'create'])->name('students.create')->middleware('permission:students.manage');
    Route::get('/students/import', [StudentController::class, 'importForm'])->name('students.import')->middleware('permission:students.manage');
    Route::post('/students/import', [StudentController::class, 'import'])->name('students.import.store')->middleware('permission:students.manage');
    Route::get('/students/import/template', [StudentController::class, 'importTemplate'])->name('students.import.template')->middleware('permission:students.manage');
    Route::post('/students', [StudentController::class, 'store'])->name('students.store')->middleware('permission:students.manage');
    Route::get('/students/{student}/edit', [StudentController::class, 'edit'])->name('students.edit')->middleware('permission:students.manage');
    Route::put('/students/{student}', [StudentController::class, 'update'])->name('students.update')->middleware('permission:students.manage');
    Route::delete('/students/{student}', [StudentController::class, 'destroy'])->name('students.destroy')->middleware('permission:students.manage');
    Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show')->middleware('permission:students.view');

    // Global identity - employees
    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index')->middleware('permission:employees.view');
    Route::get('/employees/create', [EmployeeController::class, 'create'])->name('employees.create')->middleware('permission:employees.manage');
    Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store')->middleware('permission:employees.manage');
    Route::get('/employees/{employee}/edit', [EmployeeController::class, 'edit'])->name('employees.edit')->middleware('permission:employees.manage');
    Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update')->middleware('permission:employees.manage');
    Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy')->middleware('permission:employees.manage');
    Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show')->middleware('permission:employees.view');

    // RBAC
    Route::get('/access/users', [AccessController::class, 'users'])->name('access.users')->middleware('permission:users.manage');
    Route::post('/access/users', [AccessController::class, 'storeUser'])->name('access.users.store')->middleware('permission:users.manage');
    Route::put('/access/users/{user}', [AccessController::class, 'updateUser'])->name('access.users.update')->middleware('permission:users.manage');
    Route::delete('/access/users/{user}', [AccessController::class, 'destroyUser'])->name('access.users.destroy')->middleware('permission:users.manage');
    Route::get('/access/roles', [AccessController::class, 'roles'])->name('access.roles')->middleware('permission:users.manage');
    Route::put('/access/roles/{role}/permissions', [AccessController::class, 'updateRolePermissions'])->name('access.roles.permissions')->middleware('permission:users.manage');

    // Schools & branches
    Route::get('/schools', [SchoolController::class, 'index'])->name('schools.index')->middleware('permission:schools.manage');
    Route::post('/schools', [SchoolController::class, 'store'])->name('schools.store')->middleware('permission:schools.manage');
    Route::put('/schools/{school}', [SchoolController::class, 'update'])->name('schools.update')->middleware('permission:schools.manage');
    Route::delete('/schools/{school}', [SchoolController::class, 'destroy'])->name('schools.destroy')->middleware('permission:schools.manage');
    Route::post('/schools/{school}/branches', [SchoolController::class, 'storeBranch'])->name('schools.branches.store')->middleware('permission:schools.manage');
    Route::put('/branches/{branch}', [SchoolController::class, 'updateBranch'])->name('schools.branches.update')->middleware('permission:schools.manage');
    Route::delete('/branches/{branch}', [SchoolController::class, 'destroyBranch'])->name('schools.branches.destroy')->middleware('permission:schools.manage');

    // Assets
    Route::get('/assets', [AssetController::class, 'index'])->name('assets.index')->middleware('permission:assets.view');
    Route::get('/assets/{asset}/label', [LabelController::class, 'asset'])->name('assets.label')->middleware('permission:assets.view')->whereUuid('asset');
    Route::get('/assets/categories', [AssetController::class, 'categories'])->name('assets.categories')->middleware('permission:assets.view');
    Route::post('/assets/categories', [AssetController::class, 'storeCategory'])->name('assets.categories.store')->middleware('permission:assets.manage');
    Route::put('/assets/categories/{category}', [AssetController::class, 'updateCategory'])->name('assets.categories.update')->middleware('permission:assets.manage');
    Route::delete('/assets/categories/{category}', [AssetController::class, 'destroyCategory'])->name('assets.categories.destroy')->middleware('permission:assets.manage');
    Route::get('/assets/create', [AssetController::class, 'create'])->name('assets.create')->middleware('permission:assets.manage');
    Route::post('/assets', [AssetController::class, 'store'])->name('assets.store')->middleware('permission:assets.manage');
    Route::get('/assets/{asset}/edit', [AssetController::class, 'edit'])->name('assets.edit')->middleware('permission:assets.manage');
    Route::put('/assets/{asset}', [AssetController::class, 'update'])->name('assets.update')->middleware('permission:assets.manage');
    Route::delete('/assets/{asset}', [AssetController::class, 'destroy'])->name('assets.destroy')->middleware('permission:assets.manage');

    // Asset loans (checkout / return)
    Route::get('/assets/{asset}/maintenances', [AssetMaintenanceController::class, 'index'])->name('assets.maintenances')->middleware('permission:assets.view');
    Route::post('/assets/{asset}/maintenances', [AssetMaintenanceController::class, 'store'])->name('assets.maintenances.store')->middleware('permission:assets.manage');
    Route::put('/assets/maintenances/{maintenance}', [AssetMaintenanceController::class, 'update'])->name('assets.maintenances.update')->middleware('permission:assets.manage');
    Route::delete('/assets/maintenances/{maintenance}', [AssetMaintenanceController::class, 'destroy'])->name('assets.maintenances.destroy')->middleware('permission:assets.manage');
    Route::get('/assets/loans', [AssetLoanController::class, 'index'])->name('assets.loans')->middleware('permission:assets.view');
    Route::post('/assets/loans', [AssetLoanController::class, 'store'])->name('assets.loans.store')->middleware('permission:assets.manage');
    Route::post('/assets/loans/{loan}/return', [AssetLoanController::class, 'returnLoan'])->name('assets.loans.return')->middleware('permission:assets.manage');
    Route::delete('/assets/loans/{loan}', [AssetLoanController::class, 'destroy'])->name('assets.loans.destroy')->middleware('permission:assets.manage');

    // Transport
    Route::get('/transport/vehicles', [TransportVehicleController::class, 'index'])->name('transport.vehicles.index')->middleware('permission:transport.view');
    Route::post('/transport/vehicles', [TransportVehicleController::class, 'store'])->name('transport.vehicles.store')->middleware('permission:transport.manage');
    Route::put('/transport/vehicles/{vehicle}', [TransportVehicleController::class, 'update'])->name('transport.vehicles.update')->middleware('permission:transport.manage');
    Route::delete('/transport/vehicles/{vehicle}', [TransportVehicleController::class, 'destroy'])->name('transport.vehicles.destroy')->middleware('permission:transport.manage');


    // Library
    Route::get('/library/scan', [LabelController::class, 'scan'])->name('library.scan')->middleware('permission:library.view');
    Route::get('/library/isbn-lookup', [LabelController::class, 'isbnMetadata'])->name('library.isbn.lookup')->middleware('permission:library.view');
    Route::get('/library/books', [BookController::class, 'index'])->name('library.books.index')->middleware('permission:library.view');
    Route::get('/library/books/{book}/label', [LabelController::class, 'book'])->name('library.books.label')->middleware('permission:library.view');
    Route::get('/library/import', [BookController::class, 'importForm'])->name('library.import')->middleware('permission:library.manage');
    Route::post('/library/import', [BookController::class, 'import'])->name('library.import.store')->middleware('permission:library.manage');
    Route::get('/library/import/template', [BookController::class, 'importTemplate'])->name('library.import.template')->middleware('permission:library.manage');
    Route::post('/library/import/isbns', [BookController::class, 'importIsbns'])->name('library.import.isbns')->middleware('permission:library.manage');
    Route::get('/library/books/create', [BookController::class, 'create'])->name('library.books.create')->middleware('permission:library.manage');
    Route::get('/library/books/{book}', [BookController::class, 'show'])->name('library.books.show')->middleware('permission:library.view');
    Route::post('/library/books', [BookController::class, 'store'])->name('library.books.store')->middleware('permission:library.manage');
    Route::get('/library/books/{book}/edit', [BookController::class, 'edit'])->name('library.books.edit')->middleware('permission:library.manage');
    Route::put('/library/books/{book}', [BookController::class, 'update'])->name('library.books.update')->middleware('permission:library.manage');
    Route::delete('/library/books/{book}', [BookController::class, 'destroy'])->name('library.books.destroy')->middleware('permission:library.manage');

    Route::get('/library/categories', [BookController::class, 'categories'])->name('library.categories')->middleware('permission:library.view');
    Route::post('/library/categories', [BookController::class, 'storeCategory'])->name('library.categories.store')->middleware('permission:library.manage');
    Route::put('/library/categories/{category}', [BookController::class, 'updateCategory'])->name('library.categories.update')->middleware('permission:library.manage');
    Route::delete('/library/categories/{category}', [BookController::class, 'destroyCategory'])->name('library.categories.destroy')->middleware('permission:library.manage');

    Route::get('/library/members', [LibraryController::class, 'members'])->name('library.members')->middleware('permission:library.view');
    Route::get('/library/members/{member}/card', [LabelController::class, 'member'])->name('library.members.card')->middleware('permission:library.view');
    Route::get('/library/members/{member}', [LibraryController::class, 'memberShow'])->name('library.members.show')->middleware('permission:library.view');
    Route::post('/library/members', [LibraryController::class, 'storeMember'])->name('library.members.store')->middleware('permission:library.manage');
    Route::put('/library/members/{member}', [LibraryController::class, 'updateMember'])->name('library.members.update')->middleware('permission:library.manage');
    Route::delete('/library/members/{member}', [LibraryController::class, 'destroyMember'])->name('library.members.destroy')->middleware('permission:library.manage');

    Route::get('/library/loans', [LibraryController::class, 'loans'])->name('library.loans')->middleware('permission:library.view');
    Route::post('/library/loans', [LibraryController::class, 'storeLoan'])->name('library.loans.store')->middleware('permission:library.manage');
    Route::post('/library/loans/{loan}/return', [LibraryController::class, 'returnLoan'])->name('library.loans.return')->middleware('permission:library.manage');
    Route::post('/library/loans/{loan}/lost', [LibraryController::class, 'markLost'])->name('library.loans.lost')->middleware('permission:library.manage');
    Route::post('/library/loans/{loan}/renew', [LibraryController::class, 'renewLoan'])->name('library.loans.renew')->middleware('permission:library.manage');

    // Library visits (log kunjungan)
    Route::get('/library/visits', [LibraryVisitController::class, 'index'])->name('library.visits')->middleware('permission:library.view');
    Route::get('/library/visits/export', [LibraryVisitController::class, 'export'])->name('library.visits.export')->middleware('permission:library.manage');
    Route::post('/library/visits', [LibraryVisitController::class, 'store'])->name('library.visits.store')->middleware('permission:library.view');
    Route::delete('/library/visits/{visit}', [LibraryVisitController::class, 'destroy'])->name('library.visits.destroy')->middleware('permission:library.manage');
    Route::post('/library/loans/{loan}/fine', [LibraryController::class, 'payFine'])->name('library.loans.fine')->middleware('permission:library.manage');
    Route::delete('/library/loans/{loan}', [LibraryController::class, 'destroyLoan'])->name('library.loans.destroy')->middleware('permission:library.manage');

    Route::get('/library/tasks', [LibraryController::class, 'tasks'])->name('library.tasks')->middleware('permission:library.view');
    Route::get('/library/tasks/reminders', [LibraryController::class, 'reminders'])->name('library.tasks.reminders')->middleware('permission:library.view');
    Route::get('/library/policy', [LibraryController::class, 'policy'])->name('library.policy')->middleware('permission:library.view');
    Route::put('/library/policy', [LibraryController::class, 'updatePolicy'])->name('library.policy.update')->middleware('permission:library.manage');

    // Clinic
    Route::get('/clinic/visits', [ClinicController::class, 'visits'])->name('clinic.visits.index')->middleware('permission:clinic.view');
    Route::get('/clinic/visits/create', [ClinicController::class, 'createVisit'])->name('clinic.visits.create')->middleware('permission:clinic.manage');
    Route::post('/clinic/visits', [ClinicController::class, 'storeVisit'])->name('clinic.visits.store')->middleware('permission:clinic.manage');
    Route::get('/clinic/visits/{visit}/edit', [ClinicController::class, 'editVisit'])->name('clinic.visits.edit')->middleware('permission:clinic.manage');
    Route::put('/clinic/visits/{visit}', [ClinicController::class, 'updateVisit'])->name('clinic.visits.update')->middleware('permission:clinic.manage');
    Route::delete('/clinic/visits/{visit}', [ClinicController::class, 'destroyVisit'])->name('clinic.visits.destroy')->middleware('permission:clinic.manage');
    Route::post('/clinic/visits/{visit}/dispense', [ClinicController::class, 'dispense'])->name('clinic.visits.dispense')->middleware('permission:clinic.manage');
    Route::post('/clinic/visits/{visit}/finalize', [ClinicController::class, 'finalizeVisit'])->name('clinic.visits.finalize')->middleware('permission:clinic.manage');
    Route::post('/clinic/visits/{visit}/addendum', [ClinicController::class, 'addendum'])->name('clinic.visits.addendum')->middleware('permission:clinic.manage');

    Route::get('/clinic/referrals', [ClinicReferralController::class, 'index'])->name('clinic.referrals.index')->middleware('permission:clinic.view');
    Route::get('/clinic/referrals/create', [ClinicReferralController::class, 'create'])->name('clinic.referrals.create')->middleware('permission:clinic.manage');
    Route::post('/clinic/referrals', [ClinicReferralController::class, 'store'])->name('clinic.referrals.store')->middleware('permission:clinic.manage');
    Route::get('/clinic/referrals/{referral}', [ClinicReferralController::class, 'show'])->name('clinic.referrals.show')->middleware('permission:clinic.view');
    Route::get('/clinic/referrals/{referral}/pdf', [ClinicReferralController::class, 'pdf'])->name('clinic.referrals.pdf')->middleware('permission:clinic.view');
    Route::post('/clinic/referrals/{referral}/feedback', [ClinicReferralController::class, 'recordFeedback'])->name('clinic.referrals.feedback')->middleware('permission:clinic.manage');

    Route::get('/clinic/medicines', [ClinicController::class, 'medicines'])->name('clinic.medicines')->middleware('permission:clinic.view');
Route::get('/clinic/practitioners', [ClinicController::class, 'practitioners'])->name('clinic.practitioners.index')->middleware('permission:clinic.view');
Route::post('/clinic/practitioners', [ClinicController::class, 'storePractitioner'])->name('clinic.practitioners.store')->middleware('permission:clinic.manage');
Route::put('/clinic/practitioners/{practitioner}', [ClinicController::class, 'updatePractitioner'])->name('clinic.practitioners.update')->middleware('permission:clinic.manage');
Route::delete('/clinic/practitioners/{practitioner}', [ClinicController::class, 'destroyPractitioner'])->name('clinic.practitioners.destroy')->middleware('permission:clinic.manage');

Route::get('/clinic/facilities', [ClinicController::class, 'facilities'])->name('clinic.facilities.index')->middleware('permission:clinic.view');
Route::post('/clinic/facilities', [ClinicController::class, 'storeFacility'])->name('clinic.facilities.store')->middleware('permission:clinic.manage');
Route::put('/clinic/facilities/{facility}', [ClinicController::class, 'updateFacility'])->name('clinic.facilities.update')->middleware('permission:clinic.manage');
Route::delete('/clinic/facilities/{facility}', [ClinicController::class, 'destroyFacility'])->name('clinic.facilities.destroy')->middleware('permission:clinic.manage');
    Route::post('/clinic/medicines', [ClinicController::class, 'storeMedicine'])->name('clinic.medicines.store')->middleware('permission:clinic.manage');
    Route::put('/clinic/medicines/{medicine}', [ClinicController::class, 'updateMedicine'])->name('clinic.medicines.update')->middleware('permission:clinic.manage');
    Route::delete('/clinic/medicines/{medicine}', [ClinicController::class, 'destroyMedicine'])->name('clinic.medicines.destroy')->middleware('permission:clinic.manage');

    Route::get('/clinic/records', [ClinicController::class, 'records'])->name('clinic.records')->middleware('permission:clinic.view');
    Route::post('/clinic/records', [ClinicController::class, 'storeRecord'])->name('clinic.records.store')->middleware('permission:clinic.manage');
    Route::put('/clinic/records/{record}', [ClinicController::class, 'updateRecord'])->name('clinic.records.update')->middleware('permission:clinic.manage');
    Route::delete('/clinic/records/{record}', [ClinicController::class, 'destroyRecord'])->name('clinic.records.destroy')->middleware('permission:clinic.manage');

    Route::get('/clinic/immunizations', [ClinicController::class, 'immunizations'])->name('clinic.immunizations')->middleware('permission:clinic.view');
    Route::post('/clinic/immunizations', [ClinicController::class, 'storeImmunization'])->name('clinic.immunizations.store')->middleware('permission:clinic.manage');
    Route::put('/clinic/immunizations/{immunization}', [ClinicController::class, 'updateImmunization'])->name('clinic.immunizations.update')->middleware('permission:clinic.manage');
    Route::delete('/clinic/immunizations/{immunization}', [ClinicController::class, 'destroyImmunization'])->name('clinic.immunizations.destroy')->middleware('permission:clinic.manage');

    // Cafeteria / mess
    Route::get('/cafeteria/menus', [CafeteriaController::class, 'menus'])->name('cafeteria.menus')->middleware('permission:cafeteria.view');
    Route::post('/cafeteria/menus', [CafeteriaController::class, 'storeMenu'])->name('cafeteria.menus.store')->middleware('permission:cafeteria.manage');
    Route::put('/cafeteria/menus/{menu}', [CafeteriaController::class, 'updateMenu'])->name('cafeteria.menus.update')->middleware('permission:cafeteria.manage');
    Route::delete('/cafeteria/menus/{menu}', [CafeteriaController::class, 'destroyMenu'])->name('cafeteria.menus.destroy')->middleware('permission:cafeteria.manage');

    Route::get('/cafeteria/inventory', [CafeteriaController::class, 'inventory'])->name('cafeteria.inventory')->middleware('permission:cafeteria.view');
    Route::post('/cafeteria/inventory', [CafeteriaController::class, 'storeInventory'])->name('cafeteria.inventory.store')->middleware('permission:cafeteria.manage');
    Route::put('/cafeteria/inventory/{item}', [CafeteriaController::class, 'updateInventory'])->name('cafeteria.inventory.update')->middleware('permission:cafeteria.manage');
    Route::post('/cafeteria/inventory/{item}/restock', [CafeteriaController::class, 'restockInventory'])->name('cafeteria.inventory.restock')->middleware('permission:cafeteria.manage');
    Route::get('/cafeteria/inventory/{item}/stock-card', [CafeteriaController::class, 'stockCard'])->name('cafeteria.inventory.stock-card')->middleware('permission:cafeteria.view');
    Route::get('/cafeteria/inventory/{item}/stock-card/export', [CafeteriaController::class, 'stockCardExport'])->name('cafeteria.inventory.stock-card.export')->middleware('permission:cafeteria.view');
    Route::post('/cafeteria/inventory/{item}/stock-out', [CafeteriaController::class, 'stockOut'])->name('cafeteria.inventory.stock-out')->middleware('permission:cafeteria.manage');
    Route::post('/cafeteria/inventory/{item}/opname', [CafeteriaController::class, 'opname'])->name('cafeteria.inventory.opname')->middleware('permission:cafeteria.manage');
    Route::delete('/cafeteria/inventory/{item}', [CafeteriaController::class, 'destroyInventory'])->name('cafeteria.inventory.destroy')->middleware('permission:cafeteria.manage');

    Route::get('/cafeteria/meal-logs', [CafeteriaController::class, 'mealLogs'])->name('cafeteria.meal-logs')->middleware('permission:cafeteria.view');
    Route::post('/cafeteria/meal-logs', [CafeteriaController::class, 'storeMealLog'])->name('cafeteria.meal-logs.store')->middleware('permission:cafeteria.manage');
    Route::put('/cafeteria/meal-logs/{log}', [CafeteriaController::class, 'updateMealLog'])->name('cafeteria.meal-logs.update')->middleware('permission:cafeteria.manage');
    Route::delete('/cafeteria/meal-logs/{log}', [CafeteriaController::class, 'destroyMealLog'])->name('cafeteria.meal-logs.destroy')->middleware('permission:cafeteria.manage');

    // PPDB monitoring
    Route::get('/ppdb', PpdbDashboardController::class)->name('ppdb.dashboard')->middleware('permission:ppdb.view');
    Route::get('/ppdb/reports', [PpdbReportController::class, 'index'])->name('ppdb.reports')->middleware('permission:ppdb.view');
    Route::get('/ppdb/reports/export', [PpdbReportController::class, 'export'])->name('ppdb.reports.export')->middleware('permission:ppdb.view');

    Route::get('/ppdb/targets', [PpdbTargetSchoolController::class, 'index'])->name('ppdb.targets.index')->middleware('permission:ppdb.view');

    // Target schools picked from the Kemendikdasmen master data (district -> schools -> add).
    Route::get('/ppdb/targets/discover', [PpdbSchoolDiscoveryController::class, 'index'])->name('ppdb.targets.discover')->middleware('permission:ppdb.manage');
    Route::post('/ppdb/targets/bulk', [PpdbTargetSchoolController::class, 'bulk'])->name('ppdb.targets.bulk')->middleware('permission:ppdb.manage');
    Route::post('/ppdb/api/regencies', [PpdbSchoolDiscoveryController::class, 'regencies'])->name('ppdb.api.regencies')->middleware('permission:ppdb.manage');
    Route::post('/ppdb/api/districts', [PpdbSchoolDiscoveryController::class, 'districts'])->name('ppdb.api.districts')->middleware('permission:ppdb.manage');
    Route::post('/ppdb/api/candidates', [PpdbSchoolDiscoveryController::class, 'candidates'])->name('ppdb.api.candidates')->middleware('permission:ppdb.manage');

    Route::post('/ppdb/targets', [PpdbTargetSchoolController::class, 'store'])->name('ppdb.targets.store')->middleware('permission:ppdb.manage');
    Route::put('/ppdb/targets/{target}', [PpdbTargetSchoolController::class, 'update'])->name('ppdb.targets.update')->middleware('permission:ppdb.manage');
    Route::delete('/ppdb/targets/{target}', [PpdbTargetSchoolController::class, 'destroy'])->name('ppdb.targets.destroy')->middleware('permission:ppdb.manage');

    Route::get('/ppdb/tasks', [PpdbTaskController::class, 'index'])->name('ppdb.tasks')->middleware('permission:ppdb.visit');

    Route::get('/ppdb/visits', [PpdbVisitController::class, 'index'])->name('ppdb.visits.index')->middleware('permission:ppdb.view');
    Route::post('/ppdb/visits', [PpdbVisitController::class, 'store'])->name('ppdb.visits.store')->middleware('permission:ppdb.visit,ppdb.manage');
    Route::post('/ppdb/visits/{visit}/verify', [PpdbVisitController::class, 'verify'])->name('ppdb.visits.verify')->middleware('permission:ppdb.manage');
    Route::delete('/ppdb/visits/{visit}', [PpdbVisitController::class, 'destroy'])->name('ppdb.visits.destroy')->middleware('permission:ppdb.visit,ppdb.manage');

    Route::get('/ppdb/imports', [PpdbImportController::class, 'index'])->name('ppdb.imports.index')->middleware('permission:ppdb.view');
    Route::post('/ppdb/imports', [PpdbImportController::class, 'store'])->name('ppdb.imports.store')->middleware('permission:ppdb.manage');
    Route::get('/ppdb/imports/{import}', [PpdbImportController::class, 'show'])->name('ppdb.imports.show')->middleware('permission:ppdb.view');
    Route::patch('/ppdb/imports/{import}/rows/{row}', [PpdbImportController::class, 'updateRow'])->name('ppdb.imports.rows.update')->middleware('permission:ppdb.manage');
    Route::delete('/ppdb/imports/{import}/rows/{row}', [PpdbImportController::class, 'destroyRow'])->name('ppdb.imports.rows.destroy')->middleware('permission:ppdb.manage');
    Route::post('/ppdb/imports/{import}/rematch', [PpdbImportController::class, 'rematch'])->name('ppdb.imports.rematch')->middleware('permission:ppdb.manage');
    Route::delete('/ppdb/imports/{import}', [PpdbImportController::class, 'destroy'])->name('ppdb.imports.destroy')->middleware('permission:ppdb.manage');

    // Staff reports: work updates and technical issues collected by the super admin.
    Route::get('/laporan', [StaffReportController::class, 'index'])->name('laporan.index');
    Route::post('/laporan', [StaffReportController::class, 'store'])->name('laporan.store');
    Route::get('/laporan/kelola', [StaffReportController::class, 'manage'])->name('laporan.manage');
    Route::put('/laporan/{report}', [StaffReportController::class, 'update'])->name('laporan.update')->whereUuid('report');
    Route::put('/laporan/{report}/tanggapan', [StaffReportController::class, 'respond'])->name('laporan.respond')->whereUuid('report');
    Route::get('/laporan/{report}/lampiran/{attachment}', [StaffReportController::class, 'attachment'])->name('laporan.attachment')->whereUuid('report')->whereUuid('attachment');

    // In-app notifications (report bell in the top bar).
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read')->whereUuid('notification');

    // Reports & integration
    Route::get('/reports', ReportController::class)->name('reports.index')->middleware('permission:reports.view');
    Route::get('/reports/export', ReportExportController::class)->name('reports.export')->middleware('permission:reports.view');
    Route::get('/settings/integration', IntegrationController::class)->name('settings.integration')->middleware('permission:integrations.view');
    Route::get('/settings/activity-logs', [ActivityLogController::class, 'index'])->name('settings.activity-logs')->middleware('permission:users.manage');
    Route::get('/settings/activity-logs/export', [ActivityLogController::class, 'export'])->name('settings.activity-logs.export')->middleware('permission:users.manage');
    Route::get('/settings/backup', [BackupController::class, 'index'])->name('settings.backup')->middleware('permission:users.manage');
    Route::post('/settings/backup', [BackupController::class, 'store'])->name('settings.backup.store')->middleware('permission:users.manage');
    Route::get('/settings/backup/{name}/download', [BackupController::class, 'download'])->name('settings.backup.download')->middleware('permission:users.manage');
    Route::delete('/settings/backup/{name}', [BackupController::class, 'destroy'])->name('settings.backup.destroy')->middleware('permission:users.manage');
    Route::post('/settings/backup/restore', [BackupController::class, 'restore'])->name('settings.backup.restore')->middleware(['permission:users.manage', 'throttle:3,10']);
    // Presensi. Every included account records its own attendance only.
    Route::get('/attendance/me', [AttendanceController::class, 'me'])->name('attendance.me');
    Route::post('/attendance/check-in', [AttendanceController::class, 'checkIn'])->name('attendance.check-in');
    Route::post('/attendance/check-out', [AttendanceController::class, 'checkOut'])->name('attendance.check-out');
    Route::post('/attendance/leave', [AttendanceController::class, 'leave'])->name('attendance.leave');
    Route::put('/attendance/{attendance}', [AttendanceController::class, 'update'])->name('attendance.update')->whereUuid('attendance');
    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index')->middleware('permission:attendance.view');

    Route::get('/settings/system', [SettingsController::class, 'system'])->name('settings.system')->middleware('permission:users.manage');
    // POST is the route the browser uses for the settings form: PHP does not read
    // fields or files from a multipart PUT body, so an upload there is always empty.
    Route::match(['post', 'put'], '/settings/system', [SettingsController::class, 'updateSystem'])->name('settings.system.update')->middleware('permission:users.manage');
});
