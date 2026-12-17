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
    <table class="report" @if(count($fields)>10) style="font-size:7pt" @endif><thead><tr><th style="width:24pt">#</th>
        @foreach($fields as $i)<th>{{ $headings[$i] }}</th>@endforeach
    </tr></thead><tbody>
    @forelse($rows as $row)
        <tr><td>{{ $loop->iteration }}</td>
            @foreach($fields as $i)
                <td @if(is_numeric($row[$i] ?? null)) class="right" @endif>{{ $row[$i] ?? '' }}</td>
            @endforeach
        </tr>
    @empty
        <tr><td colspan="{{ count($fields)+1 }}">No matching entries.</td></tr>
    @endforelse
    </tbody></table>
@endforeach
</body></html>
