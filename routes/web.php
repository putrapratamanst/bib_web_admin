<?php

use App\Http\Controllers\BalanceController;
use App\Http\Controllers\CashFlowController;
use App\Http\Controllers\ProfitAndLossController;
use Illuminate\Support\Facades\Route;

// Authentication Routes
Route::get('/login', [\App\Http\Controllers\Auth\LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [\App\Http\Controllers\Auth\LoginController::class, 'login']);
Route::post('/logout', [\App\Http\Controllers\Auth\LoginController::class, 'logout'])->name('logout');
Route::get('/luminous/login', [\App\Http\Controllers\Auth\LoginController::class, 'showLuminousLoginForm'])->name('luminous.login');
Route::post('/luminous/login', [\App\Http\Controllers\Auth\LoginController::class, 'luminousLogin'])->name('luminous.login.store');

// Protected Routes
Route::middleware(['auth'])->group(function () {
    Route::get('/', function () {
        return view('home');
    })->name('home');

    Route::middleware('can:approve')->prefix('approval')->name('approval.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Transaction\ApprovalController::class, 'index'])->name('index');
        Route::get('/{contract}', [\App\Http\Controllers\Transaction\ApprovalController::class, 'show'])->name('show');
    });

    Route::prefix('master')->group(function () {
    Route::middleware('can:finance')->group(function () {
        Route::get('/chart-of-accounts', [\App\Http\Controllers\Master\ChartOfAccountController::class, 'index'])->name('master.chart-of-accounts.index');
        Route::get('/chart-of-accounts/create', [\App\Http\Controllers\Master\ChartOfAccountController::class, 'create'])->name('master.chart-of-accounts.create');
        Route::get('/chart-of-accounts/{id}/edit', [\App\Http\Controllers\Master\ChartOfAccountController::class, 'edit'])->name('master.chart-of-accounts.edit');
    });

    // Contact Group
    Route::get('/contact-groups', [\App\Http\Controllers\Master\ContactGroupController::class, 'index'])->name('master.contact-groups.index');
    Route::get('/contact-groups/create', [\App\Http\Controllers\Master\ContactGroupController::class, 'create'])->name('master.contact-groups.create');
    Route::get('/contact-groups/{id}/edit', [\App\Http\Controllers\Master\ContactGroupController::class, 'edit'])->name('master.contact-groups.edit');

    // Contact
    Route::get('/contacts', [\App\Http\Controllers\Master\ContactController::class, 'index'])->name('master.contacts.index');
    Route::get('/contacts/create', [\App\Http\Controllers\Master\ContactController::class, 'create'])->name('master.contacts.create');
    Route::get('/contacts/{id}', [\App\Http\Controllers\Master\ContactController::class, 'show'])->name('master.contacts.show');

    // Contract Type
    Route::get('/contract-types', [\App\Http\Controllers\Master\ContractTypeController::class, 'index'])->name('master.contract-types.index');
    Route::get('/contract-types/create', [\App\Http\Controllers\Master\ContractTypeController::class, 'create'])->name('master.contract-types.create');
    Route::get('/contract-types/{id}/edit', [\App\Http\Controllers\Master\ContractTypeController::class, 'edit'])->name('master.contract-types.edit');

    // Currency
    Route::get('/currencies/datatables', [\App\Http\Controllers\Master\CurrencyController::class, 'datatables'])->name('master.currencies.datatables');
    Route::resource('/currencies', \App\Http\Controllers\Master\CurrencyController::class, ['as' => 'master']);

    // User
    Route::middleware('can:admin')->group(function () {
    Route::get('/users', [\App\Http\Controllers\Master\UserController::class, 'index'])->name('master.users.index');
    Route::get('/users/create', [\App\Http\Controllers\Master\UserController::class, 'create'])->name('master.users.create');
    Route::get('/users/{id}/edit', [\App\Http\Controllers\Master\UserController::class, 'edit'])->name('master.users.edit');
    });
});

// route group transaction
Route::prefix('transaction')->group(function () {
    Route::middleware('can:finance')->group(function () {
    Route::get('/cash-banks', [\App\Http\Controllers\Transaction\CashBankController::class, 'index'])->name('transaction.cash-banks.index');
    Route::post('/cash-banks/import/preview', [\App\Http\Controllers\Transaction\CashBankController::class, 'importPreview'])->name('transaction.cash-banks.import-preview');
    Route::post('/cash-banks/import', [\App\Http\Controllers\Transaction\CashBankController::class, 'import'])->name('transaction.cash-banks.import');
    Route::get('/cash-banks/create', [\App\Http\Controllers\Transaction\CashBankController::class, 'create'])->name('transaction.cash-banks.create');
    Route::get('/cash-banks/{id}', [\App\Http\Controllers\Transaction\CashBankController::class, 'show'])->name('transaction.cash-banks.show');
    Route::get('/cash-banks/{id}/edit', [\App\Http\Controllers\Transaction\CashBankController::class, 'edit'])->name('transaction.cash-banks.edit');
    Route::get('/cash-banks/{id}/print', [\App\Http\Controllers\Transaction\CashBankController::class, 'print'])->name('transaction.cash-banks.print');
    });

    // Contract
    Route::get('/contracts', [\App\Http\Controllers\Transaction\ContractController::class, 'index'])->name('transaction.contracts.index');
    Route::get('/contracts/create', [\App\Http\Controllers\Transaction\ContractController::class, 'create'])->name('transaction.contracts.create');
    Route::get('/contracts/{id}', [\App\Http\Controllers\Transaction\ContractController::class, 'show'])->name('transaction.contracts.show');
    Route::get('/contracts/{id}/edit', [\App\Http\Controllers\Transaction\ContractController::class, 'edit'])->name('transaction.contracts.edit');
    Route::get('/contracts/add-unit/automobile/{id} ', [\App\Http\Controllers\Transaction\ContractController::class, 'showAddUnit'])->name('transaction.contracts.show-add-unit');
    Route::get('/contracts/add-unit/property/{id} ', [\App\Http\Controllers\Transaction\ContractController::class, 'showAddProperty'])->name('transaction.contracts.show-add-property');

    Route::middleware('can:finance')->group(function () {
    // Journal Entry
    Route::get('/journal-entries', [\App\Http\Controllers\Transaction\JournalEntryController::class, 'index'])->name('transaction.journal-entries.index');
    Route::get('/journal-entries/create', [\App\Http\Controllers\Transaction\JournalEntryController::class, 'create'])->name('transaction.journal-entries.create');
    Route::get('/journal-entries/{id}', [\App\Http\Controllers\Transaction\JournalEntryController::class, 'show'])->name('transaction.journal-entries.show');
    Route::get('/journal-entries/{id}/print', [\App\Http\Controllers\Transaction\JournalEntryController::class, 'print'])->name('transaction.journal-entries.print');

    // Credit Note
    Route::get(
        '/credit-notes',
        [\App\Http\Controllers\Transaction\CreditNoteController::class, 'index']
    )->name('transaction.credit-notes.index');
    Route::get(
        '/credit-notes/create',
        [\App\Http\Controllers\Transaction\CreditNoteController::class, 'create']
    )->name('transaction.credit-notes.create');
    Route::get(
        '/credit-notes/print-directory-bulk',
        [\App\Http\Controllers\Transaction\CreditNoteController::class, 'printDirectoryBulk']
    )->name('transaction.credit-notes.print-directory-bulk');
    Route::get(
        '/credit-notes/{id}',
        [\App\Http\Controllers\Transaction\CreditNoteController::class, 'show']
    )->name('transaction.credit-notes.show');
    Route::get(
        '/credit-notes/{id}/edit',
        [\App\Http\Controllers\Transaction\CreditNoteController::class, 'edit']
    )->name('transaction.credit-notes.edit');
    Route::get(
        '/credit-notes/{id}/print',
        [\App\Http\Controllers\Transaction\CreditNoteController::class, 'print']
    )->name('transaction.credit-notes.print');
    Route::get(
        '/credit-notes/{id}/print-directory',
        [\App\Http\Controllers\Transaction\CreditNoteController::class, 'printDirectory']
    )->name('transaction.credit-notes.print-directory');

    // Debit Note
    Route::get(
        '/debit-notes',
        [\App\Http\Controllers\Transaction\DebitNoteController::class, 'index']
    )->name('transaction.debit-notes.index');
    Route::get('/debit-notes/create', 
    [\App\Http\Controllers\Transaction\DebitNoteController::class, 'create'])->name('transaction.debit-notes.create');
    Route::post('/debit-notes', 
    [\App\Http\Controllers\Transaction\DebitNoteController::class, 'store'])->name('transaction.debit-notes.store');
    Route::get(
        '/debit-notes/print-directory-bulk',
        [\App\Http\Controllers\Transaction\DebitNoteController::class, 'printDirectoryBulk']
    )->name('transaction.debit-notes.print-directory-bulk');
    Route::get(
        '/debit-notes/{id}',
        [\App\Http\Controllers\Transaction\DebitNoteController::class, 'show']
    )->name('transaction.debit-notes.show');
    Route::get(
        '/debit-notes/{id}/print-directory',
        [\App\Http\Controllers\Transaction\DebitNoteController::class, 'printDirectory']
    )->name('transaction.debit-notes.print-directory');
    Route::get(
        '/debit-notes/{id}/edit',
        [\App\Http\Controllers\Transaction\DebitNoteController::class, 'edit']
    )->name('transaction.debit-notes.edit');
    Route::put(
        '/debit-notes/{id}',
        [\App\Http\Controllers\Transaction\DebitNoteController::class, 'update']
    )->name('transaction.debit-notes.update');

    Route::get('/debit-notes/{id}/billing', [\App\Http\Controllers\Transaction\DebitNoteBillingController::class, 'create'])->name('transaction.debit-notes-billing.create');
    Route::post('/debit-notes/{id}/billing', [\App\Http\Controllers\Transaction\DebitNoteBillingController::class, 'store'])->name('transaction.debitnotebillings.store');
    Route::get('/debit-notes/{id}/edit-billings', [\App\Http\Controllers\Transaction\DebitNoteBillingController::class, 'edit'])->name('transaction.debit-notes.edit-billings');
    Route::put('/debit-notes/{id}/update-billings', [\App\Http\Controllers\Transaction\DebitNoteBillingController::class, 'update'])->name('transaction.debit-notes.update-billings');
    
    // Debit Note Billings List
    Route::get('/debit-note-billings', [\App\Http\Controllers\Transaction\DebitNoteBillingController::class, 'index'])->name('transaction.debit-note-billings.index');
    Route::get('/debit-note-billings/create/{id?}', [\App\Http\Controllers\Transaction\DebitNoteBillingController::class, 'create'])->name('transaction.debit-note-billings.create');
    Route::post('/debit-note-billings', [\App\Http\Controllers\Transaction\DebitNoteBillingController::class, 'store'])->name('transaction.debit-note-billings.store');
    Route::post('/debit-note-billings/{id}/post-to-cashout', [\App\Http\Controllers\Transaction\DebitNoteBillingController::class, 'postToCashout'])->name('transaction.debit-note-billings.post-to-cashout');
    Route::get('/billings', [\App\Http\Controllers\Transaction\DebitNoteBillingController::class, 'index'])->name('transaction.billings.index');
    Route::get('/billings/print-directory-bulk', [\App\Http\Controllers\Transaction\DebitNoteBillingController::class, 'printBillingDirectoryBulk'])->name('transaction.billings.print-directory-bulk');
    Route::get('/billings/print/{id}', [\App\Http\Controllers\Transaction\DebitNoteBillingController::class, 'printBilling'])->name('transaction.billings.print');
    Route::get('/billings/print-directory/{id}', [\App\Http\Controllers\Transaction\DebitNoteBillingController::class, 'printBillingDirectory'])->name('transaction.billings.print-directory');
    Route::get('/billings/{id}', [\App\Http\Controllers\Transaction\DebitNoteBillingController::class, 'show'])->name('transaction.billings.show');
    Route::get('/billings/create', [\App\Http\Controllers\Transaction\DebitNoteBillingController::class, 'create'])->name('transaction.billings.create');

    Route::get('/payment-allocations', [\App\Http\Controllers\Transaction\PaymentAllocationController::class, 'index'])->name('transaction.payment-allocations.index');
    Route::get('/payment-allocations/create/{cashbankID}', [\App\Http\Controllers\Transaction\PaymentAllocationController::class, 'create'])->name('transaction.payment-allocations.create');
    Route::get('/payment-allocations/{id}', [\App\Http\Controllers\Transaction\PaymentAllocationController::class, 'show'])->name('transaction.payment-allocations.show');
    Route::get('/payment-allocations/{id}/print', [\App\Http\Controllers\Transaction\PaymentAllocationController::class, 'print'])->name('transaction.payment-allocations.print');
    Route::get('/payment-allocations/{id}/print-payment', [\App\Http\Controllers\Transaction\PaymentAllocationController::class, 'printPayment'])->name('transaction.payment-allocations.print-payment');
    Route::post('/payment-allocations/post/{id}', [\App\Http\Controllers\Transaction\PaymentAllocationController::class, 'post'])->name('transaction.payment-allocations.post');

    // Advances
    Route::get('/advances', [\App\Http\Controllers\Transaction\AdvanceController::class, 'index'])->name('transaction.advances.index');
    Route::get('/advances/create', [\App\Http\Controllers\Transaction\AdvanceController::class, 'create'])->name('transaction.advances.create');
    Route::get('/advances/{id}', [\App\Http\Controllers\Transaction\AdvanceController::class, 'show'])->name('transaction.advances.show');

    // Refunds
    Route::get('/refunds', [\App\Http\Controllers\Transaction\RefundController::class, 'index'])->name('transaction.refunds.index');
    Route::get('/refunds/create', [\App\Http\Controllers\Transaction\RefundController::class, 'create'])->name('transaction.refunds.create');
    Route::get('/refunds/{id}', [\App\Http\Controllers\Transaction\RefundController::class, 'show'])->name('transaction.refunds.show');

    // Cashouts
    Route::get('/cashouts', [\App\Http\Controllers\Transaction\CashoutController::class, 'index'])->name('transaction.cashouts.index');
    Route::get('/cashouts/print-selected', [\App\Http\Controllers\Transaction\CashoutController::class, 'printSelected'])->name('transaction.cashouts.print-selected');
    Route::get('/cashouts/{id}', [\App\Http\Controllers\Transaction\CashoutController::class, 'show'])->name('transaction.cashouts.show');
    Route::post('/cashouts/{id}/mark-paid', [\App\Http\Controllers\Transaction\CashoutController::class, 'markAsPaid'])->name('transaction.cashouts.mark-paid');
    Route::post('/cashouts/{id}/mark-cancelled', [\App\Http\Controllers\Transaction\CashoutController::class, 'markAsCancelled'])->name('transaction.cashouts.mark-cancelled');
    });
});

Route::middleware(['auth', 'can:luminous'])->prefix('luminous')->name('luminous.')->group(function () {
    Route::get('/receivables', [\App\Http\Controllers\LuminousController::class, 'receivables'])->name('receivables.index');
    Route::get('/receivables/create', [\App\Http\Controllers\LuminousController::class, 'createReceivable'])->name('receivables.create');
    Route::post('/receivables', [\App\Http\Controllers\LuminousController::class, 'storeReceivable'])->name('receivables.store');
    Route::get('/invoices', [\App\Http\Controllers\LuminousController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/{invoice}/print', [\App\Http\Controllers\LuminousController::class, 'print'])->name('invoices.print');
    Route::post('/invoices/{invoice}/pay', [\App\Http\Controllers\LuminousController::class, 'pay'])->name('invoices.pay');
    Route::get('/aging', [\App\Http\Controllers\LuminousController::class, 'aging'])->name('aging');
    Route::get('/report', [\App\Http\Controllers\LuminousController::class, 'report'])->name('report');
});



Route::prefix('report')->group(function () {
    Route::middleware('can:finance')->group(function () {
    Route::get('/balance', App\Livewire\Report\Balance\Index::class)->name('report.balance.index');
    Route::get('/profit-and-loss', App\Livewire\Report\ProfitAndLoss\Index::class)->name('report.profitandloss.index');
    Route::get('/cash-flow', App\Livewire\Report\CashFlow\Index::class)->name('report.cashflow.index');
    Route::get('/download-balance', [BalanceController::class, 'downloadBalance'])->name('report.balance.download');
    Route::get('/download-profit-and-loss', [ProfitAndLossController::class, 'downloadProfitAndLoss'])->name('report.profitandloss.download');
    Route::get('/download-cash-flow', [CashFlowController::class, 'downloadCashFlow'])->name('report.cashflow.download');
    Route::get('/console', [\App\Http\Controllers\Report\ConsoleReportController::class, 'index'])->name('report.console.index');
    Route::get('/piutang', [\App\Http\Controllers\Report\PiutangReportController::class, 'index'])->name('report.piutang.index');
    Route::get('/cashout', function() { return view('report.cashout'); })->name('report.cashout.index');
    Route::get('/cashout-reconciliation', [\App\Http\Controllers\Report\CashoutReportController::class, 'reconciliation'])->name('report.cashout.reconciliation');

    // Balance Sheet
    Route::get('/balance-sheet', [\App\Http\Controllers\Report\BalanceSheetController::class, 'index'])->name('report.balance-sheet.index');
    
    // Debit Note Report
    Route::get('/debit-notes', [\App\Http\Controllers\Report\ReportController::class, 'debitNotes'])->name('report.debit-notes.index');
    
    // Cashout Report
    Route::get('/cashouts', [\App\Http\Controllers\Report\ReportController::class, 'cashouts'])->name('report.cashouts.index');
    
    // Account Statement Report
    Route::get('/account-statement', [\App\Http\Controllers\Report\AccountStatementController::class, 'index'])->name('report.account-statement.index');
    });

    // Renewal Notice Report
    Route::get('/renewal-notice', [\App\Http\Controllers\Report\ReportController::class, 'renewalNotice'])->name('report.renewal-notice.index');
});

}); // End of auth middleware group
