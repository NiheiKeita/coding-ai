<?php

use App\Http\Controllers\ChatController;
use App\Http\Controllers\RepositoryController;
use App\Http\Controllers\WatchController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    // チャット
    Route::get('chat', [ChatController::class, 'index'])->name('chat.index');
    Route::post('chat', [ChatController::class, 'store'])->name('chat.store');
    Route::get('chat/{conversation}', [ChatController::class, 'index'])->name('chat.show');
    Route::post('chat/{conversation}/messages', [ChatController::class, 'message'])->name('chat.message');

    // ウォッチ（稼働状況ライブ表示）
    Route::get('watch', [WatchController::class, 'index'])->name('watch.index');

    // リポジトリ管理
    Route::get('repositories', [RepositoryController::class, 'index'])->name('repositories.index');
    Route::post('repositories', [RepositoryController::class, 'store'])->name('repositories.store');
    Route::put('repositories/{repository}', [RepositoryController::class, 'update'])->name('repositories.update');
    Route::delete('repositories/{repository}', [RepositoryController::class, 'destroy'])->name('repositories.destroy');
});

require __DIR__.'/settings.php';
