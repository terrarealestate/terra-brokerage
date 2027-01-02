<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Listings priced in US dollars keep that price here. `price` stays in RWF for every listing,
 * so search, sorting, offers, deals and reports never mix the two currencies.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('properties', 'price_usd')) {
            Schema::table('properties', fn (Blueprint $table) => $table->decimal('price_usd', 15, 2)->nullable()->after('price'));
        }
    }

    public function down(): void
    {
        Schema::table('properties', fn (Blueprint $table) => $table->dropColumn('price_usd'));
    }
};
