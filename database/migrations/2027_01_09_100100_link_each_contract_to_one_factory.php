<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Where an order is loaded, the same for all orders of a contract (ADR 0029). Orders from before get the place their first truck or load has. */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('loading_site_id')->nullable()->after('quantity_kg')->constrained('sites')->restrictOnDelete();
        });

        foreach (['shipments', 'loads'] as $from) {
            DB::table('orders')->whereNull('loading_site_id')->update([
                'loading_site_id' => DB::raw("(select t.loading_site_id from {$from} t where t.order_id = orders.id and t.status != 'cancelled' order by t.id limit 1)"),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('loading_site_id'));
    }
};
