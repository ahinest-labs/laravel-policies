<?php

declare(strict_types=1);

use Ahinest\LaravelPolicies\Http\Api\Controllers\AdminPolicyController;
use Ahinest\LaravelPolicies\Http\Api\Controllers\AdminVersionController;
use Ahinest\LaravelPolicies\Http\Api\Controllers\DecisionController;
use Ahinest\LaravelPolicies\Http\Api\Controllers\PublicController;
use Ahinest\LaravelPolicies\Http\Api\Middleware\ApiResponse;
use Ahinest\LaravelPolicies\Http\Api\Middleware\RequireSubject;
use Illuminate\Support\Facades\Route;

Route::prefix(config('policies.api.prefix'))
    ->middleware(ApiResponse::class)
    ->name('policies.api.')
    ->where(['id' => '[1-9][0-9]{0,18}', 'code' => '[A-Za-z0-9_~-]+', 'locale' => '[A-Za-z]{2,3}(?:[-_][A-Za-z0-9]{2,4})?'])
    ->group(static function (): void {
        if (config('policies.api.admin.enabled') === true) {
            Route::middleware(config('policies.api.admin.middleware'))->group(static function (): void {
                Route::get('admin/policies', [AdminPolicyController::class, 'index'])->name('admin.policies.index')
                    ->middleware(RequireSubject::class . ':policies.view');
                Route::post('admin/policies', [AdminPolicyController::class, 'store'])->name('admin.policies.store')
                    ->middleware(RequireSubject::class . ':policies.create');
                Route::get('admin/policies/{id}', [AdminPolicyController::class, 'show'])->name('admin.policies.show')
                    ->middleware(RequireSubject::class . ':policies.view');
                Route::patch('admin/policies/{id}', [AdminPolicyController::class, 'update'])->name('admin.policies.update')
                    ->middleware(RequireSubject::class . ':policies.update');
                Route::delete('admin/policies/{id}', [AdminPolicyController::class, 'destroy'])->name('admin.policies.destroy')
                    ->middleware(RequireSubject::class . ':policies.delete');
                Route::post('admin/policies/{id}/restore', [AdminPolicyController::class, 'restore'])->name('admin.policies.restore')
                    ->middleware(RequireSubject::class . ':policies.delete');
                Route::get('admin/policies/{id}/versions', [AdminVersionController::class, 'index'])->name('admin.versions.index')
                    ->middleware(RequireSubject::class . ':policies.versions.view');
                Route::post('admin/policies/{id}/versions', [AdminVersionController::class, 'store'])->name('admin.versions.store')
                    ->middleware(RequireSubject::class . ':policies.versions.manage');
                Route::get('admin/versions/{id}', [AdminVersionController::class, 'show'])->name('admin.versions.show')
                    ->middleware(RequireSubject::class . ':policies.versions.view');
                Route::post('admin/versions/{id}/document', [AdminVersionController::class, 'replace'])->name('admin.versions.replace')
                    ->middleware(RequireSubject::class . ':policies.versions.manage');
                Route::get('admin/versions/{id}/download', [AdminVersionController::class, 'download'])->name('admin.versions.download')
                    ->middleware(RequireSubject::class . ':policies.versions.view');
                Route::delete('admin/versions/{id}', [AdminVersionController::class, 'destroy'])->name('admin.versions.destroy')
                    ->middleware(RequireSubject::class . ':policies.versions.manage');
                Route::post('admin/versions/{id}/publish', [AdminVersionController::class, 'publish'])->name('admin.versions.publish')
                    ->middleware(RequireSubject::class . ':policies.versions.publish');
                Route::post('admin/versions/{id}/archive', [AdminVersionController::class, 'archive'])->name('admin.versions.archive')
                    ->middleware(RequireSubject::class . ':policies.versions.publish');
                Route::post('admin/versions/{id}/withdraw', [AdminVersionController::class, 'withdraw'])->name('admin.versions.withdraw')
                    ->middleware(RequireSubject::class . ':policies.versions.publish');
                Route::get('admin/versions/{id}/verify', [AdminVersionController::class, 'verify'])->name('admin.versions.verify')
                    ->middleware(RequireSubject::class . ':policies.versions.view');
            });
        }

        if (config('policies.api.acceptances.enabled') === true) {
            Route::middleware([...config('policies.api.acceptances.middleware'), RequireSubject::class])->group(static function (): void {
                Route::get('me/pending', [DecisionController::class, 'pending'])->name('me.pending');
                Route::get('me/history', [DecisionController::class, 'history'])->name('me.history');
                Route::get('me/versions/{id}', [DecisionController::class, 'show'])->name('me.versions.show');
                Route::post('me/versions/{id}/accept', [DecisionController::class, 'accept'])->name('me.versions.accept');
                Route::post('me/versions/{id}/decline', [DecisionController::class, 'decline'])->name('me.versions.decline');
                Route::post('me/versions/{id}/withdraw', [DecisionController::class, 'withdraw'])->name('me.versions.withdraw');
            });
        }

        if (config('policies.api.public.enabled') === true) {
            Route::middleware(config('policies.api.public.middleware'))->group(static function (): void {
                Route::get('/', [PublicController::class, 'index'])->name('index');
                Route::get('versions/{id}/pdf', [PublicController::class, 'pdf'])->name('pdf');
                Route::get('versions/{id}/download', [PublicController::class, 'download'])->name('download');
                Route::get('{code}/{locale}', [PublicController::class, 'show'])->name('show');
            });
        }
    });
