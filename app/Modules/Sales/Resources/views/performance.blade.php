<x-layouts.app title="Rep performance" description="Sales to end customers, by medical rep.">
    <x-page-header title="Rep performance" sub="Direct sales and confirmed distributor customer sales">
        <a class="btn" href="{{ route('reports.show',['type'=>'summary','period'=>$period->format('Y-m'),'range'=>$range->preset]) }}">All reports</a>
        <x-print-export :export="route('reports.performance.export',['period'=>$period->format('Y-m'),'range'=>$range->preset,'rep'=>$rep,'whole_files'=>request()->boolean('whole_files')?1:null])" />
    </x-page-header>
    @include('sales::_performance')
</x-layouts.app>
