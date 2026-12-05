<?php

namespace App\Http\Controllers\Transaction;

use App\Http\Controllers\Controller;
use App\Models\CashBank;
use App\Models\ChartOfAccount;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Scopes\CompanyScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashBankController extends Controller
{
    private const IMPORT_ACCOUNT_CODE = '1123';

    private const IMPORT_CONTACT_NAME = 'Bank Mandiri';

    public function index()
    {
        return view('transaction.cashbank.index');
    }

    public function importPreview(Request $request)
    {
        abort_unless($request->user()->role === 'admin', 403);

        [$account, $rows] = $this->parseImport($request);
        $rows = $this->numberRows($rows);
        $total = fn ($type) => round(array_sum(array_column(
            array_filter($rows, fn ($row) => $row['type'] === $type),
            'amount'
        )), 2);

        return response()->json([
            'contact' => self::IMPORT_CONTACT_NAME,
            'account' => $account->display_name,
            'count' => count($rows),
            'receive_total' => number_format($total('receive'), 2, ',', '.'),
            'pay_total' => number_format($total('pay'), 2, ',', '.'),
            'rows' => array_map(fn ($row) => [
                'number' => $row['number'],
                'type' => $row['type'],
                'date' => date('d M Y H:i', strtotime($row['date'])),
                'description' => $row['description'],
                'amount' => number_format((float) $row['amount'], 2, ',', '.'),
            ], $rows),
        ]);
    }

    public function import(Request $request)
    {
        abort_unless($request->user()->role === 'admin', 403);

        [$account, $rows] = $this->parseImport($request);

        $count = 0;
        DB::transaction(function () use ($rows, $account, &$count) {
            // Bank master data doesn't exist yet, so every row uses one placeholder contact.
            $contact = Contact::firstOrCreate(
                ['display_name' => self::IMPORT_CONTACT_NAME],
                ['created_by' => auth()->id(), 'updated_by' => auth()->id()]
            );
            if ($contact->wasRecentlyCreated) {
                $contact->contactTypes()->create(['type' => 'client']);
            }

            foreach ($this->numberRows($rows) as $row) {
                CashBank::create([
                    'type' => $row['type'],
                    'transaction_type' => 'bank_transaction',
                    'number' => $row['number'],
                    'contact_id' => $contact->id,
                    'date' => $row['date'],
                    'chart_of_account_id' => $account->id,
                    'amount' => $row['amount'],
                    'currency_code' => $row['currency_code'],
                    'description' => $row['description'],
                    'status' => 'approved',
                    'created_by' => auth()->id(),
                ]);
                $count++;
            }
        });

        $fromMonth = substr(min(array_column($rows, 'date')), 0, 7);
        $toMonth = substr(max(array_column($rows, 'date')), 0, 7);

        return redirect()->route('transaction.cash-banks.index', [
            'from_month' => $fromMonth,
            'to_month' => $toMonth,
        ])
            ->with('success', "{$count} transaksi Cash Bank berhasil diimpor.");
    }

    /**
     * Validate the request and parse the bank statement CSV into rows (nothing is saved).
     */
    private function parseImport(Request $request): array
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:10240',
        ]);

        // Bank master data doesn't exist yet, so all statements go to the Bank Mandiri Operasional COA.
        $account = ChartOfAccount::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', Company::idFor('BIB'))
            ->where('code', self::IMPORT_ACCOUNT_CODE)
            ->first();
        if (! $account) {
            throw ValidationException::withMessages([
                'file' => 'COA Bank Mandiri Operasional (' . self::IMPORT_ACCOUNT_CODE . ') tidak ditemukan.',
            ]);
        }

        $accountCurrency = preg_match('/\bUSD\b/i', $account->name) ? 'USD' : 'IDR';
        $handle = fopen($request->file('file')->getRealPath(), 'rb');

        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'File CSV tidak dapat dibaca.']);
        }

        try {
            $headers = fgetcsv($handle, null, ';', '"', '\\');
            if ($headers === false) {
                throw ValidationException::withMessages(['file' => 'File CSV kosong.']);
            }

            $headers[0] = ltrim((string) $headers[0], "\xEF\xBB\xBF");
            $columns = array_flip(array_map(fn ($header) => strtolower(trim((string) $header)), $headers));
            // Bank exports use either "Ccy" or "currency" for the currency column.
            $currencyColumn = array_key_exists('currency', $columns) ? 'currency' : 'ccy';

            foreach ([$currencyColumn, 'postdate', 'remarks', 'credit amount', 'debit amount'] as $column) {
                if (! array_key_exists($column, $columns)) {
                    throw ValidationException::withMessages(['file' => "Kolom {$column} tidak ditemukan pada CSV."]);
                }
            }

            $rows = [];
            $line = 1;
            while (($values = fgetcsv($handle, null, ';', '"', '\\')) !== false) {
                $line++;
                if (count($values) === 1 && trim((string) $values[0]) === '') {
                    continue;
                }

                $value = fn ($column) => trim((string) ($values[$columns[$column]] ?? ''));
                $currency = strtoupper($value($currencyColumn));
                if (! in_array($currency, ['IDR', 'USD'], true) || $currency !== $accountCurrency) {
                    throw ValidationException::withMessages([
                        'file' => "Mata uang pada baris {$line} tidak sesuai dengan rekening yang dipilih.",
                    ]);
                }

                $credit = $value('credit amount');
                $debit = $value('debit amount');
                if (! preg_match('/^\d+(?:\.\d{1,2})?$/D', $credit)
                    || ! preg_match('/^\d+(?:\.\d{1,2})?$/D', $debit)) {
                    throw ValidationException::withMessages([
                        'file' => "Nilai debit/kredit pada baris {$line} tidak valid.",
                    ]);
                }

                $hasCredit = (float) $credit > 0;
                $hasDebit = (float) $debit > 0;
                if ($hasCredit && $hasDebit) {
                    throw ValidationException::withMessages([
                        'file' => "Baris {$line} memiliki nilai debit dan kredit sekaligus.",
                    ]);
                }
                if (! $hasCredit && ! $hasDebit) {
                    continue;
                }

                // Bank remarks are padded with runs of spaces; collapse and cap to the 255-char column.
                $description = mb_substr(preg_replace('/\s+/u', ' ', $value('remarks')), 0, 255);

                $date = \DateTimeImmutable::createFromFormat('!d F Y H:i:s', $value('postdate'));
                $dateErrors = \DateTimeImmutable::getLastErrors();
                if (! $date || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count']))) {
                    throw ValidationException::withMessages([
                        'file' => "Tanggal pada baris {$line} tidak valid.",
                    ]);
                }

                $rows[] = [
                    'type' => $hasCredit ? 'receive' : 'pay',
                    'date' => $date->format('Y-m-d H:i:s'),
                    'amount' => $hasCredit ? $credit : $debit,
                    'description' => $description,
                    'currency_code' => $currency,
                ];
            }
        } finally {
            fclose($handle);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'Tidak ada transaksi yang dapat diimpor.']);
        }

        return [$account, $rows];
    }

    /**
     * Assign BR/BP/YYYY/MM/00001-style numbers continuing from the last saved number.
     */
    private function numberRows(array $rows): array
    {
        $sequences = [];
        foreach ($rows as &$row) {
            $prefix = ($row['type'] === 'receive' ? 'BR' : 'BP') . '/' . str_replace('-', '/', substr($row['date'], 0, 7)) . '/';
            if (! isset($sequences[$prefix])) {
                $lastNumber = DB::table('cash_banks')
                    ->where('number', 'like', $prefix . '%')
                    ->orderByDesc('number')
                    ->value('number');
                $sequences[$prefix] = $lastNumber ? (int) substr($lastNumber, strlen($prefix)) : 0;
            }

            $sequences[$prefix]++;
            $row['number'] = $prefix . str_pad((string) $sequences[$prefix], 5, '0', STR_PAD_LEFT);
        }

        return $rows;
    }

    public function create()
    {
        $currentDate = date('d-m-Y');

        return view('transaction.cashbank.create', [
            'currentDate' => $currentDate
        ]);
    }

    public function show($id)
    {
        // Get CashBank first
        $cashBank = CashBank::with(['contact'])->findOrFail($id);

        return view('transaction.cashbank.show', [
            'cashBank' => $cashBank,
        ]);
    }

    public function edit($id)
    {
        $cashBank = CashBank::with(['contact', 'chartOfAccount', 'contraAccount'])->findOrFail($id);
        
        return view('transaction.cashbank.edit', [
            'cashBank' => $cashBank,
        ]);
    }

    public function print($id)
    {
        $cashBank = CashBank::with([
            'contact',
            'chartOfAccount',
            'cashBankDetails.chartOfAccount',
            'createdBy'
        ])->findOrFail($id);

        // Choose template based on type
        if ($cashBank->type === 'pay') {
            return view('transaction.cashbank.print', [
                'cashBank' => $cashBank,
            ]);
        } elseif ($cashBank->type === 'receive') {
            return view('transaction.cashbank.print-receive', [
                'cashBank' => $cashBank,
            ]);
        }

        abort(403, 'Invalid transaction type');
    }
}
