<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Old invoices were second-resolution timestamps, so duplicates may exist.
        // Keep the first one as-is and suffix the rest with their id before adding the unique index.
        $duplicates = DB::table('transactions')
            ->select('invoice_number')
            ->groupBy('invoice_number')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('invoice_number');

        foreach ($duplicates as $invoice) {
            $ids = DB::table('transactions')->where('invoice_number', $invoice)->orderBy('id')->pluck('id');

            foreach ($ids->skip(1) as $id) {
                DB::table('transactions')->where('id', $id)->update(['invoice_number' => "{$invoice}-{$id}"]);
            }
        }

        Schema::table('transactions', function (Blueprint $table) {
            $table->unique('invoice_number');
        });

        // price was a string column: comparisons and SUMs were wrong
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('price', 12, 2)->change();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('price')->change();
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['invoice_number']);
        });
    }
};
