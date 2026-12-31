<?php

namespace App\Http\Requests;

use App\Services\MomentumMetrics;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MomentumRequest extends FormRequest
{
    public const SORTS = [
        'percent' => 'Most consistent', 'return' => 'Largest directional move',
        'streak' => 'Longest current streak', 'stability' => 'Most stable',
        'appearances' => 'Most appearances', 'acceleration' => 'Fastest acceleration', 'symbol' => 'Symbol A–Z',
    ];

    public const BENCHMARKS = ['market' => 'Equal-weight market', 'median' => 'Market median', 'symbol' => 'Stock or ETF'];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, int|string> */
    public static function defaults(): array
    {
        return [
            'as_of' => now('Asia/Kolkata')->toDateString(), 'period' => '20',
            'benchmark' => 'market', 'minimum' => 60, 'board' => 'ALL', 'sort' => 'percent', 'exclude_jumps' => 0,
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(self::defaults());
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'as_of' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Kolkata')->toDateString()],
            'period' => ['required', Rule::in([...MomentumMetrics::PERIODS, 'custom', 'range'])],
            'sessions' => ['exclude_unless:period,custom', 'required', 'integer', 'min:2'],
            'from' => ['exclude_unless:period,range', 'required', 'date_format:Y-m-d', 'before_or_equal:as_of'],
            'benchmark' => ['required', Rule::in(array_keys(self::BENCHMARKS))],
            'benchmark_symbol' => ['exclude_unless:benchmark,symbol', 'required', 'string', 'max:50'],
            'minimum' => ['required', 'integer', 'between:60,100'],
            'board' => ['required', Rule::in(['ALL', 'MAIN_BOARD', 'SME'])],
            'tag' => ['nullable', Rule::in(array_keys(MomentumMetrics::labels(true)))],
            'sector' => ['nullable', 'string', 'max:150'],
            'exclude_jumps' => ['boolean'],
            'sort' => ['required', Rule::in(array_keys(self::SORTS))],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
