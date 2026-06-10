<?php
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\ChannelController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\NoteController;
use App\Http\Controllers\Api\CommentController;

use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::apiResource('users', UserController::class);
    Route::post('user/{user}/config', [UserController::class, 'config']);
    Route::post('notifications/read', [UserController::class, 'markNotificationAsRead']);
    Route::post('notifications/clear', [UserController::class, 'markAllAsRead']);
    Route::get('user/{user}/report', [UserController::class, 'report']);
    Route::apiResource('customers', CustomerController::class);
    Route::post('customers/{customer}/archive', [CustomerController::class, 'archive']);
    Route::apiResource('channels', ChannelController::class);
    Route::apiResource('customers.notes', NoteController::class)->shallow()->except(['update']);

       // CRUD note (index, show, update, destroy)
    Route::apiResource('notes', NoteController::class)->except(['store', 'update']);
    Route::post('notes/{note}', [NoteController::class, 'update']);
    Route::post('notes/{note}/archive', [NoteController::class, 'archive']);
    Route::post('notes/{note}/pin', [NoteController::class, 'pin']);
    Route::post('customers/{customer}/notes',[NoteController::class, 'store']);
    Route::get('customers/{customer}/notes',[NoteController::class, 'getByCustomer']);
    // Comments routes
    Route::get('/comments/{comment}', [CommentController::class, 'show']);
    Route::post('/comments/{note}', [CommentController::class, 'store']);

    // Message routes
    Route::prefix('messages')->group(function () {
        // Channel messages
        Route::get('/channel/{channel}', [MessageController::class, 'channelMessages']);
        Route::post('/channel/{channel}', [MessageController::class, 'storeChannelMessage']);

        // Direct messages
        Route::get('/direct/{recipient}', [MessageController::class, 'directMessages']);
        Route::post('/direct/{recipient}', [MessageController::class, 'storeDirectMessage']);

        // Conversations
        Route::get('/conversations', [MessageController::class, 'conversations']);
       
        Route::get('/notifications', [MessageController::class, 'notifications']);

        // Message actions
        Route::put('/{message}', [MessageController::class, 'update']);
        Route::delete('/{message}', [MessageController::class, 'destroy']);
        Route::post('/{message}/read', [MessageController::class, 'markAsRead']);
    });
});
Route::middleware(['auth:sanctum', 'role:supervisor|manager'])->group(function () {
    Route::put('/update_role', [UserController::class, 'update_role']);
});
Route::middleware(['auth:sanctum', 'role:supervisor'])->group(function () {
    Route::post('/store_manager', [UserController::class, 'store_manager']);
    Route::put('/update_role_manager', [UserController::class, 'update_role_manager']);
    Route::put('/update_archived/{user}', [UserController::class, 'update_archived']);

});
