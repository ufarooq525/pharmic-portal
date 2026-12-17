<?php

namespace App\Modules\Access\Models;

use Illuminate\Database\Eloquent\Model;

/** The company's details for letterheads and printouts. A single row, edited in Setup, Company settings. */
class CompanySetting extends Model
{
    protected $fillable = ['name', 'address', 'phone', 'ntn', 'strn', 'logo_path', 'warranty_text', 'invoice_footer', 'signatory', 'updated_by'];
}
