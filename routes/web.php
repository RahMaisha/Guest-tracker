<?php

use App\Http\Controllers\ClientController;
use App\Http\Controllers\BlacklistController;
use App\Http\Controllers\DeployController;
use App\Http\Controllers\DuplicateController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\IdCardController;
use App\Http\Controllers\InterviewController;
use App\Http\Controllers\RegularController;
use App\Http\Controllers\StakeholderController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VisitController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\NotificationController;

// All authenticated + active routes
Route::middleware(['auth', 'active'])->group(function () {

    // Dashboard
    Route::get('/', [ClientController::class, 'dashboard'])->name('dashboard');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Is this guest already on file? Checked as the phone number is typed.
    Route::get('clients-lookup', [ClientController::class, 'lookup'])->name('clients.lookup');

    // Clients CRUD
    Route::resource('clients', ClientController::class);
    Route::get('export/{filter?}', [ClientController::class, 'export'])->name('clients.export');

    // Follow-up manual complete / reopen
    Route::patch('clients/{client}/followup-complete', [ClientController::class, 'completeFollowup'])->name('clients.followup.complete');
    Route::patch('clients/{client}/followup-reopen', [ClientController::class, 'reopenFollowup'])->name('clients.followup.reopen');
    Route::patch('clients/{client}/followup-postpone', [ClientController::class, 'postponeFollowup'])->name('clients.followup.postpone');
    Route::patch('clients/{client}/followup-cancel', [ClientController::class, 'cancelFollowup'])->name('clients.followup.cancel');

    // Visit / meeting history log
    Route::post('clients/{client}/visits', [ClientController::class, 'storeVisit'])->name('clients.visits.store');
    Route::delete('clients/{client}/visits/{visit}', [ClientController::class, 'destroyVisit'])->name('clients.visits.destroy');

    // Recycle Bin (soft-deleted clients) — admin only, enforced in controller
    Route::get('clients-trash', [ClientController::class, 'trash'])->name('clients.trash');
    Route::patch('clients-trash/{id}/restore', [ClientController::class, 'restore'])->name('clients.restore');
    Route::delete('clients-trash/{id}/force', [ClientController::class, 'forceDelete'])->name('clients.forceDelete');

    // Bell icon — fetch + mark read
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.readAll');

    // Browser push subscription management
    Route::get('/push/vapid-key', [NotificationController::class, 'vapidKey'])->name('push.vapidKey');
    Route::post('/push/subscribe', [NotificationController::class, 'subscribe'])->name('push.subscribe');
    Route::post('/push/unsubscribe', [NotificationController::class, 'unsubscribe'])->name('push.unsubscribe');

    // Staff type-ahead for the "who are they visiting" field (any signed-in user)
    Route::get('employees/search', [EmployeeController::class, 'search'])->name('employees.search');

    // Front desk — today's arrivals and who is in the building
    Route::get('attendance', [VisitController::class, 'index'])->name('visits.index');
    Route::post('clients/{client}/arrivals', [VisitController::class, 'store'])->name('visits.store');
    Route::patch('visits/{visit}/check-in',  [VisitController::class, 'checkIn'])->name('visits.checkIn');
    Route::patch('visits/{visit}/check-out', [VisitController::class, 'checkOut'])->name('visits.checkOut');

    // Host decisions — guarded to the host themselves (or an admin)
    Route::patch('visits/{visit}/approve', [VisitController::class, 'approve'])->name('visits.approve');
    Route::patch('visits/{visit}/reject',  [VisitController::class, 'reject'])->name('visits.reject');

    // Regulars — people who come in constantly, with one-tap arrival
    Route::get('regulars', [RegularController::class, 'index'])->name('regulars.index');
    Route::patch('clients/{client}/regular', [RegularController::class, 'tag'])->name('regulars.tag');
    Route::delete('clients/{client}/regular', [RegularController::class, 'untag'])->name('regulars.untag');

    // Interviews — candidates arrive as ordinary visits, tagged so the
    // recruitment traffic can be pulled back out on its own screen.
    Route::get('interviews', [InterviewController::class, 'index'])->name('interviews.index');
    Route::get('interviews/log', [InterviewController::class, 'create'])->name('interviews.create');
    Route::post('interviews', [InterviewController::class, 'store'])->name('interviews.store');

    // Watchlist — any staff member can flag; admin confirms or clears
    Route::get('blacklist', [BlacklistController::class, 'index'])->name('blacklist.index');
    Route::post('clients/{client}/flag', [BlacklistController::class, 'flag'])->name('blacklist.flag');
    Route::patch('clients/{client}/flag/confirm', [BlacklistController::class, 'confirm'])->name('blacklist.confirm');
    Route::patch('clients/{client}/flag/clear', [BlacklistController::class, 'clear'])->name('blacklist.clear');

    // Visitor ID cards — the board, plus issue and return
    Route::get('id-cards', [IdCardController::class, 'index'])->name('id-cards.index');
    Route::get('id-cards/create', [IdCardController::class, 'create'])->name('id-cards.create');
    Route::post('id-cards', [IdCardController::class, 'store'])->name('id-cards.store');
    Route::patch('id-cards/{card}/status', [IdCardController::class, 'updateStatus'])->name('id-cards.status');
    Route::delete('id-cards/{card}', [IdCardController::class, 'destroy'])->name('id-cards.destroy');
    Route::post('visits/{visit}/issue-card', [IdCardController::class, 'issue'])->name('id-cards.issue');
    Route::patch('card-issues/{issue}/return', [IdCardController::class, 'returnCard'])->name('id-cards.return');

    // Stakeholder dashboard (CEO / VC / MD)
    Route::middleware('stakeholder')->get('stakeholder', [StakeholderController::class, 'index'])
        ->name('stakeholder.index');

    // Admin only
    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
        // No show(): there is no user detail screen, and the generated route
        // was 500ing on a missing controller method.
        Route::resource('users', UserController::class)->except(['show']);
        Route::patch('users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');

        // Staff list — who a guest can be here to visit
        Route::resource('employees', EmployeeController::class)->except(['show']);
        Route::patch('employees/{employee}/toggle', [EmployeeController::class, 'toggle'])->name('employees.toggle');

        // Guests entered more than once — review and merge
        Route::get('duplicates', [DuplicateController::class, 'index'])->name('duplicates.index');
        Route::post('duplicates/merge', [DuplicateController::class, 'merge'])->name('duplicates.merge');
    });

});

/*
| Deployment endpoints — see SETUP.md.
|
| Outside the auth group deliberately: a migration may be exactly what is
| stopping anyone from signing in. Guarded by DEPLOY_TOKEN instead, and every
| route 404s when that is unset. Throttled so the token cannot be brute forced.
*/
Route::middleware('throttle:10,1')->prefix('deploy')->group(function () {
    Route::get('status',  [DeployController::class, 'status'])->name('deploy.status');
    Route::get('migrate', [DeployController::class, 'migrate'])->name('deploy.migrate');
    Route::get('clear',   [DeployController::class, 'clear'])->name('deploy.clear');
});

require __DIR__ . '/auth.php';
