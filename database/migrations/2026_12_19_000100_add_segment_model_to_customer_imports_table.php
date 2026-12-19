<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The segment model (feature scaling and one centroid per segment, encrypted like the aggregates) lets the
 * hashed audience export place each customer of a re-uploaded file in a segment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_imports', function (Blueprint $table): void {
            $table->text('segment_model')->nullable()->after('segments');
        });
    }

    public function down(): void
    {
        Schema::table('customer_imports', function (Blueprint $table): void {
            $table->dropColumn('segment_model');
        });
    }
};
