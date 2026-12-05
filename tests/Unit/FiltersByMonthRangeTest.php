<?php

namespace Tests\Unit;

use App\Http\Controllers\Concerns\FiltersByMonthRange;
use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GridDateFilterController extends Controller
{
    use FiltersByMonthRange;

    public function apply(Builder $query, Request $request): Builder
    {
        return $this->applyMonthRange($query, $request, 'date');
    }
}

class FiltersByMonthRangeTest extends TestCase
{
    public function test_it_applies_date_range_filters(): void
    {
        $query = DB::query()->from('records');

        (new GridDateFilterController)->apply($query, Request::create('/', 'GET', [
            'start_date' => '2026-02-03',
            'end_date' => '2026-02-20',
        ]));

        $this->assertSame(['2026-02-03', '2026-02-20'], $query->getBindings());
    }

    public function test_it_keeps_legacy_month_range_filters(): void
    {
        $query = DB::query()->from('records');

        (new GridDateFilterController)->apply($query, Request::create('/', 'GET', [
            'from_month' => '2026-02',
            'to_month' => '2026-03',
        ]));

        $this->assertSame(['2026-02-01', '2026-03-31'], $query->getBindings());
    }
}
