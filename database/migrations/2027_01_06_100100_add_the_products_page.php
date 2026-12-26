<?php

use Database\Seeders\PagesSeeder;
use Illuminate\Database\Migrations\Migration;

/** The products page joins Admin › Pages, with the gallery of our sites. Pages that exist are never changed. */
return new class extends Migration
{
    public function up(): void
    {
        (new PagesSeeder)->run();
    }
};
