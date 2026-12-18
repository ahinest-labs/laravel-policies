<?php

declare(strict_types=1);

use Ahinest\LaravelPolicies\Http\Controllers\PdfController;
use Ahinest\LaravelPolicies\Http\Controllers\PolicyController;
use Illuminate\Support\Facades\Route;

Route::prefix(config('policies.web.prefix'))
    ->middleware(config('policies.web.middleware'))
    ->name('policies.')
    ->where(['code' => '[A-Za-z0-9_~-]+', 'locale' => '[A-Za-z0-9_-]+'])
    ->group(static function (): void {
        Route::get('/', [PolicyController::class, 'index'])->name('index');
        Route::get('{code}/{locale}', [PolicyController::class, 'show'])->name('show');
        Route::get('{code}/{locale}/pdf', [PdfController::class, 'inline'])->name('pdf');
        Route::get('{code}/{locale}/download', [PdfController::class, 'download'])->name('download');
    });
