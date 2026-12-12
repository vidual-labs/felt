<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer data a client handed over as CSV. Only aggregates are kept (encrypted); the raw file lives
 * encrypted on disk until it is aggregated and is deleted right after. Personas can come from a segment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 32);
            $table->string('filename');
            $table->string('raw_path')->nullable();
            $table->text('columns')->nullable();
            $table->json('mapping')->nullable();
            $table->unsignedInteger('row_count')->nullable();
            $table->text('aggregates')->nullable();
            $table->text('segments')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('personas', function (Blueprint $table): void {
            $table->unsignedSmallInteger('customer_segment')->nullable()->after('position');
        });
    }

    public function down(): void
    {
        Schema::table('personas', function (Blueprint $table): void {
            $table->dropColumn('customer_segment');
        });
        Schema::dropIfExists('customer_imports');
    }
};
