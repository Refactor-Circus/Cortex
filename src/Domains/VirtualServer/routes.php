<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Controllers\VirtualServerController;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Controllers\VirtualServerVersionController;

// The virtual server management routes (`cortex.virtual-servers.*`), loaded
// inside Cortex's API route group. `{server}` is a slug the request resolves
// within the owner it names (`owner_type` / `owner_id`), or among unowned
// servers without one; it is never bound to a model by the router, which
// would look it up unscoped. The MCP serve route is not here: it is
// registered on its own, behind `cortex.mcp.virtual`, by the server's ULID.
Route::get('virtual-servers', [VirtualServerController::class, 'index'])->name('virtual-servers.index');
Route::post('virtual-servers', [VirtualServerController::class, 'store'])->name('virtual-servers.store');
Route::get('virtual-servers/{server}', [VirtualServerController::class, 'show'])->name('virtual-servers.show');
Route::patch('virtual-servers/{server}', [VirtualServerController::class, 'update'])->name('virtual-servers.update');
Route::delete('virtual-servers/{server}', [VirtualServerController::class, 'destroy'])->name('virtual-servers.destroy');

Route::get('virtual-servers/{server}/versions', [VirtualServerVersionController::class, 'index'])->name('virtual-servers.versions.index');
Route::post('virtual-servers/{server}/versions', [VirtualServerVersionController::class, 'store'])->name('virtual-servers.versions.store');
Route::get('virtual-servers/{server}/versions/{version}', [VirtualServerVersionController::class, 'show'])
    ->whereNumber('version')->name('virtual-servers.versions.show');
Route::post('virtual-servers/{server}/versions/{version}/publish', [VirtualServerVersionController::class, 'publish'])
    ->whereNumber('version')->name('virtual-servers.versions.publish');
