<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

trait FiltersByMonthRange
{
    protected function validateMonthRange(Request $request, array $rules = []): void
    {
        $request->validate($rules + [
            'from_month' => 'nullable|date_format:Y-m',
            'to_month' => 'nullable|date_format:Y-m',
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
        ]);
    }

    /**
     * Restrict $query to the from_month..to_month request range (inclusive) on $column.
     */
    protected function applyMonthRange($query, Request $request, string $column)
    {
        if ($request->filled('from_month')) {
            $query->whereDate($column, '>=', Carbon::createFromFormat('!Y-m', $request->input('from_month'))
                ->startOfMonth()->toDateString());
        }

        if ($request->filled('to_month')) {
            $query->whereDate($column, '<=', Carbon::createFromFormat('!Y-m', $request->input('to_month'))
                ->endOfMonth()->toDateString());
        }

        if ($request->filled('start_date')) {
            $query->whereDate($column, '>=', $request->input('start_date'));
        }

        if ($request->filled('end_date')) {
            $query->whereDate($column, '<=', $request->input('end_date'));
        }

        return $query;
    }
}
