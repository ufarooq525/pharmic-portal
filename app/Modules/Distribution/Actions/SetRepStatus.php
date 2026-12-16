<?php

namespace App\Modules\Distribution\Actions;

use App\Modules\Distribution\Models\MedicalRep;
use App\Support\Actions\Action;

class SetRepStatus extends Action
{
    public function handle(MedicalRep $rep, bool $active): void
    {
        $this->transaction(function () use ($rep, $active) {
            $rep->update(['is_active' => $active]);
            if ($rep->wasChanged('is_active')) {
                $this->log($active ? 'Restored medical rep' : 'Marked medical rep inactive', $rep->name.' (#'.$rep->id.')');
            }
        });
    }
}
