<?php

use App\Http\Controllers\Api\VerificationCodeController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
Route::prefix('v1')->middleware('throttle:2,1')->name('api.v1.')->group(function () {
    Route::middleware('throttle:2,1')->group(function () {
        Route::post('verificationCodes/store', [VerificationCodeController::class, 'store'])->name('verificationCodes.store');
        Route::post('users/create',[UserController::class,'store'])->name('users.store');
    });
    Route::middleware('throttle:60,1')->group(function () {

    });
});
//Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
//    return $request->user();
//});
