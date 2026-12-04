<?php

use App\Http\Controllers\Auth\SessionController;
use App\Enums\AdminCatalog;
use App\Http\Controllers\Admin\CatalogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Notifications\ChannelController;
use App\Http\Controllers\Notifications\NotificationController;
use App\Http\Controllers\Tickets\TicketAttachmentController;
use App\Http\Controllers\Tickets\TicketController;
use App\Http\Controllers\Tickets\TicketOptionsController;
use App\Http\Controllers\Tickets\TicketTimelineController;
use App\Http\Controllers\Tickets\TicketWorkflowController;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\RequireSpaSession;
use App\Models\Ticket;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('login', [SessionController::class, 'login'])
        ->middleware([RequireSpaSession::class, 'throttle:20,1']);

    Route::middleware(['auth:sanctum', RequireSpaSession::class])->group(function () {
        Route::get('me', [SessionController::class, 'me'])
            ->middleware(EnsureActiveUser::class);
        Route::post('logout', [SessionController::class, 'logout']);
    });
});

Route::middleware(['auth:sanctum', RequireSpaSession::class, EnsureActiveUser::class])
    ->prefix('admin/{catalog}')->whereIn('catalog', array_column(AdminCatalog::cases(), 'value'))
    ->middleware(['can:administer', 'cache.headers:private;no_store'])->group(function () {
        Route::get('/', [CatalogController::class, 'index']);
        Route::get('{id}', [CatalogController::class, 'show'])->whereNumber('id');
        Route::post('/', [CatalogController::class, 'save']);
        Route::patch('{id}', [CatalogController::class, 'save'])->whereNumber('id');
        Route::post('{id}/password', [CatalogController::class, 'save'])->whereNumber('id')
            ->where('catalog', 'users')->middleware('throttle:10,1')->name('admin.password');
    });

Route::middleware(['auth:sanctum', RequireSpaSession::class, EnsureActiveUser::class])
    ->group(function () {
        Route::prefix('dashboard/{scope}')->whereIn('scope', ['personal', 'department', 'global'])
            ->middleware('cache.headers:private;no_store')
            ->can('viewDashboard', [Ticket::class, 'scope'])->group(function () {
                Route::get('summary', [DashboardController::class, 'summary']);
                Route::get('history', [DashboardController::class, 'history']);
            });
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::patch('notifications/read-all', [NotificationController::class, 'read']);
        Route::patch('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification');
        Route::get('realtime/channel', [ChannelController::class, 'show']);
        Route::post('broadcasting/auth', [ChannelController::class, 'authorizeChannel']);
    });

Route::middleware(['auth:sanctum', RequireSpaSession::class, EnsureActiveUser::class])
    ->prefix('tickets')->name('tickets.')->group(function () {
        Route::get('/', [TicketController::class, 'index'])->can('viewAny', Ticket::class)->name('index');
        Route::post('/', [TicketController::class, 'store'])->can('create', Ticket::class)->name('store');
        Route::get('options/filters', [TicketOptionsController::class, 'filters'])->can('viewAny', Ticket::class)->name('options.filters');
        Route::get('options/filters/{field}', [TicketOptionsController::class, 'filterValues'])->can('viewAny', Ticket::class)->name('options.filter-values');
        Route::get('options/departments', [TicketOptionsController::class, 'departments'])->can('create', Ticket::class)->name('options.departments');
        Route::get('options/categories', [TicketOptionsController::class, 'destinationCategories'])->can('create', Ticket::class)->name('options.categories');

        Route::prefix('{ticket}')->whereUlid('ticket')->group(function () {
            Route::get('/', [TicketController::class, 'show'])->name('show');
            Route::get('messages', [TicketTimelineController::class, 'messages'])->name('messages.index');
            Route::post('messages', [TicketTimelineController::class, 'store'])->can('comment', 'ticket')->name('messages.store');
            Route::get('activities', [TicketTimelineController::class, 'activities'])->name('activities.index');
            Route::get('attachments', [TicketAttachmentController::class, 'index'])->name('attachments.index');
            Route::post('attachments', [TicketAttachmentController::class, 'store'])->middleware('throttle:attachment-uploads')->can('attach', 'ticket')->name('attachments.store');
            Route::get('attachments/{attachment}/download', [TicketAttachmentController::class, 'download'])->whereUuid('attachment')->name('attachments.download');
            Route::post('claim', [TicketWorkflowController::class, 'claim'])->can('claim', 'ticket')->name('claim');
            Route::patch('assignment', [TicketWorkflowController::class, 'assign'])->can('assign', 'ticket')->name('assign');
            Route::delete('assignment', [TicketWorkflowController::class, 'unassign'])->can('assign', 'ticket')->name('unassign');
            Route::patch('status', [TicketWorkflowController::class, 'status'])->can('changeStatus', 'ticket')->name('status');
            Route::patch('priority', [TicketWorkflowController::class, 'priority'])->can('changePriority', 'ticket')->name('priority');
            Route::patch('category', [TicketWorkflowController::class, 'category'])->can('reclassify', 'ticket')->name('category');
            Route::post('transfer', [TicketWorkflowController::class, 'transfer'])->can('transfer', 'ticket')->name('transfer');
            Route::post('close', [TicketWorkflowController::class, 'close'])->can('close', 'ticket')->name('close');
            Route::post('reopen', [TicketWorkflowController::class, 'reopen'])->can('reopen', 'ticket')->name('reopen');
            Route::get('options/transfer-departments', [TicketOptionsController::class, 'departments'])->can('transfer', 'ticket')->name('transfer.departments');
            Route::get('options/transfer-categories', [TicketOptionsController::class, 'destinationCategories'])->can('transfer', 'ticket')->name('transfer.categories');
            Route::get('options/categories', [TicketOptionsController::class, 'currentCategories'])->can('reclassify', 'ticket')->name('reclassify.categories');
            Route::get('options/assignees', [TicketOptionsController::class, 'assignees'])->can('assign', 'ticket')->name('assignment.assignees');
        });
    });
