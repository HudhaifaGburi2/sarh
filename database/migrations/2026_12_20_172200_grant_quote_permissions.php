<?php

use Database\Seeders\RolesSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Adds quotes.* and settings.manage to an existing database; RolesSeeder is safe to rerun. */
    public function up(): void
    {
        (new RolesSeeder)->run();
    }
};
