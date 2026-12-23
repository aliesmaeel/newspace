<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ADDRESS = "2/1 4 Clynder Street\nGlasgow\nG51 2EP";

    public function up(): void
    {
        DB::table('legal_contents')
            ->where(function ($query): void {
                $query->whereNull('controller_address')
                    ->orWhere('controller_address', '');
            })
            ->update([
                'controller_address' => self::ADDRESS,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('legal_contents')
            ->where('controller_address', self::ADDRESS)
            ->update([
                'controller_address' => null,
                'updated_at' => now(),
            ]);
    }
};
