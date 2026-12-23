<?php

use Database\Seeders\RolesSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Adds logistics.view, logistics.manage and drivers.private to an existing database. Safe to rerun. */
    public function up(): void
    {
        (new RolesSeeder)->run();
    }
};
