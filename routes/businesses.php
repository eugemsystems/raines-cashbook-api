<?php

use App\Http\Controllers\Api\V1\Businesses\AcceptInvitationController;
use App\Http\Controllers\Api\V1\Businesses\BusinessActivityController;
use App\Http\Controllers\Api\V1\Businesses\BusinessLogoController;
use App\Http\Controllers\Api\V1\Businesses\DestroyBusinessController;
use App\Http\Controllers\Api\V1\Businesses\DestroyMemberController;
use App\Http\Controllers\Api\V1\Businesses\ListBusinessesController;
use App\Http\Controllers\Api\V1\Businesses\ListInvitationsController;
use App\Http\Controllers\Api\V1\Businesses\ListMembersController;
use App\Http\Controllers\Api\V1\Businesses\MemberBooksController;
use App\Http\Controllers\Api\V1\Businesses\ResendInvitationController;
use App\Http\Controllers\Api\V1\Businesses\RevokeInvitationController;
use App\Http\Controllers\Api\V1\Businesses\ShowBusinessController;
use App\Http\Controllers\Api\V1\Businesses\ShowBusinessRolesController;
use App\Http\Controllers\Api\V1\Businesses\ShowBusinessTaxonomyController;
use App\Http\Controllers\Api\V1\Businesses\ShowMyAccessController;
use App\Http\Controllers\Api\V1\Businesses\StoreBusinessController;
use App\Http\Controllers\Api\V1\Businesses\StoreInvitationController;
use App\Http\Controllers\Api\V1\Businesses\TransferBusinessOwnershipController;
use App\Http\Controllers\Api\V1\Businesses\UpdateBusinessController;
use App\Http\Controllers\Api\V1\Businesses\UpdateMemberController;
use App\Http\Controllers\Api\V1\Me\CompleteOnboardingController;
use App\Http\Controllers\Api\V1\Me\ShowMeContextController;
use App\Http\Controllers\Api\V1\Me\UpdateLastBusinessController;
use Illuminate\Support\Facades\Route;

// Loaded by BusinessesServiceProvider::boot() only while the `businesses` module is on.
// `module:businesses` is repeated on the group so a cached route table still 404s when it is off.

Route::middleware(['api', 'auth:sanctum', 'module:businesses'])->prefix('api/v1')->name('api.v1.')->group(function (): void {
    Route::get('me/context', ShowMeContextController::class)->name('me.context');
    Route::put('me/last-business', UpdateLastBusinessController::class)->name('me.last-business');
    Route::post('me/onboarding/complete', CompleteOnboardingController::class)->name('me.onboarding');

    Route::get('business-taxonomy', ShowBusinessTaxonomyController::class)->name('business-taxonomy');
    Route::post('invitations/accept', AcceptInvitationController::class)->middleware('throttle:10,1')->name('invitations.accept');

    Route::get('businesses', ListBusinessesController::class)->name('businesses.index');
    Route::post('businesses', StoreBusinessController::class)->middleware('idempotent')->name('businesses.store');

    // Everything below is tenant-scoped: `business.member` 404s non-members and sets CurrentBusiness.
    Route::middleware(['business.member'])->prefix('businesses/{business:ulid}')->name('businesses.')->group(function (): void {
        Route::get('/', ShowBusinessController::class)->name('show');
        Route::get('roles', ShowBusinessRolesController::class)->name('roles');
        Route::get('my-access', ShowMyAccessController::class)->name('my-access');
        Route::get('activity', BusinessActivityController::class)->middleware('business.can:team.manage')->name('activity');

        // the logo on quotes, invoices and receipts
        Route::get('logo', [BusinessLogoController::class, 'show'])->name('logo.show');
        Route::post('logo', [BusinessLogoController::class, 'store'])->middleware(['business.can:business.update', 'throttle:20,1'])->name('logo.store');
        Route::delete('logo', [BusinessLogoController::class, 'destroy'])->middleware('business.can:business.update')->name('logo.destroy');

        Route::patch('/', UpdateBusinessController::class)->middleware('business.can:business.update')->name('update');
        Route::delete('/', DestroyBusinessController::class)->middleware('business.can:business.delete')->name('destroy');
        Route::post('transfer-ownership', TransferBusinessOwnershipController::class)
            ->middleware('business.can:business.transfer')->name('transfer');

        Route::middleware('business.can:team.manage')->group(function (): void {
            Route::get('members', ListMembersController::class)->name('members.index');
            Route::patch('members/{member}', UpdateMemberController::class)->name('members.update');
            Route::delete('members/{member}', DestroyMemberController::class)->name('members.destroy');
            Route::get('members/{member}/books', [MemberBooksController::class, 'show'])->name('members.books');
            Route::put('members/{member}/books', [MemberBooksController::class, 'update'])->name('members.books.update');

            Route::get('invitations', ListInvitationsController::class)->name('invitations.index');
            Route::post('invitations', StoreInvitationController::class)->middleware('throttle:invitations')->name('invitations.store');
            Route::post('invitations/{invitation}/resend', ResendInvitationController::class)->middleware('throttle:invitations')->name('invitations.resend');
            Route::delete('invitations/{invitation}', RevokeInvitationController::class)->name('invitations.revoke');
        });
    });
});
