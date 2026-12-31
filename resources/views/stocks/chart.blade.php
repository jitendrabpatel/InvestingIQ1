@extends('layouts.app')

@section('title', $stock->symbol.' price chart - InvestingIQ')

@section('content')
<div data-chart-page="{{ route('stocks.chart', $stock->symbol) }}" class="stock-chart-page">
    @include('stocks._chart-panel')
</div>
@endsection
