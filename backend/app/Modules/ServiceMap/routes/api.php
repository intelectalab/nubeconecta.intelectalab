<?php

declare(strict_types=1);

use App\Modules\ServiceMap\Http\Controllers\CustomerServiceMapController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['hub.auth', 'user.type:staff'])->group(function (): void {
    Route::get('customers/{id}/service-map', [CustomerServiceMapController::class, 'show'])
        ->whereUuid('id')->middleware('permission:service_map.client_project.view')->name('customers.service-map');
});
