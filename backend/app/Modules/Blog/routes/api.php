<?php

declare(strict_types=1);

use App\Modules\Blog\Http\Controllers\BlogPostController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['hub.auth', 'user.type:staff'])->group(function (): void {
    Route::get('blog-posts', [BlogPostController::class, 'index'])->middleware('permission:blog.post.view')->name('blog-posts.index');
    Route::post('blog-posts', [BlogPostController::class, 'store'])->middleware(['permission:blog.post.manage', 'idempotency:optional'])->name('blog-posts.store');
    Route::get('blog-posts/{id}', [BlogPostController::class, 'show'])->whereUuid('id')->middleware('permission:blog.post.view')->name('blog-posts.show');
    Route::patch('blog-posts/{id}', [BlogPostController::class, 'update'])->whereUuid('id')->middleware('permission:blog.post.manage')->name('blog-posts.update');
    Route::delete('blog-posts/{id}', [BlogPostController::class, 'destroy'])->whereUuid('id')->middleware('permission:blog.post.manage')->name('blog-posts.destroy');
});
