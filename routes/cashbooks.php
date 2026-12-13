<?php

use App\Http\Controllers\Api\V1\Businesses\DailySummaryController;
use App\Http\Controllers\Api\V1\Cashbooks\BooksController;
use App\Http\Controllers\Api\V1\Cashbooks\BudgetsController;
use App\Http\Controllers\Api\V1\Cashbooks\CashUpController;
use App\Http\Controllers\Api\V1\Cashbooks\CategoriesController;
use App\Http\Controllers\Api\V1\Cashbooks\ContactsController;
use App\Http\Controllers\Api\V1\Cashbooks\CreditController;
use App\Http\Controllers\Api\V1\Cashbooks\CustomFieldsController;
use App\Http\Controllers\Api\V1\Cashbooks\EntriesController;
use App\Http\Controllers\Api\V1\Cashbooks\EntryFilesController;
use App\Http\Controllers\Api\V1\Cashbooks\MoneyAccountsController;
use App\Http\Controllers\Api\V1\Cashbooks\PastedRecordsController;
use App\Http\Controllers\Api\V1\Cashbooks\PaymentModesController;
use App\Http\Controllers\Api\V1\Cashbooks\SalesController;
use App\Http\Controllers\Api\V1\Cashbooks\SharedDocumentController;
use App\Http\Controllers\Api\V1\Cashbooks\StockController;
use App\Http\Controllers\Api\V1\Cashbooks\TagsController;
use App\Http\Controllers\Api\V1\Cashbooks\TaxCodesController;
use App\Http\Controllers\Api\V1\Cashbooks\TransfersController;
use App\Http\Controllers\Api\V1\Admin\Cashbooks\AdminCashbooksController;
use App\Http\Controllers\Api\V1\Cashbooks\VerifyLedgerAuditController;
use App\Http\Controllers\Api\V1\Zimra\ZimraController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Loaded by CashbooksServiceProvider::boot() only while the `cashbooks` module is on.
// Every route is tenant-scoped: `business.member` 404s non-members; `business.can:<capability>` 403s members
// without the capability. Book-level narrowing (employees see assigned books only) happens in the controllers.

Route::middleware(['api', 'auth:sanctum', 'module:cashbooks', 'business.member'])
    ->prefix('api/v1/businesses/{business:ulid}')->name('api.v1.businesses.')->group(function (): void {

        // ---- reads: anyone who can see the business
        Route::middleware('business.can:books.view')->group(function (): void {
            Route::get('books', [BooksController::class, 'index'])->name('books.index');
            Route::get('book-suggestions', [BooksController::class, 'suggestions'])->name('books.suggestions');
            Route::get('books/{book}', [BooksController::class, 'show'])->name('books.show');
            Route::get('accounts', [MoneyAccountsController::class, 'index'])->name('accounts.index');
            Route::get('accounts/{account}/balance', [MoneyAccountsController::class, 'balance'])->name('accounts.balance');
            Route::get('contacts', [ContactsController::class, 'index'])->name('contacts.index');
            Route::get('categories', [CategoriesController::class, 'index'])->name('categories.index');
            Route::get('payment-modes', [PaymentModesController::class, 'index'])->name('payment-modes.index');
            Route::get('tax-codes', [TaxCodesController::class, 'index'])->name('tax-codes.index');
            Route::get('tags', [TagsController::class, 'index'])->name('tags.index');
            Route::get('custom-fields', [CustomFieldsController::class, 'index'])->name('custom-fields.index');
            Route::get('transfers', [TransfersController::class, 'index'])->name('transfers.index');

            Route::get('books/{book}/entries', [EntriesController::class, 'index'])->name('entries.index');
            Route::get('books/{book}/entries/summary', [EntriesController::class, 'summary'])->name('entries.summary');
            Route::get('books/{book}/entries/{entry}', [EntriesController::class, 'show'])->name('entries.show');
        });

        Route::get('contacts/{contact}/summary', [ContactsController::class, 'summary'])->middleware('business.can:totals.view')->name('contacts.summary');
        Route::get('books/{book}/entries/{entry}/revisions', [EntriesController::class, 'revisions'])->middleware('business.can:reports.view')->name('entries.revisions');
        Route::get('audit/verify', VerifyLedgerAuditController::class)->middleware('business.can:team.manage')->name('audit.verify');

        // ---- books
        Route::middleware('business.can:books.manage')->group(function (): void {
            Route::post('books', [BooksController::class, 'store'])->name('books.store');
            Route::patch('books/{book}', [BooksController::class, 'update'])->name('books.update');
            Route::delete('books/{book}', [BooksController::class, 'destroy'])->name('books.destroy');
            Route::post('books/{book}/duplicate', [BooksController::class, 'duplicate'])->name('books.duplicate');
            Route::put('books/{book}/lock', [BooksController::class, 'lock'])->name('books.lock');
            Route::post('books/{book}/archive', [BooksController::class, 'archive'])->name('books.archive');
            Route::post('books/{book}/unarchive', [BooksController::class, 'unarchive'])->name('books.unarchive');
            Route::get('books/{book}/members', [BooksController::class, 'members'])->name('books.members');
            Route::put('books/{book}/members', [BooksController::class, 'setMembers'])->name('books.members.set');
        });

        // ---- money accounts
        Route::middleware('business.can:accounts.manage')->group(function (): void {
            Route::post('accounts', [MoneyAccountsController::class, 'store'])->name('accounts.store');
            Route::patch('accounts/{account}', [MoneyAccountsController::class, 'update'])->name('accounts.update');
            Route::delete('accounts/{account}', [MoneyAccountsController::class, 'destroy'])->name('accounts.destroy');
            Route::post('accounts/{account}/archive', [MoneyAccountsController::class, 'archive'])->name('accounts.archive');
            Route::post('accounts/{account}/unarchive', [MoneyAccountsController::class, 'unarchive'])->name('accounts.unarchive');
            Route::post('accounts/{account}/default', [MoneyAccountsController::class, 'makeDefault'])->name('accounts.default');
        });

        // ---- reference data: contacts (create is open to employees), categories, payment modes, tax codes, tags, custom fields
        Route::post('contacts', [ContactsController::class, 'store'])->middleware(['business.can:contacts.create', 'throttle:entries.write'])->name('contacts.store');

        Route::middleware(['business.can:reference.manage', 'throttle:entries.write'])->group(function (): void {
            Route::patch('contacts/{contact}', [ContactsController::class, 'update'])->name('contacts.update');
            Route::delete('contacts/{contact}', [ContactsController::class, 'destroy'])->name('contacts.destroy');

            Route::post('categories', [CategoriesController::class, 'store'])->name('categories.store');
            Route::post('categories/suggested', [CategoriesController::class, 'addSuggested'])->name('categories.suggested');
            Route::patch('categories/{category}', [CategoriesController::class, 'update'])->name('categories.update');
            Route::post('categories/{category}/archive', [CategoriesController::class, 'archive'])->name('categories.archive');
            Route::post('categories/{category}/unarchive', [CategoriesController::class, 'unarchive'])->name('categories.unarchive');
            Route::delete('categories/{category}', [CategoriesController::class, 'destroy'])->name('categories.destroy');

            Route::post('payment-modes', [PaymentModesController::class, 'store'])->name('payment-modes.store');
            Route::put('payment-modes/order', [PaymentModesController::class, 'reorder'])->name('payment-modes.order');
            Route::patch('payment-modes/{mode}', [PaymentModesController::class, 'update'])->name('payment-modes.update');
            Route::post('payment-modes/{mode}/archive', [PaymentModesController::class, 'archive'])->name('payment-modes.archive');
            Route::post('payment-modes/{mode}/unarchive', [PaymentModesController::class, 'unarchive'])->name('payment-modes.unarchive');
            Route::delete('payment-modes/{mode}', [PaymentModesController::class, 'destroy'])->name('payment-modes.destroy');

            Route::post('tax-codes', [TaxCodesController::class, 'store'])->name('tax-codes.store');
            Route::patch('tax-codes/{taxCode}', [TaxCodesController::class, 'update'])->name('tax-codes.update');
            Route::delete('tax-codes/{taxCode}', [TaxCodesController::class, 'destroy'])->name('tax-codes.destroy');

            Route::post('tags', [TagsController::class, 'store'])->name('tags.store');
            Route::delete('tags/{tag}', [TagsController::class, 'destroy'])->name('tags.destroy');

            Route::post('custom-fields', [CustomFieldsController::class, 'store'])->name('custom-fields.store');
            Route::patch('custom-fields/{field}', [CustomFieldsController::class, 'update'])->name('custom-fields.update');
            Route::delete('custom-fields/{field}', [CustomFieldsController::class, 'destroy'])->name('custom-fields.destroy');
        });

        // ---- who owes the business, and whom it owes
        Route::middleware('business.can:totals.view')->group(function (): void {
            Route::get('credit', [CreditController::class, 'index'])->name('credit.index');
            Route::get('credit/{contact}', [CreditController::class, 'show'])->name('credit.show');
            Route::post('credit/{contact}', [CreditController::class, 'store'])->middleware(['business.can:entries.create', 'idempotent', 'throttle:entries.write'])->name('credit.store');
            Route::delete('credit/{contact}/{record}', [CreditController::class, 'destroy'])->middleware(['business.can:reference.manage,records.delete', 'throttle:entries.write'])->name('credit.destroy');
        });

        // ---- simple stock: products, and every movement of them
        Route::middleware('business.can:books.view')->group(function (): void {
            Route::get('products', [StockController::class, 'index'])->name('products.index');
            Route::get('products/{product}', [StockController::class, 'show'])->name('products.show');
        });
        Route::post('products/{product}/moves', [StockController::class, 'move'])->middleware(['business.can:entries.create,operations.manage', 'idempotent', 'throttle:entries.write'])->name('products.move');
        Route::middleware(['business.can:reference.manage,operations.manage', 'throttle:entries.write'])->group(function (): void {
            Route::post('products', [StockController::class, 'store'])->name('products.store');
            Route::patch('products/{product}', [StockController::class, 'update'])->name('products.update');
            Route::post('products/{product}/archive', [StockController::class, 'archive'])->name('products.archive');
            Route::post('products/{product}/unarchive', [StockController::class, 'unarchive'])->name('products.unarchive');
            Route::delete('products/{product}/moves/{move}', [StockController::class, 'removeMove'])->middleware('business.can:records.delete')->name('products.moves.destroy');
        });

        // ---- monthly spending limits per category
        Route::middleware('business.can:totals.view')->group(function (): void {
            Route::get('budgets', [BudgetsController::class, 'index'])->name('budgets.index');
            Route::middleware(['business.can:reference.manage,operations.manage', 'throttle:entries.write'])->group(function (): void {
                Route::put('budgets/{category}', [BudgetsController::class, 'update'])->name('budgets.update');
                Route::delete('budgets/{category}', [BudgetsController::class, 'destroy'])->name('budgets.destroy');
            });
        });

        // ---- the owner's evening summary
        Route::middleware('business.can:totals.view')->group(function (): void {
            Route::get('daily-summary', [DailySummaryController::class, 'show'])->name('summary.show');
            Route::put('daily-summary', [DailySummaryController::class, 'update'])->middleware('business.can:business.update')->name('summary.update');
            Route::post('daily-summary/test', [DailySummaryController::class, 'test'])->middleware(['business.can:business.update', 'throttle:5,1'])->name('summary.test');
        });

        // ---- quotes, invoices and receipts to the business's own customers
        Route::middleware('business.can:totals.view')->group(function (): void {
            Route::get('sales', [SalesController::class, 'index'])->name('sales.index');
            Route::get('sales/{document}', [SalesController::class, 'show'])->name('sales.show');
            Route::get('sales/{document}/pdf', [SalesController::class, 'pdf'])->name('sales.pdf');

            Route::middleware(['business.can:entries.create,operations.manage', 'throttle:entries.write'])->group(function (): void {
                Route::post('sales', [SalesController::class, 'store'])->middleware('idempotent')->name('sales.store');
                Route::put('sales/{document}', [SalesController::class, 'update'])->name('sales.update');
                Route::post('sales/{document}/status', [SalesController::class, 'status'])->name('sales.status');
                Route::post('sales/{document}/link', [SalesController::class, 'link'])->name('sales.link');
                Route::post('sales/{document}/convert', [SalesController::class, 'convert'])->middleware('idempotent')->name('sales.convert');
                Route::post('sales/{document}/payments', [SalesController::class, 'pay'])->middleware('idempotent')->name('sales.pay');
                Route::delete('sales/{document}', [SalesController::class, 'destroy'])->middleware('business.can:reference.manage,records.delete')->name('sales.destroy');
            });
        });

        // ---- ZIMRA fiscalisation (the business's own fiscal device, in software)
        Route::get('zimra', [ZimraController::class, 'show'])->middleware('business.can:totals.view')->name('zimra.show');
        Route::middleware(['business.can:business.update', 'throttle:30,1'])->group(function (): void {
            Route::put('zimra', [ZimraController::class, 'update'])->name('zimra.update');
            Route::delete('zimra', [ZimraController::class, 'destroy'])->name('zimra.destroy');
            Route::post('zimra/register', [ZimraController::class, 'register'])->name('zimra.register');
            Route::post('zimra/sync', [ZimraController::class, 'sync'])->name('zimra.sync');
            Route::post('zimra/open-day', [ZimraController::class, 'openDay'])->name('zimra.open-day');
            Route::post('zimra/close-day', [ZimraController::class, 'closeDay'])->name('zimra.close-day');
            Route::post('zimra/send', [ZimraController::class, 'send'])->name('zimra.send');
        });
        Route::post('sales/{document}/fiscalise', [ZimraController::class, 'fiscalise'])->middleware(['business.can:entries.create,operations.manage', 'throttle:30,1'])->name('sales.fiscalise');

        // ---- end-of-day cash-up of a book
        Route::get('books/{book}/cash-ups', [CashUpController::class, 'index'])->middleware('business.can:books.view')->name('cashups.index');
        Route::post('books/{book}/cash-ups', [CashUpController::class, 'store'])->middleware(['business.can:entries.create,operations.manage', 'idempotent', 'throttle:entries.write'])->name('cashups.store');
        Route::delete('books/{book}/cash-ups/{cashUp}', [CashUpController::class, 'destroy'])->middleware(['business.can:reference.manage,records.delete', 'throttle:entries.write'])->name('cashups.destroy');

        // ---- bills and receipts on an entry
        Route::middleware('business.can:books.view')->group(function (): void {
            Route::get('books/{book}/entries/{entry}/files', [EntryFilesController::class, 'index'])->name('entries.files.index');
            Route::get('books/{book}/entries/{entry}/files/{file}', [EntryFilesController::class, 'show'])->name('entries.files.show');
        });
        Route::middleware('throttle:entries.write')->group(function (): void {
            Route::post('books/{book}/entries/{entry}/files', [EntryFilesController::class, 'store'])->name('entries.files.store');
            Route::delete('books/{book}/entries/{entry}/files/{file}', [EntryFilesController::class, 'destroy'])->name('entries.files.destroy');
        });

        // ---- paste a day sheet as text
        Route::middleware('business.can:entries.create')->group(function (): void {
            Route::get('books/{book}/pasted-records', [PastedRecordsController::class, 'options'])->name('pasted.options');
            Route::post('books/{book}/pasted-records/preview', [PastedRecordsController::class, 'preview'])->middleware('throttle:20,1')->name('pasted.preview');
            Route::post('books/{book}/pasted-records', [PastedRecordsController::class, 'store'])->middleware(['idempotent', 'throttle:10,1'])->name('pasted.store');
        });

        // ---- the ledger
        Route::middleware('throttle:entries.write')->group(function (): void {
            Route::post('books/{book}/entries', [EntriesController::class, 'store'])->middleware(['business.can:entries.create', 'idempotent'])->name('entries.store');
            Route::post('books/{book}/entries/batch', [EntriesController::class, 'storeBatch'])->middleware(['business.can:entries.create', 'idempotent'])->name('entries.batch');
            Route::post('books/{book}/entries/bulk', [EntriesController::class, 'bulk'])->middleware('business.can:entries.create')->name('entries.bulk');
            Route::patch('books/{book}/entries/{entry}', [EntriesController::class, 'update'])->name('entries.update');
            Route::delete('books/{book}/entries/{entry}', [EntriesController::class, 'destroy'])->name('entries.destroy');
            Route::post('books/{book}/entries/{entry}/restore', [EntriesController::class, 'restore'])->name('entries.restore');

            Route::middleware('business.can:transfers.create')->group(function (): void {
                Route::post('transfers', [TransfersController::class, 'store'])->middleware('idempotent')->name('transfers.store');
                Route::put('transfers/{transfer}', [TransfersController::class, 'update'])->name('transfers.update');
                Route::delete('transfers/{transfer}', [TransfersController::class, 'destroy'])->name('transfers.destroy');
            });
        });
    });

// The link a customer is sent. The long random token is the permission. The customer app calls this from one address
// for all visitors, so the limit is generous.
Route::middleware(['api', 'module:cashbooks', 'throttle:600,1'])->prefix('api/v1/public/documents/{token}')
    ->where(['token' => '[A-Za-z0-9]{40}'])->name('api.v1.public.documents.')->group(function (): void {
        Route::get('/', [SharedDocumentController::class, 'show'])->name('show');
        Route::get('pdf', [SharedDocumentController::class, 'pdf'])->name('pdf');
    });

// Back office: staff browse every business's cashbooks and may amend them.
Route::middleware(['api', 'module:cashbooks'])->prefix('api/v1/admin/cashbooks')->name('api.v1.admin.cashbooks.')->group(function (): void {
    Route::middleware(['auth:sanctum', 'ip.allowlist', 'can:cashbooks.admin.view'])->group(function (): void {
        Route::get('/', [AdminCashbooksController::class, 'businesses'])->name('index');
        Route::get('{workspace}', [AdminCashbooksController::class, 'show'])->name('show');
        Route::get('{workspace}/books/{book}/entries', [AdminCashbooksController::class, 'entries'])->name('entries');
    });

    Route::middleware(['auth:sanctum', 'ip.allowlist', 'can:cashbooks.admin.manage', 'throttle:entries.write'])->group(function (): void {
        Route::patch('{workspace}/books/{book}', [AdminCashbooksController::class, 'updateBook'])->name('books.update');
        Route::patch('{workspace}/books/{book}/entries/{entry}', [AdminCashbooksController::class, 'updateEntry'])->name('entries.update');
        Route::delete('{workspace}/books/{book}/entries/{entry}', [AdminCashbooksController::class, 'destroyEntry'])->name('entries.destroy');
    });
});

Route::middleware(['web', 'auth', 'verified', RequirePassword::class, 'ip.allowlist', 'module:cashbooks', 'can:cashbooks.admin.view'])->prefix('admin/cashbooks')->name('admin.cashbooks.')->group(function (): void {
    Route::get('/', fn () => Inertia::render('admin/cashbooks'))->name('index');
    Route::get('{workspace}', fn (string $business) => Inertia::render('admin/cashbook-business', ['businessId' => $business]))->name('show');
});
