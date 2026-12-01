<?php

declare(strict_types=1);

use App\Support\BuilderUnspecifiedSpeciality;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        BuilderUnspecifiedSpeciality::forgetCache();
        BuilderUnspecifiedSpeciality::ensureExists();
    }

    public function down(): void
    {
        $id = BuilderUnspecifiedSpeciality::id();
        if ($id === null) {
            return;
        }

        \Illuminate\Support\Facades\DB::table('builder_specialities')
            ->where('dictionary_speciality_id', $id)
            ->delete();

        \Illuminate\Support\Facades\DB::table('dictionary_specialities')
            ->where('id', $id)
            ->delete();

        BuilderUnspecifiedSpeciality::forgetCache();
    }
};
