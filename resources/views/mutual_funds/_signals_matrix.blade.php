<div class="space-y-5">
    <p class="text-xs text-slate-500 dark:text-slate-400">Stocks are grouped by the scheme category of the funds trading them. A stock may appear in more than one category.</p>
    @foreach($result['groups'] as $group)
        <section class="space-y-2" aria-labelledby="matrix-category-{{ $loop->index }}">
            <div class="flex items-center justify-between gap-3">
                <h2 id="matrix-category-{{ $loop->index }}" class="text-sm font-extrabold text-slate-900 dark:text-white">{{ $group['category'] }}</h2>
                <span class="text-xs text-slate-500 dark:text-slate-400">{{ count($group['rows']) }} {{ \Illuminate\Support\Str::plural('stock', count($group['rows'])) }} · {{ count($group['houses']) }} active {{ \Illuminate\Support\Str::plural('fund house', count($group['houses'])) }}</span>
            </div>
            <x-ui.data-table :label="$group['category'].' stock and fund-house matrix'" :caption="$group['category'].' – buying and selling schemes'" :export-name="'fund-flow-matrix-'.\Illuminate\Support\Str::slug($group['category'])" data-mobile-layout="expanded">
                <thead>
                    <tr class="border-b border-slate-200 bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:border-slate-800 dark:bg-slate-900/90 dark:text-slate-400">
                        <th class="min-w-56 px-4 py-3">Stock</th>
                        <th class="px-4 py-3 text-center">Buying houses</th>
                        @foreach($group['houses'] as $house)
                            <th class="min-w-36 px-3 py-3 text-center">{{ $shortHouse($house) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800/60">
                    @foreach($group['rows'] as $row)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3" data-label="Stock">
                                @if($row['symbol'])
                                    <a href="{{ route('insights.stock', $row['symbol']) }}" class="font-bold text-slate-900 underline decoration-dotted decoration-slate-400 underline-offset-4 hover:text-indigo-700 dark:text-white dark:hover:text-indigo-300">{{ $row['stock_name'] }}</a>
                                    <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400">
                                        <span class="font-mono font-bold">{{ $row['symbol'] }}</span>
                                        <x-ui.sector-pill :label="$row['sector']" />
                                        <a href="{{ route('mutual-funds.index', ['stock' => $row['symbol'], 'market_category' => 'ALL']) }}" class="font-semibold text-indigo-700 hover:underline dark:text-indigo-300">MF trend</a>
                                        <x-ui.stock-chart-link :symbol="$row['symbol']" />
                                    </div>
                                @else
                                    <span class="font-bold text-slate-900 dark:text-white">{{ $row['stock_name'] }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center font-mono font-extrabold text-emerald-700 dark:text-emerald-400" data-label="Buying houses">{{ $row['favorites'] }} / {{ count($group['houses']) }}</td>
                            @foreach($group['houses'] as $house)
                                @php($cell = $row['houses'][$house] ?? null)
                                <td class="px-3 py-3 text-center" data-label="{{ $shortHouse($house) }}">
                                    @if($cell)
                                        <span class="inline-flex flex-col rounded-lg px-2 py-1 text-[11px] font-bold {{ $cell['stance'] === 'buying' ? $stanceClasses['Buying'] : ($cell['stance'] === 'selling' ? $stanceClasses['Selling'] : 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300') }}">{{ $cell['stance'] === 'mixed' ? 'Buying & selling' : ucfirst($cell['stance']) }}<span class="font-mono font-semibold opacity-80">{{ $percent($cell['change_pct']) }}</span></span>
                                        <details class="mt-1 text-left">
                                            <summary class="cursor-pointer rounded px-1 py-0.5 text-[10px] font-semibold text-indigo-700 hover:bg-indigo-50 dark:text-indigo-300 dark:hover:bg-indigo-500/10">{{ count($cell['buying_schemes']) }} buy · {{ count($cell['selling_schemes']) }} sell schemes</summary>
                                            <div class="mt-1 min-w-48 rounded-lg border border-slate-200 bg-white p-2 text-left text-[10px] dark:border-slate-700 dark:bg-slate-900">
                                                @if($cell['buying_schemes'] !== [])
                                                    <strong class="text-emerald-700 dark:text-emerald-400">Buying</strong>
                                                    <ul class="mb-2 mt-1 list-inside list-disc space-y-0.5">
                                                        @foreach($cell['buying_schemes'] as $scheme)<li>{{ $scheme['scheme_name'] }} <span class="text-slate-500">({{ $scheme['category'] }})</span></li>@endforeach
                                                    </ul>
                                                @endif
                                                @if($cell['selling_schemes'] !== [])
                                                    <strong class="text-rose-700 dark:text-rose-400">Selling</strong>
                                                    <ul class="mt-1 list-inside list-disc space-y-0.5">
                                                        @foreach($cell['selling_schemes'] as $scheme)<li>{{ $scheme['scheme_name'] }} <span class="text-slate-500">({{ $scheme['category'] }})</span></li>@endforeach
                                                    </ul>
                                                @endif
                                            </div>
                                        </details>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.data-table>
        </section>
    @endforeach
</div>
