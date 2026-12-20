<?php

use Database\Seeders\PagesSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Adds pages.manage, and the pages of the site map with their starting blocks. Both
     * seeders are safe to rerun: a page that exists is never changed.
     */
    public function up(): void
    {
        (new RolesSeeder)->run();
        (new PagesSeeder)->run();
    }
};
