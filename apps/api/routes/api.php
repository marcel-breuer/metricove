<?php

use App\Http\Controllers\Api\AdminInvitationController;
use App\Http\Controllers\Api\AdminMemberAuditController;
use App\Http\Controllers\Api\AdminMemberController;
use App\Http\Controllers\Api\AdminMemberModulePermissionController;
use App\Http\Controllers\Api\AdminModuleController;
use App\Http\Controllers\Api\AdminSettingsController;
use App\Http\Controllers\Api\AiContextController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AssistantController;
use App\Http\Controllers\Api\AuthenticationController;
use App\Http\Controllers\Api\DataExportController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\HouseholdAutomationController;
use App\Http\Controllers\Api\HouseholdSearchController;
use App\Http\Controllers\Api\HouseholdTaskController;
use App\Http\Controllers\Api\IngredientCatalogController;
use App\Http\Controllers\Api\InitialSetupController;
use App\Http\Controllers\Api\InvitationClaimController;
use App\Http\Controllers\Api\McpAccessController;
use App\Http\Controllers\Api\McpController;
use App\Http\Controllers\Api\MealPlanningController;
use App\Http\Controllers\Api\ModuleDiscoveryController;
use App\Http\Controllers\Api\NoteController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OnboardingController;
use App\Http\Controllers\Api\PantryController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ReceiptController;
use App\Http\Controllers\Api\RecipesController;
use App\Http\Controllers\Api\ReminderController;
use App\Http\Controllers\Api\ShoppingController;
use App\Http\Controllers\Api\TodayDashboardController;
use App\Http\Controllers\Api\TodayLayoutController;
use App\Http\Controllers\Api\TrackingController;
use App\Http\Controllers\Api\UtilitiesController;
use App\Http\Controllers\Api\VehiclesController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('health');
Route::match(['POST', 'OPTIONS'], '/mcp', McpController::class)
    ->middleware(['mcp.auth', 'throttle:mcp'])
    ->name('mcp');

Route::middleware('web')->group(function (): void {
    Route::get('/setup/status', [InitialSetupController::class, 'status'])->name('setup.status');
    Route::post('/setup', [InitialSetupController::class, 'complete'])
        ->middleware('throttle:5,1')
        ->name('setup.complete');

    Route::get('/auth/session', [AuthenticationController::class, 'session'])->name('auth.session');
    Route::post('/auth/login', [AuthenticationController::class, 'login'])
        ->middleware('throttle:login')
        ->name('auth.login');
    Route::post('/auth/password/email', [PasswordResetController::class, 'send'])
        ->middleware('throttle:password-reset-request')
        ->name('auth.password.email');
    Route::post('/auth/password/reset', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:password-reset-submit')
        ->name('auth.password.reset');
    Route::post('/invitations/claim', InvitationClaimController::class)
        ->middleware('throttle:invitation-claim')
        ->name('invitations.claim');

    Route::middleware(['auth:web', 'active-member'])->group(function (): void {
        Route::get('/search', HouseholdSearchController::class)->name('search.index');
        Route::get('/search/recent', [HouseholdSearchController::class, 'recent'])->name('search.recent');
        Route::post('/search/recent', [HouseholdSearchController::class, 'remember'])->name('search.recent.remember');
        Route::get('/dashboard/today', TodayDashboardController::class)->name('dashboard.today');
        Route::get('/onboarding', [OnboardingController::class, 'index'])->name('onboarding.index');
        Route::patch('/onboarding', [OnboardingController::class, 'update'])->name('onboarding.update');
        Route::get('/reminders', [ReminderController::class, 'index'])->name('reminders.index');
        Route::prefix('automations')->name('automations.')->controller(HouseholdAutomationController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/{rule}', 'update')->whereNumber('rule')->name('update');
            Route::patch('/{rule}/enabled', 'toggle')->whereNumber('rule')->name('enabled');
            Route::get('/{rule}/runs', 'history')->whereNumber('rule')->name('runs');
            Route::delete('/{rule}', 'destroy')->whereNumber('rule')->name('destroy');
        });
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/unread-count', [NotificationController::class, 'count'])->name('notifications.count');
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::get('/notifications/preferences', [NotificationController::class, 'preferences'])->name('notifications.preferences');
        Route::put('/notifications/preferences', [NotificationController::class, 'updatePreferences'])->name('notifications.preferences.update');
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->whereNumber('notification')->name('notifications.read');
        Route::get('/reminders/preferences', [ReminderController::class, 'preferences'])->name('reminders.preferences');
        Route::patch('/reminders/preferences', [ReminderController::class, 'updatePreferences'])->name('reminders.preferences.update');
        Route::patch('/reminders/{reminder}', [ReminderController::class, 'update'])
            ->whereNumber('reminder')->name('reminders.update');
        Route::prefix('notes')->name('notes.')->group(function (): void {
            Route::post('/preview', [NoteController::class, 'preview'])->middleware('module.access:notes,view')->name('preview');
            Route::get('/', [NoteController::class, 'index'])->middleware('module.access:notes,view')->name('index');
            Route::post('/', [NoteController::class, 'store'])->middleware('module.enabled:notes')->name('store');
            Route::get('/folders', [NoteController::class, 'folders'])->middleware('module.access:notes,view')->name('folders.index');
            Route::post('/folders', [NoteController::class, 'storeFolder'])->middleware('module.enabled:notes')->name('folders.store');
            Route::patch('/folders/{folder}', [NoteController::class, 'updateFolder'])->middleware('module.enabled:notes')->whereNumber('folder')->name('folders.update');
            Route::delete('/folders/{folder}', [NoteController::class, 'destroyFolder'])->middleware('module.enabled:notes')->whereNumber('folder')->name('folders.destroy');
            Route::get('/{note}', [NoteController::class, 'show'])->middleware('module.access:notes,view')->whereNumber('note')->name('show');
            Route::patch('/{note}', [NoteController::class, 'update'])->middleware('module.enabled:notes')->whereNumber('note')->name('update');
            Route::patch('/{note}/archive', [NoteController::class, 'archive'])->middleware('module.enabled:notes')->whereNumber('note')->name('archive');
            Route::delete('/{note}', [NoteController::class, 'destroy'])->middleware('module.enabled:notes')->whereNumber('note')->name('destroy');
        });
        Route::get('/ai/context', [AiContextController::class, 'index'])->name('ai.context.index');
        Route::post('/ai/context', [AiContextController::class, 'store'])->name('ai.context.store');
        Route::prefix('ingredients')->name('ingredients.')->group(function (): void {
            Route::get('/', [IngredientCatalogController::class, 'index'])->name('index');
            Route::post('/', [IngredientCatalogController::class, 'store'])->name('store');
            Route::post('/{ingredient}/merge', [IngredientCatalogController::class, 'merge'])->whereNumber('ingredient')->name('merge');
            Route::patch('/{ingredient}', [IngredientCatalogController::class, 'update'])->whereNumber('ingredient')->name('update');
            Route::delete('/{ingredient}', [IngredientCatalogController::class, 'destroy'])->whereNumber('ingredient')->name('destroy');
        });
        Route::patch('/ai/context/preferences', [AiContextController::class, 'preferences'])->name('ai.context.preferences');
        Route::put('/ai/context/{entry}', [AiContextController::class, 'update'])->whereNumber('entry')->name('ai.context.update');
        Route::delete('/ai/context/{entry}', [AiContextController::class, 'destroy'])->whereNumber('entry')->name('ai.context.destroy');
        Route::post('/auth/logout', [AuthenticationController::class, 'logout'])->name('auth.logout');
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::get('/profile/today-layout', [TodayLayoutController::class, 'show'])->name('profile.today-layout.show');
        Route::put('/profile/today-layout', [TodayLayoutController::class, 'update'])->name('profile.today-layout.update');
        Route::delete('/profile/today-layout', [TodayLayoutController::class, 'destroy'])->name('profile.today-layout.destroy');
        Route::post('/profile/password', [ProfileController::class, 'changePassword'])
            ->middleware('throttle:password-change')
            ->name('profile.password');
        Route::get('/profile/mcp', [McpAccessController::class, 'index'])->name('profile.mcp.index');
        Route::get('/profile/mcp/activity', [McpAccessController::class, 'activity'])->name('profile.mcp.activity');
        Route::patch('/profile/mcp/permissions', [McpAccessController::class, 'updatePermissions'])->middleware('throttle:member-manage')->name('profile.mcp.permissions.update');
        Route::post('/profile/mcp/tokens', [McpAccessController::class, 'store'])->middleware('throttle:member-manage')->name('profile.mcp.tokens.store');
        Route::delete('/profile/mcp/tokens/{token}', [McpAccessController::class, 'destroy'])->whereNumber('token')->name('profile.mcp.tokens.destroy');
        Route::post('/profile/mcp/actions/{preview}/approve', [McpAccessController::class, 'approve'])->whereUuid('preview')->name('profile.mcp.actions.approve');
        Route::post('/profile/mcp/actions/{preview}/reject', [McpAccessController::class, 'reject'])->whereUuid('preview')->name('profile.mcp.actions.reject');
        Route::post('/profile/mcp/actions/bulk', [McpAccessController::class, 'bulkDecide'])->name('profile.mcp.actions.bulk');
        Route::get('/modules', ModuleDiscoveryController::class)->name('modules.enabled');
        Route::get('/exports', [DataExportController::class, 'index'])->middleware('throttle:data-export')->name('exports.index');
        Route::get('/exports/{dataset}', [DataExportController::class, 'download'])
            ->where('dataset', '[a-z_]+')->middleware('throttle:data-export')->name('exports.download');

        Route::prefix('tracking')->name('tracking.')->group(function (): void {
            Route::get('/trackers', [TrackingController::class, 'index'])
                ->middleware('module.access:tracking,view')
                ->name('trackers.index');
            Route::post('/trackers', [TrackingController::class, 'store'])
                ->middleware('module.enabled:tracking')
                ->name('trackers.store');
            Route::get('/trackers/{tracker}', [TrackingController::class, 'show'])
                ->middleware('module.access:tracking,view')
                ->whereNumber('tracker')
                ->name('trackers.show');
            Route::put('/trackers/{tracker}', [TrackingController::class, 'update'])
                ->middleware('module.access:tracking,manage')
                ->whereNumber('tracker')
                ->name('trackers.update');
            Route::delete('/trackers/{tracker}', [TrackingController::class, 'destroy'])
                ->middleware('module.access:tracking,manage')
                ->whereNumber('tracker')
                ->name('trackers.destroy');
            Route::get('/trackers/{tracker}/entries', [TrackingController::class, 'entries'])
                ->middleware('module.access:tracking,view')
                ->whereNumber('tracker')
                ->name('entries.index');
            Route::post('/trackers/{tracker}/entries', [TrackingController::class, 'storeEntry'])
                ->middleware('module.access:tracking,create')
                ->whereNumber('tracker')
                ->name('entries.store');
            Route::post('/trackers/{tracker}/entries/attachment-preview', [TrackingController::class, 'previewEntryAttachment'])
                ->middleware('module.access:tracking,create')
                ->whereNumber('tracker')
                ->name('entries.attachment-preview');
            Route::get('/entries/{entry}/attachment', [TrackingController::class, 'entryAttachment'])
                ->middleware('module.access:tracking,view')
                ->whereNumber('entry')
                ->name('entries.attachment');
            Route::patch('/entries/{entry}', [TrackingController::class, 'updateEntry'])
                ->middleware('module.access:tracking,edit')
                ->whereNumber('entry')
                ->name('entries.update');
            Route::delete('/entries/{entry}', [TrackingController::class, 'destroyEntry'])
                ->middleware('module.access:tracking,edit')
                ->whereNumber('entry')
                ->name('entries.destroy');
        });

        Route::prefix('utilities')->name('utilities.')->group(function (): void {
            Route::get('/meters', [UtilitiesController::class, 'index'])
                ->middleware('module.access:utilities,view')
                ->name('meters.index');
            Route::post('/meters', [UtilitiesController::class, 'store'])
                ->middleware('module.enabled:utilities')
                ->name('meters.store');
            Route::get('/meters/{meter}', [UtilitiesController::class, 'show'])
                ->middleware('module.access:utilities,view')
                ->whereNumber('meter')
                ->name('meters.show');
            Route::patch('/meters/{meter}', [UtilitiesController::class, 'update'])
                ->middleware('module.access:utilities,manage')
                ->whereNumber('meter')
                ->name('meters.update');
            Route::get('/meters/{meter}/tariffs', [UtilitiesController::class, 'tariffs'])
                ->middleware('module.access:utilities,view')->whereNumber('meter')->name('tariffs.index');
            Route::post('/meters/{meter}/tariffs', [UtilitiesController::class, 'storeTariff'])
                ->middleware('module.access:utilities,create')->whereNumber('meter')->name('tariffs.store');
            Route::patch('/meters/{meter}/tariffs/{tariff}', [UtilitiesController::class, 'updateTariff'])
                ->middleware('module.access:utilities,edit')->whereNumber('meter')->whereNumber('tariff')->name('tariffs.update');
            Route::delete('/meters/{meter}/tariffs/{tariff}', [UtilitiesController::class, 'destroyTariff'])
                ->middleware('module.access:utilities,edit')->whereNumber('meter')->whereNumber('tariff')->name('tariffs.destroy');
            Route::get('/meters/{meter}/cost-summary', [UtilitiesController::class, 'costSummary'])
                ->middleware('module.access:utilities,view')->whereNumber('meter')->name('meters.cost-summary');
            Route::post('/meters/{meter}/readings', [UtilitiesController::class, 'storeReading'])
                ->middleware('module.access:utilities,create')
                ->whereNumber('meter')
                ->name('readings.store');
            Route::patch('/readings/{reading}', [UtilitiesController::class, 'correctReading'])
                ->middleware('module.access:utilities,edit')
                ->whereNumber('reading')
                ->name('readings.update');
            Route::delete('/readings/{reading}', [UtilitiesController::class, 'destroyReading'])
                ->middleware('module.access:utilities,edit')
                ->whereNumber('reading')
                ->name('readings.destroy');
            Route::get('/readings/{reading}/revisions', [UtilitiesController::class, 'revisions'])
                ->middleware('module.access:utilities,view')
                ->whereNumber('reading')
                ->name('readings.revisions');
            Route::get('/readings/{reading}/photo', [UtilitiesController::class, 'photo'])
                ->middleware('module.access:utilities,view')
                ->whereNumber('reading')
                ->name('readings.photo');
        });

        Route::prefix('vehicles')->name('vehicles.')->group(function (): void {
            Route::get('/', [VehiclesController::class, 'index'])
                ->middleware('module.access:vehicles,view')
                ->name('index');
            Route::get('/cost-comparison', [VehiclesController::class, 'costComparison'])
                ->middleware('module.access:vehicles,view')
                ->name('cost-comparison');
            Route::get('/{vehicle}/cost-summary', [VehiclesController::class, 'costSummary'])
                ->middleware('module.access:vehicles,view')
                ->whereNumber('vehicle')
                ->name('cost-summary');
            Route::post('/', [VehiclesController::class, 'store'])
                ->middleware('module.enabled:vehicles')
                ->name('store');
            Route::get('/{vehicle}/odometer-readings', [VehiclesController::class, 'odometerReadings'])
                ->middleware('module.access:vehicles,view')
                ->whereNumber('vehicle')
                ->name('odometer.index');
            Route::get('/{vehicle}/history/{type}', [VehiclesController::class, 'recordHistory'])
                ->middleware('module.access:vehicles,view')
                ->whereNumber('vehicle')
                ->whereIn('type', ['maintenance', 'insurance', 'costs'])
                ->name('history.index');
            Route::get('/{vehicle}', [VehiclesController::class, 'show'])
                ->middleware('module.access:vehicles,view')
                ->whereNumber('vehicle')
                ->name('show');
            Route::patch('/{vehicle}', [VehiclesController::class, 'update'])
                ->middleware('module.access:vehicles,manage')
                ->whereNumber('vehicle')
                ->name('update');
            Route::post('/{vehicle}/odometer-readings', [VehiclesController::class, 'storeOdometerReading'])
                ->middleware('module.access:vehicles,create')
                ->whereNumber('vehicle')
                ->name('odometer.store');
            Route::post('/{vehicle}/maintenance', [VehiclesController::class, 'storeMaintenance'])
                ->middleware('module.access:vehicles,create')
                ->whereNumber('vehicle')
                ->name('maintenance.store');
            Route::post('/{vehicle}/insurance', [VehiclesController::class, 'storeInsurance'])
                ->middleware('module.access:vehicles,create')
                ->whereNumber('vehicle')
                ->name('insurance.store');
            Route::post('/{vehicle}/costs', [VehiclesController::class, 'storeCost'])
                ->middleware('module.access:vehicles,create')
                ->whereNumber('vehicle')
                ->name('costs.store');
            Route::patch('/odometer-readings/{reading}', [VehiclesController::class, 'correctOdometerReading'])
                ->middleware('module.access:vehicles,edit')
                ->whereNumber('reading')
                ->name('odometer.update');
            Route::delete('/odometer-readings/{reading}', [VehiclesController::class, 'destroyOdometerReading'])
                ->middleware('module.access:vehicles,edit')
                ->whereNumber('reading')
                ->name('odometer.destroy');
            Route::get('/odometer-readings/{reading}/revisions', [VehiclesController::class, 'odometerRevisions'])
                ->middleware('module.access:vehicles,view')
                ->whereNumber('reading')
                ->name('odometer.revisions');
            Route::delete('/maintenance/{record}', [VehiclesController::class, 'destroyMaintenance'])
                ->middleware('module.access:vehicles,edit')->whereNumber('record')->name('maintenance.destroy');
            Route::delete('/insurance/{policy}', [VehiclesController::class, 'destroyInsurance'])
                ->middleware('module.access:vehicles,edit')->whereNumber('policy')->name('insurance.destroy');
            Route::patch('/costs/{cost}', [VehiclesController::class, 'updateCost'])
                ->middleware('module.access:vehicles,edit')->whereNumber('cost')->name('costs.update');
            Route::post('/costs/{cost}', [VehiclesController::class, 'updateCost'])
                ->middleware('module.access:vehicles,edit')->whereNumber('cost')->name('costs.update-upload');
            Route::get('/costs/{cost}/invoice', [VehiclesController::class, 'costInvoice'])
                ->middleware('module.access:vehicles,view')->whereNumber('cost')->name('costs.invoice');
            Route::delete('/costs/{cost}', [VehiclesController::class, 'destroyCost'])
                ->middleware('module.access:vehicles,edit')->whereNumber('cost')->name('costs.destroy');
        });

        Route::prefix('analytics')->name('analytics.')->group(function (): void {
            Route::get('/reports', [AnalyticsController::class, 'report'])
                ->middleware('module.access:analytics,view')->name('reports');
            Route::get('/catalog', [AnalyticsController::class, 'catalog'])
                ->middleware('module.access:analytics,view')->name('catalog');
            Route::get('/dashboard', [AnalyticsController::class, 'dashboard'])
                ->middleware('module.access:analytics,view')->name('dashboard');
            Route::post('/widgets', [AnalyticsController::class, 'store'])
                ->middleware(['module.access:analytics,create', 'throttle:30,1'])->name('widgets.store');
            Route::patch('/widgets/{widget}', [AnalyticsController::class, 'update'])
                ->middleware(['module.access:analytics,edit', 'throttle:30,1'])->whereNumber('widget')->name('widgets.update');
            Route::delete('/widgets/{widget}', [AnalyticsController::class, 'destroy'])
                ->middleware(['module.access:analytics,edit', 'throttle:30,1'])->whereNumber('widget')->name('widgets.destroy');
        });

        Route::prefix('receipts')->name('receipts.')->group(function (): void {
            Route::get('/', [ReceiptController::class, 'index'])
                ->middleware('module.access:receipts,view')->name('index');
            Route::get('/options', [ReceiptController::class, 'options'])
                ->middleware('module.access:receipts,create')->name('options');
            Route::get('/targets', [ReceiptController::class, 'targetOptions'])
                ->middleware('module.access:receipts,edit')->name('targets');
            Route::post('/preview', [ReceiptController::class, 'preview'])
                ->middleware(['module.access:receipts,create', 'throttle:10,1'])->name('preview');
            Route::post('/confirm', [ReceiptController::class, 'confirm'])
                ->middleware(['module.access:receipts,create', 'throttle:10,1'])->name('confirm');
            Route::patch('/{receipt}/sharing', [ReceiptController::class, 'updateSharing'])
                ->middleware('module.access:receipts,manage')->whereNumber('receipt')->name('sharing.update');
            Route::patch('/{receipt}/target', [ReceiptController::class, 'linkTarget'])
                ->middleware('module.access:receipts,edit')->whereNumber('receipt')->name('target.link');
            Route::post('/{receipt}/target', [ReceiptController::class, 'createTarget'])
                ->middleware('module.access:receipts,edit')->whereNumber('receipt')->name('target.create');
            Route::get('/{receipt}/preview', [ReceiptController::class, 'previewFile'])
                ->middleware('module.access:receipts,view')->whereNumber('receipt')->name('preview-file');
            Route::get('/{receipt}/file', [ReceiptController::class, 'file'])
                ->middleware('module.access:receipts,view')->whereNumber('receipt')->name('file');
            Route::delete('/{receipt}', [ReceiptController::class, 'destroy'])
                ->middleware('module.access:receipts,edit')->whereNumber('receipt')->name('destroy');
        });

        Route::prefix('ai')->name('ai.')->group(function (): void {
            Route::get('/assistant', [AssistantController::class, 'status'])->name('assistant.status');
            Route::post('/assistant', [AssistantController::class, 'ask'])
                ->middleware('throttle:assistant')
                ->name('assistant.ask');
        });

        Route::prefix('recipes')->name('recipes.')->group(function (): void {
            Route::post('/import-preview', [RecipesController::class, 'importPreview'])
                ->middleware(['module.enabled:recipes', 'throttle:10,1'])->name('import-preview');
            Route::get('/', [RecipesController::class, 'index'])
                ->middleware('module.access:recipes,view')->name('index');
            Route::post('/', [RecipesController::class, 'store'])
                ->middleware('module.enabled:recipes')->name('store');
            Route::get('/{recipe}', [RecipesController::class, 'show'])
                ->middleware('module.access:recipes,view')->whereNumber('recipe')->name('show');
            Route::post('/{recipe}/cook/preview', [RecipesController::class, 'previewCook'])
                ->middleware(['module.access:recipes,view', 'throttle:30,1'])->whereNumber('recipe')->name('cook.preview');
            Route::post('/{recipe}/cook', [RecipesController::class, 'cook'])
                ->middleware(['module.access:recipes,view', 'throttle:30,1'])->whereNumber('recipe')->name('cook');
            Route::patch('/{recipe}', [RecipesController::class, 'update'])
                ->middleware('module.enabled:recipes')->whereNumber('recipe')->name('update');
            Route::delete('/{recipe}', [RecipesController::class, 'destroy'])
                ->middleware('module.enabled:recipes')->whereNumber('recipe')->name('destroy');
            Route::put('/{recipe}/favorite', [RecipesController::class, 'favorite'])
                ->middleware('module.access:recipes,view')->whereNumber('recipe')->name('favorite');
            Route::delete('/{recipe}/favorite', [RecipesController::class, 'unfavorite'])
                ->middleware('module.access:recipes,view')->whereNumber('recipe')->name('unfavorite');
            Route::get('/{recipe}/photo', [RecipesController::class, 'photo'])
                ->middleware('module.access:recipes,view')->whereNumber('recipe')->name('photo');
        });

        Route::prefix('meal-planning')->name('meal-planning.')->group(function (): void {
            Route::get('/', [MealPlanningController::class, 'week'])
                ->middleware('module.access:meal_planning,view')->name('week');
            Route::post('/copy-previous-week', [MealPlanningController::class, 'copyPreviousWeek'])
                ->middleware('module.access:meal_planning,create')->name('week.copy-previous');
            Route::post('/slots', [MealPlanningController::class, 'store'])
                ->middleware('module.enabled:meal_planning')->name('slots.store');
            Route::patch('/slots/{slot}', [MealPlanningController::class, 'update'])
                ->middleware('module.enabled:meal_planning')->whereNumber('slot')->name('slots.update');
            Route::delete('/slots/{slot}', [MealPlanningController::class, 'destroy'])
                ->middleware('module.enabled:meal_planning')->whereNumber('slot')->name('slots.destroy');
        });

        Route::prefix('pantry')->name('pantry.')->group(function (): void {
            Route::get('/', [PantryController::class, 'index'])
                ->middleware('module.access:pantry,view')->name('index');
            Route::post('/', [PantryController::class, 'store'])
                ->middleware('module.enabled:pantry')->name('store');
            Route::post('/{item}/shopping-suggestion', [PantryController::class, 'suggestShoppingItem'])
                ->middleware('module.enabled:pantry')->whereNumber('item')->name('shopping-suggestion');
            Route::get('/{item}/movements', [PantryController::class, 'movements'])
                ->middleware('module.access:pantry,view')->whereNumber('item')->name('movements.index');
            Route::patch('/{item}', [PantryController::class, 'update'])
                ->middleware('module.enabled:pantry')->whereNumber('item')->name('update');
            Route::delete('/{item}', [PantryController::class, 'destroy'])
                ->middleware('module.enabled:pantry')->whereNumber('item')->name('destroy');
            Route::post('/{item}/adjustments', [PantryController::class, 'adjust'])
                ->middleware('module.enabled:pantry')->whereNumber('item')->name('adjustments.store');
        });

        Route::prefix('shopping')->name('shopping.')->group(function (): void {
            Route::post('/lists/{list}/meal-suggestions', [ShoppingController::class, 'mealSuggestions'])
                ->middleware('module.enabled:shopping')->whereNumber('list')->name('lists.meal-suggestions.preview');
            Route::post('/lists/{list}/meal-suggestions/import', [ShoppingController::class, 'importMealSuggestions'])
                ->middleware('module.enabled:shopping')->whereNumber('list')->name('lists.meal-suggestions.import');
            Route::get('/lists', [ShoppingController::class, 'index'])
                ->middleware('module.access:shopping,view')->name('lists.index');
            Route::post('/lists', [ShoppingController::class, 'storeList'])
                ->middleware('module.enabled:shopping')->name('lists.store');
            Route::get('/lists/{list}', [ShoppingController::class, 'show'])
                ->middleware('module.access:shopping,view')->whereNumber('list')->name('lists.show');
            Route::patch('/lists/{list}', [ShoppingController::class, 'updateList'])
                ->middleware('module.enabled:shopping')->whereNumber('list')->name('lists.update');
            Route::get('/lists/{list}/history', [ShoppingController::class, 'history'])
                ->middleware('module.access:shopping,view')->whereNumber('list')->name('lists.history');
            Route::post('/lists/{list}/items', [ShoppingController::class, 'storeItem'])
                ->middleware('module.enabled:shopping')->whereNumber('list')->name('items.store');
            Route::patch('/items/{item}', [ShoppingController::class, 'updateItem'])
                ->middleware('module.enabled:shopping')->whereNumber('item')->name('items.update');
            Route::patch('/items/{item}/checked', [ShoppingController::class, 'setChecked'])
                ->middleware('module.enabled:shopping')->whereNumber('item')->name('items.checked');
            Route::post('/items/{item}/pantry-receipt', [ShoppingController::class, 'receiveCheckedItem'])
                ->middleware('module.enabled:shopping')->whereNumber('item')->name('items.pantry-receipt');
            Route::post('/items/{item}/move', [ShoppingController::class, 'moveItem'])
                ->middleware('module.enabled:shopping')->whereNumber('item')->name('items.move');
            Route::delete('/items/{item}', [ShoppingController::class, 'deleteItem'])
                ->middleware('module.enabled:shopping')->whereNumber('item')->name('items.destroy');
            Route::post('/items/{item}/restore', [ShoppingController::class, 'restoreItem'])
                ->middleware('module.enabled:shopping')->whereNumber('item')->name('items.restore');
        });

        Route::prefix('tasks')->name('tasks.')->group(function (): void {
            Route::get('/assignees', [HouseholdTaskController::class, 'assignees'])
                ->middleware('module.access:tasks,manage')->name('assignees.index');
            Route::get('/', [HouseholdTaskController::class, 'index'])
                ->middleware('module.access:tasks,view')->name('index');
            Route::post('/', [HouseholdTaskController::class, 'store'])
                ->middleware('module.enabled:tasks')->name('store');
            Route::get('/{task}/history', [HouseholdTaskController::class, 'history'])
                ->middleware('module.access:tasks,view')->whereNumber('task')->name('history');
            Route::patch('/{task}', [HouseholdTaskController::class, 'update'])
                ->middleware('module.enabled:tasks')->whereNumber('task')->name('update');
            Route::post('/{task}/complete', [HouseholdTaskController::class, 'complete'])
                ->middleware('module.enabled:tasks')->whereNumber('task')->name('complete');
            Route::post('/{task}/checklist-items', [HouseholdTaskController::class, 'addChecklistItem'])
                ->middleware('module.enabled:tasks')->whereNumber('task')->name('checklist-items.store');
            Route::patch('/{task}/checklist-items/order', [HouseholdTaskController::class, 'reorderChecklistItems'])
                ->middleware('module.enabled:tasks')->whereNumber('task')->name('checklist-items.order');
            Route::patch('/{task}/checklist-items/{item}/completion', [HouseholdTaskController::class, 'completeChecklistItem'])
                ->middleware('module.enabled:tasks')->whereNumber('task')->whereNumber('item')->name('checklist-items.completion');
            Route::patch('/{task}/checklist-items/{item}', [HouseholdTaskController::class, 'updateChecklistItem'])
                ->middleware('module.enabled:tasks')->whereNumber('task')->whereNumber('item')->name('checklist-items.update');
            Route::delete('/{task}/checklist-items/{item}', [HouseholdTaskController::class, 'deleteChecklistItem'])
                ->middleware('module.enabled:tasks')->whereNumber('task')->whereNumber('item')->name('checklist-items.destroy');
            Route::delete('/{task}', [HouseholdTaskController::class, 'destroy'])
                ->middleware('module.enabled:tasks')->whereNumber('task')->name('destroy');
        });

        Route::middleware('active-admin')->prefix('admin')->name('admin.')->group(function (): void {
            Route::get('/settings', [AdminSettingsController::class, 'show'])->name('settings.show');
            Route::patch('/settings', [AdminSettingsController::class, 'update'])
                ->middleware('throttle:module-manage')
                ->name('settings.update');
            Route::patch('/settings/mcp-activity-retention', [AdminSettingsController::class, 'updateMcpActivityRetention'])->middleware('throttle:module-manage')->name('settings.mcp-activity-retention.update');
            Route::patch('/settings/network-access', [AdminSettingsController::class, 'updateNetworkAccess'])
                ->middleware('throttle:module-manage')
                ->name('settings.network-access.update');
            Route::patch('/settings/measurement-units', [AdminSettingsController::class, 'updateMeasurementUnits'])
                ->middleware('throttle:module-manage')
                ->name('settings.measurement-units.update');
            Route::get('/modules', [AdminModuleController::class, 'index'])->name('modules.index');
            Route::patch('/modules/{moduleKey}', [AdminModuleController::class, 'update'])
                ->middleware('throttle:module-manage')
                ->where('moduleKey', '[a-z][a-z0-9_]{0,63}')
                ->name('modules.update');
            Route::get('/members', [AdminMemberController::class, 'index'])->name('members.index');
            Route::get('/members/{member}/module-permissions', [AdminMemberModulePermissionController::class, 'index'])
                ->whereNumber('member')
                ->name('members.module-permissions.index');
            Route::put('/members/{member}/module-permissions/{moduleKey}', [AdminMemberModulePermissionController::class, 'update'])
                ->middleware('throttle:member-manage')
                ->whereNumber('member')
                ->where('moduleKey', '[a-z][a-z0-9_]{0,63}')
                ->name('members.module-permissions.update');
            Route::patch('/members/{member}', [AdminMemberController::class, 'update'])
                ->middleware('throttle:member-manage')
                ->whereNumber('member')
                ->name('members.update');
            Route::delete('/members/{member}', [AdminMemberController::class, 'destroy'])
                ->middleware('throttle:member-manage')
                ->whereNumber('member')
                ->name('members.destroy');
            Route::get('/member-audit', AdminMemberAuditController::class)->name('members.audit');

            Route::get('/invitations', [AdminInvitationController::class, 'index'])->name('invitations.index');
            Route::post('/invitations', [AdminInvitationController::class, 'store'])
                ->middleware('throttle:invitation-send')
                ->name('invitations.store');
            Route::post('/invitations/{invitation}/resend', [AdminInvitationController::class, 'resend'])
                ->middleware('throttle:invitation-send')
                ->whereNumber('invitation')
                ->name('invitations.resend');
            Route::delete('/invitations/{invitation}', [AdminInvitationController::class, 'destroy'])
                ->whereNumber('invitation')
                ->name('invitations.destroy');
        });
    });
});
