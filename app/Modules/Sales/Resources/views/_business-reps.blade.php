<h3>Sales credited to reps · Rs</h3>
<div class="biz-matrix">
    <div><b>Medical rep</b><b>Direct</b><b>Via files</b><b>Net sales</b></div>
    @foreach ($b['reps']->filter(fn ($r) => $r['direct'] || $r['reported'])->take(5) as $id=>$row)
        <div>
            <a href="{{ route('reports.performance', $repQuery + ['rep'=>$id]) }}">{{ $row['name'] }}</a>
            @foreach (['direct'=>'Direct','reported'=>'Via files','net'=>'Net sales'] as $col=>$caption)
                <span data-label="{{ $caption }}">{{ fmt_num($row[$col], 2) }}</span>
            @endforeach
        </div>
    @endforeach
    <div><b>All reps</b>
        @foreach (['direct'=>'Direct','reported'=>'Via files','net'=>'Net sales'] as $col=>$caption)
            <span data-label="{{ $caption }}">{{ fmt_num($team[$col], 2) }}</span>
        @endforeach
    </div>
</div>
<p>Leading reps by net sales. Direct sales plus confirmed customer files after 10% off the file amounts. Never add this figure to company sales.</p>
<p>{{ fmt_num($team['assigned']) }} currently assigned customers · {{ $moneyText($b['unassigned']) }} unassigned sales excluded · {{ $b['missing'] }} missing files</p>
<footer><a class="workspace-link" href="{{ route('reports.performance', $repQuery) }}">All reps and file coverage <x-icon name="arrow" /></a></footer>
