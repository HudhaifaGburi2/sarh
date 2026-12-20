<?php

use Database\Seeders\RolesSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Adds operations.manage (server health, backups, Horizon) for owner and admin. Safe to rerun. */
    public function up(): void
    {
        (new RolesSeeder)->run();
    }
};
