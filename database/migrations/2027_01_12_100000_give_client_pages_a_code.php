<?php

use App\Support\PublicId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What stands in the addresses that clients, factories and brokers open (ADR 0032). */
    private const TABLES = ['organizations', 'customs_clearances', 'customs_papers'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->string('public_id', 16)->nullable()->after('id')->unique());

            DB::table($name)->select('id')->orderBy('id')->each(fn (object $row) => DB::table($name)->where('id', $row->id)->update(['public_id' => PublicId::make()]));

            Schema::table($name, fn (Blueprint $table) => $table->string('public_id', 16)->nullable(false)->change());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('public_id'));
        }
    }
};
