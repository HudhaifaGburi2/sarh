<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DriverController;
use App\Http\Middleware\EnsurePhoneUser;
use Illuminate\Support\Facades\Route;

/*
| /api/v1, the driver app's API (ADR 0009; described in docs/api/openapi.json). Our own
| screens sign in with the site's session cookie and send the XSRF-TOKEN cookie back, so
| the group is "web". Partner systems will get tokens when there is a partner to connect.
*/
Route::post('auth/otp', [AuthController::class, 'requestCode'])->name('auth.otp');
Route::post('auth/verify', [AuthController::class, 'verify'])->middleware('throttle:30,1')->name('auth.verify');
Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

Route::middleware([EnsurePhoneUser::class, 'throttle:120,1'])->group(function (): void {
    Route::get('me', [DriverController::class, 'show'])->name('me');
    Route::get('driver/options', [DriverController::class, 'options'])->name('driver.options');
    Route::put('me/driver/personal', [DriverController::class, 'personal'])->name('driver.personal');
    Route::put('me/driver/truck', [DriverController::class, 'truck'])->name('driver.truck');
    Route::put('me/driver/work', [DriverController::class, 'work'])->name('driver.work');
    Route::post('me/driver/documents/{document}', [DriverController::class, 'document'])->name('driver.document');
    Route::put('me/driver/readings/{document}', [DriverController::class, 'reading'])->name('driver.reading');
    Route::post('me/driver/submit', [DriverController::class, 'submit'])->name('driver.submit');
    Route::put('me/driver/availability', [DriverController::class, 'availability'])->name('driver.availability');
});
