<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DriverController;
use App\Http\Controllers\Api\V1\LoadController;
use App\Http\Controllers\Api\V1\LoyaltyController;
use App\Http\Controllers\Api\V1\NewsController;
use App\Http\Controllers\Api\V1\TripController;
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
    Route::put('me/driver/country', [DriverController::class, 'country'])->name('driver.country');
    Route::put('me/driver/personal', [DriverController::class, 'personal'])->name('driver.personal');
    Route::put('me/driver/truck', [DriverController::class, 'truck'])->name('driver.truck');
    Route::put('me/driver/work', [DriverController::class, 'work'])->name('driver.work');
    Route::post('me/driver/documents/{document}', [DriverController::class, 'document'])->middleware('throttle:40,60,photos')->name('driver.document');
    Route::put('me/driver/readings/{document}', [DriverController::class, 'reading'])->name('driver.reading');
    Route::post('me/driver/submit', [DriverController::class, 'submit'])->name('driver.submit');
    Route::put('me/driver/pay', [DriverController::class, 'pay'])->middleware('throttle:20,60,pay')->name('driver.pay');
    Route::put('me/driver/availability', [DriverController::class, 'availability'])->name('driver.availability');

    // Loads and trips (ADR 0012).
    Route::get('loads', [LoadController::class, 'index'])->name('loads');
    Route::get('loads/{number}', [LoadController::class, 'show'])->whereNumber('number')->name('loads.show');
    Route::post('loads/{number}/place', [LoadController::class, 'take'])->whereNumber('number')->name('loads.take');
    Route::delete('loads/{number}/place', [LoadController::class, 'leave'])->whereNumber('number')->name('loads.leave');
    Route::post('loads/{number}/wait', [LoadController::class, 'wait'])->whereNumber('number')->name('loads.wait');
    Route::get('me/trip', [TripController::class, 'current'])->name('trip');
    Route::get('me/trips', [TripController::class, 'history'])->name('trips');
    Route::post('me/trips/{tracking}/steps', [TripController::class, 'step'])->name('trip.step');
    Route::post('me/trips/{tracking}/papers/{paper}', [TripController::class, 'paper'])->middleware('throttle:40,60,photos')->name('trip.paper');
    Route::post('me/trips/{tracking}/position', [TripController::class, 'locate'])->middleware('throttle:60,60,positions')->name('trip.position');

    // Points and rewards (ADR 0017).
    Route::get('me/loyalty', [LoyaltyController::class, 'show'])->name('loyalty');
    Route::post('me/loyalty/requests', [LoyaltyController::class, 'choose'])->name('loyalty.choose');
    Route::delete('me/loyalty/requests/{choice}', [LoyaltyController::class, 'cancel'])->whereNumber('choice')->name('loyalty.cancel');

    // News, and notifications on the phone (ADR 0015).
    Route::get('me/news', [NewsController::class, 'index'])->name('news');
    Route::post('me/news/read', [NewsController::class, 'read'])->name('news.read');
    Route::post('me/push', [NewsController::class, 'subscribe'])->name('push.subscribe');
    Route::delete('me/push', [NewsController::class, 'unsubscribe'])->name('push.unsubscribe');
});
