@props(['url','menu'=>false])
@php
    $pdfUrl = url()->query($url, ['format'=>'pdf']);
    $class = $menu ? 'menu-item' : 'btn btn-sm';
@endphp
<a class="{{ $class }}" href="{{ $pdfUrl }}" download data-no-soft>Download PDF</a>
<button type="button" class="{{ $class }}" data-share-pdf="{{ $pdfUrl }}">Share PDF via WhatsApp or email</button>
