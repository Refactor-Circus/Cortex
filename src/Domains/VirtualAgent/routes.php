<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Controllers\AgentSearchController;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Controllers\ProviderController;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Controllers\RunnableAgentController;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Controllers\SettingsSummaryController;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Controllers\VirtualAgentController;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Controllers\VirtualAgentRunController;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Controllers\VirtualAgentVersionController;

// `{agent}` is a slug the request resolves within the owner it names
// (`owner_type` / `owner_id`), or among unowned agents without one; it is
// never bound to a model by the router, which would look it up unscoped.
Route::get('virtual-agents', [VirtualAgentController::class, 'index'])->name('virtual-agents.index');
Route::post('virtual-agents', [VirtualAgentController::class, 'store'])->name('virtual-agents.store');
Route::get('virtual-agents/{agent}', [VirtualAgentController::class, 'show'])->name('virtual-agents.show');
Route::patch('virtual-agents/{agent}', [VirtualAgentController::class, 'update'])->name('virtual-agents.update');
Route::delete('virtual-agents/{agent}', [VirtualAgentController::class, 'destroy'])->name('virtual-agents.destroy');

Route::post('virtual-agents/{agent}/run', [VirtualAgentRunController::class, 'store'])->name('virtual-agents.run');

Route::get('virtual-agents/{agent}/versions', [VirtualAgentVersionController::class, 'index'])->name('virtual-agents.versions.index');
Route::post('virtual-agents/{agent}/versions', [VirtualAgentVersionController::class, 'store'])->name('virtual-agents.versions.store');
Route::get('virtual-agents/{agent}/versions/{version}', [VirtualAgentVersionController::class, 'show'])
    ->whereNumber('version')->name('virtual-agents.versions.show');
Route::post('virtual-agents/{agent}/versions/{version}/publish', [VirtualAgentVersionController::class, 'publish'])
    ->whereNumber('version')->name('virtual-agents.versions.publish');

Route::get('providers', [ProviderController::class, 'index'])->name('providers.index');

Route::get('search', [AgentSearchController::class, 'index'])->name('search.index');

Route::get('runnable-agents', [RunnableAgentController::class, 'index'])->name('runnable-agents.index');

Route::get('settings-summary', [SettingsSummaryController::class, 'show'])->name('settings-summary.show');
