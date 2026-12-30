@extends('layouts.app')

@section('title', $stock->symbol.' price chart - InvestingIQ')

@section('content')
@if($private)
    <a class="mb-3 inline-block text-sm font-bold text-indigo-600 dark:text-indigo-300" href="{{ route('admin.angel.index') }}">← Angel One history · Admin only</a>
@endif
<div data-chart-page="{{ route('stocks.chart', ['stock' => $stock->symbol] + ($private ? ['source' => 'angel'] : [])) }}" class="stock-chart-page">
    @include('stocks._chart-panel')
</div>
@endsection
