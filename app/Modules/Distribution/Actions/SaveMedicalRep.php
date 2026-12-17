<?php

namespace App\Modules\Distribution\Actions;

use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Distribution\Models\Territory;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Adds a rep or updates one. A new territory name creates the territory. */
class SaveMedicalRep extends Action
{
    public function __construct(private readonly MedicalRepRepository $reps) {}

    /** @param array{name: string, territory: string, phone?: ?string, base_salary?: ?float, is_active?: bool} $data */
    public function handle(array $data, ?MedicalRep $rep = null): MedicalRep
    {
        return $this->transaction(function () use ($data, $rep) {
            if ($rep) {
                $rep = $this->reps->lock($rep->id);
            }
            $attributes = Arr::only($data, ['employee_code', 'designation', 'joined_on']) + [
                'name' => $data['name'],
                'territory_id' => Territory::firstOrCreate(['name' => trim($data['territory'])])->id,
                'phone' => $data['phone'] ?? null,
            ];

            if ($rep) {
                $this->reps->update($rep, $attributes + ['is_active' => (bool) ($data['is_active'] ?? false)]);
                $this->log('Changed medical rep', "{$rep->name}, {$rep->territory->name}".($rep->is_active ? '' : ', inactive'));

            } else {
                $rep = $this->reps->create($attributes);
                $this->log('Added medical rep', "{$rep->name}, {$rep->territory->name}");

            }
            if (isset($data['base_salary'])) {
                $from = ($data['salary_from'] ?? today()->format('Y-m')).'-01';
                MonthLock::assertOpen($from, 'gross salary');
                DB::table('rep_salaries')->upsert([[
                    'medical_rep_id' => $rep->id, 'effective_from' => $from, 'gross' => $data['base_salary'],
                    'created_at' => now(), 'updated_at' => now(),
                ]], ['medical_rep_id', 'effective_from'], ['gross', 'updated_at']);
                $this->log('Set gross salary', $rep->name.' from '.$from);
            }

            return $rep;
        });
    }
}
