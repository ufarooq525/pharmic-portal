<?php

// Company details printed on invoices and payslips. Fill these in .env once the client provides them.
return [
    'go_live' => '2026-09-01',
    'brand' => env('PORTAL_BRAND', 'Lotvia'),
    'company' => env('COMPANY_NAME', 'Pharmic LH Pharmaceuticals'),
    'address' => env('COMPANY_ADDRESS'),
    'phone' => env('COMPANY_PHONE'),
    'ntn' => env('COMPANY_NTN'),
    'strn' => env('COMPANY_STRN'),
    // Logo for printed invoices and payslips: a file under public/, e.g. "images/logo.png". Blank = placeholder.
    'logo' => env('COMPANY_LOGO'),

    // Full path to poppler's pdftotext, e.g. C:/laragon/www/pharmic-portal/tools/poppler/pdftotext.exe
    'pdftotext' => env('PDFTOTEXT_PATH') ?: null,
];
