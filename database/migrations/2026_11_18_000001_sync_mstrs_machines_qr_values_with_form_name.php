<?php

use App\Models\Machine;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Machine::query()
            ->whereNotNull('form_name')
            ->where('form_name', '!=', '')
            ->where('qr_value', 'like', '% / ...')
            ->each(function ($machine) {
                $machine->update([
                    'qr_value' => Machine::formatQrValue($machine->name, $machine->code, $machine->form_name),
                ]);
            });
    }

    public function down(): void
    {
        Machine::query()
            ->whereNotNull('form_name')
            ->where('form_name', '!=', '')
            ->each(function ($machine) {
                $expected = Machine::formatQrValue($machine->name, $machine->code, $machine->form_name);
                if ($machine->qr_value === $expected) {
                    $machine->update([
                        'qr_value' => Machine::formatQrValue($machine->name, $machine->code, null),
                    ]);
                }
            });
    }
};
