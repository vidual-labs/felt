<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warnings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('targeting_spec_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('persona_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 48);
            $table->string('severity', 16);
            $table->string('platform', 16)->nullable();
            $table->text('message');
            $table->jsonb('context')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'targeting_spec_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warnings');
    }
};
