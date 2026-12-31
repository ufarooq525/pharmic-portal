<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $title }}</title>
@include('pdf.style')
</head><body>
@foreach($groups as $part => $fields)
    <div @if($part) style="page-break-before:always" @endif>
        <img src="{{ $logo }}" alt="" style="float:right;width:86pt">
        <b>{{ $company->name }}</b>
        <h1>{{ $title }}</h1>
        <p>Currency · Rs &nbsp; · {{ $rows->count() }} rows @if(count($groups)>1) · Column group {{ $part+1 }} of {{ count($groups) }} · Match rows by number @endif</p>
    </div>
    @php($numbers = isset($weights))
    @php($share = $numbers ? collect($fields)->sum(fn ($i) => $weights[$i]) : 0)
    <table class="report" @if(count($fields)>10) style="font-size:7pt" @endif>
    {{-- Columns sized to their content (the fixed layout reads the heading widths); the row number takes a narrow share. --}}
    <thead><tr><th style="width:{{ $numbers ? '3%' : '24pt' }}">#</th>
        @foreach($fields as $i)<th @if($numbers) style="width:{{ round(97 * $weights[$i] / $share, 2) }}%" @endif @if($numbers && $numeric[$i]) class="right" @endif>{{ $headings[$i] }}</th>@endforeach
    </tr></thead><tbody>
    @forelse($rows as $row)
        <tr><td>{{ $loop->iteration }}</td>
            @foreach($fields as $i)
                @php($value = $row[$i] ?? '')
                @if($numbers && $numeric[$i] && $value !== '' && $value !== null)
                    <td class="right">{{ $money[$i] ? number_format((float) $value, 2) : $value }}</td>
                @else
                    <td @if(is_numeric($value)) class="right" @endif>{{ $value }}</td>
                @endif
            @endforeach
        </tr>
    @empty
        <tr><td colspan="{{ count($fields)+1 }}">No matching entries.</td></tr>
    @endforelse
    </tbody></table>
@endforeach
</body></html>
