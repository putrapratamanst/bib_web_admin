<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\FiltersByMonthRange;
use App\Http\Controllers\Controller;
use App\Http\Requests\JournalEntryStoreRequest;
use App\Http\Resources\JournalEntryResource;
use App\Models\JournalEntry;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class JournalEntryController extends Controller
{
    use FiltersByMonthRange;

    public function index()
    {
        $journalEntries = JournalEntry::where('number', 'like', "%".request('q')."%")
            ->orWhere('reference', 'like', "%".request('q')."%")
            ->orderBy('id', 'asc')
            ->paginate(10);

        return JournalEntryResource::collection($journalEntries);
    }

    public function datatables(Request $request)
    {
        $this->validateMonthRange($request, ['status' => 'nullable|in:draft,posted']);

        $query = JournalEntry::with('details.chartOfAccount')
            ->orderBy('entry_date', 'desc')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')));
        $this->applyMonthRange($query, $request, 'entry_date');

        return DataTables::of($query->get())
                ->make(true);
    }

    public function generateNumber()
    {
        $year = date('Y');
        $month = date('m');
        
        // Get all records with the prefix, extract numeric part, and sort numerically
        // This avoids alphabetical sorting issues
        $lastEntry = JournalEntry::whereYear('entry_date', $year)
            ->whereMonth('entry_date', $month)
            ->where('number', 'like', "JE/{$year}/{$month}/%")
            ->get()
            ->map(function($item) {
                // Extract the number from format JE/YYYY/MM/XXXXX
                $parts = explode('/', $item->number);
                $item->numeric_number = (count($parts) === 4) ? intval($parts[3]) : 0;
                return $item;
            })
            ->sortByDesc('numeric_number')
            ->first();
        
        $nextNumber = 1;
        
        if ($lastEntry && $lastEntry->numeric_number > 0) {
            $nextNumber = $lastEntry->numeric_number + 1;
        }
        
        $formattedNumber = str_pad($nextNumber, 5, '0', STR_PAD_LEFT);
        $generatedNumber = "JE/{$year}/{$month}/{$formattedNumber}";
        
        return response()->json([
            'number' => $generatedNumber
        ]);
    }

    public function store(JournalEntryStoreRequest $request)
    {
        try {
            $data = $request->validated();
            $formattedDate = Carbon::createFromFormat('d-m-Y', $data['entry_date'])->setTime(14, 33, 0)->format('Y-m-d H:i:s');

            $journalEntries = JournalEntry::create([
                'number' => $data['number'],
                'entry_date' => $formattedDate,
                'reference' => $data['reference'],
                'description' => $data['description'],
                'status' => $data['status'],
                // 'created_by' => auth()->id(),
            ]);

            // check if details is not empty
            if (!empty($data['details'])) {
                foreach ($data['details'] as $detail) {
                    $journalEntries->details()->create([
                        'chart_of_account_id' => $detail['chart_of_account_id'],
                        'debit' => $detail['debit'],
                        'credit' => $detail['credit'],
                        'description' => $detail['description'],
                    ]);
                }
            }

            return response()->json([
                'message' => 'Data has been created',
                'data' => new JournalEntryResource($journalEntries)
            ], 201);
        }
        catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 500);
        }
    }
}
