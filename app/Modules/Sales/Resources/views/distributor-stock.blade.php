@php
    $month = $period->format('Y-m');
    $edit = ! $locked && auth()->user()->can('imports.upload');
    $packs = fn ($n) => $n === null ? '—' : fmt_num($n, 2);
@endphp
<x-layouts.app title="Distributor stock" description="Compare monthly deliveries and reported sales.">
    <x-page-header title="Distributor stock" :sub="$period->format('F Y').' · Counts include bonus packs. Company inventory and balances stay unchanged.'">
        <a class="btn" href="{{ route('sales.index', ['period' => $month, 'distributor' => $distributor?->id]) }}">Sales overview</a>
        @if($distributor)<x-pdf-actions :url="route('sales.stock', ['distributor'=>$distributor->id, 'period'=>$month])" />@endif
    </x-page-header>
    @if ($distributor)
        <section class="card flex flex-col gap-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <form method="get" action="{{ route('sales.stock') }}" class="w-full sm:max-w-sm">
                    <input type="hidden" name="period" value="{{ $month }}">
                    <label for="stock-distributor" class="block mb-1 font-semibold">Distributor</label>
                    <select class="field" id="stock-distributor" name="distributor" data-autosubmit>
                        @foreach ($distributors as $account)
                            <option value="{{ $account->id }}" @selected($account->is($distributor))>{{ $account->name }}</option>
                        @endforeach
                    </select>
                </form>
                @if ($file)
                    <a class="btn" href="{{ route('imports.show', $file) }}">View confirmed file</a>
                @else
                    <a class="btn" href="{{ route('imports.index', ['period' => $month]) }}">Check distributor files</a>
                @endif
            </div>
            @unless ($file)
                <p role="status" class="font-semibold">Waiting for a confirmed customer file. Sold and closing counts are unknown.</p>
            @endunless
            @foreach ($warnings as $warning)
                <p class="text-bad">{{ $warning }}</p>
            @endforeach
            <p>Expected closing = opening + deliveries after returns and credits − reported customer sales. Compare it with the stock report’s closing count. A dash means unknown.</p>
            @if ($edit)
                <details @if ($errors->any()) open @endif>
                    <summary class="cursor-pointer font-semibold py-2">Edit opening counts</summary>
                    <form method="post" action="{{ route('sales.stock.save', $distributor) }}" class="flex flex-col gap-3 py-3">
                        @csrf
                        <input type="hidden" name="period" value="{{ $month }}">
                        <p class="text-muted">Enter a counted quantity to override the opening. Leave blank to use the verified report, then the previous closing. Enter 0 for no stock.</p>
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
                            @foreach ($rows as $id => $row)
                                <label class="flex flex-col justify-between gap-1">{{ $row['name'] }}
                                    <input type="hidden" name="entries[{{ $id }}][product]" value="{{ $id }}">
                                    <input class="field" type="number" inputmode="decimal" min="0" step="0.01" name="entries[{{ $id }}][packs]" value="{{ old('entries.'.$id.'.packs', $row['override']) }}" placeholder="Auto">
                                    @error('entries.'.$id.'.packs')<span class="text-bad">{{ $message }}</span>@enderror
                                </label>
                            @endforeach
                        </div>
                        <button class="btn btn-primary self-start">Save opening counts</button>
                    </form>
                </details>
            @elseif ($locked)
                <p class="text-muted">This month is closed.</p>
            @endif
            <div class="table-wrap">
                <table class="data" data-cards="1 2 3 4 5 6 7">
                    <thead><tr><th>Product</th><th class="r">Opening</th><th class="r">Net deliveries</th><th class="r">Sold</th><th class="r">Expected closing</th><th class="r">Reported closing</th><th class="r">Reported − expected</th></tr></thead>
                    <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td class="font-semibold">{{ $row['name'] }}
                                <small class="block text-muted">{{ $row['source'] }}</small>
                                @if ($row['changed'])
                                    <small class="block text-bad">Check opening · Previous {{ $packs($row['previous']) }} · Report {{ $packs($row['reported']) }}</small>
                                @endif
                            </td>
                            <td class="r">{{ $packs($row['opening']) }}</td>
                            <td class="r">{{ $packs($row['incoming']) }}</td>
                            <td class="r">{{ $packs($row['sold']) }}</td>
                            <td @class(['r font-semibold', 'text-bad' => $row['closing'] < 0])>{{ $packs($row['closing']) }}
                                @if ($row['closing'] < 0)<small class="block">Check deliveries and count</small>@endif
                            </td>
                            <td class="r">{{ $packs($row['actual']) }}</td>
                            <td @class(['r', 'text-bad' => $row['gap'] != 0])>{{ $packs($row['gap']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @else
        <x-empty>No distributors are available for this login.</x-empty>
    @endif
</x-layouts.app>
