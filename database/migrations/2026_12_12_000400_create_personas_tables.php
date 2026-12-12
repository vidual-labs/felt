<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personas', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('name');
            $table->string('headline');
            $table->text('summary');
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('generated_by', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('persona_attributes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('persona_id')->constrained()->cascadeOnDelete();
            $table->string('category', 32);
            $table->string('label');
            $table->text('value');
            $table->string('evidence_level', 16);
            $table->text('rationale')->nullable();
            $table->string('classification', 32)->default('public');
            $table->timestamps();
        });

        Schema::create('persona_attribute_signal', function (Blueprint $table): void {
            $table->foreignId('persona_attribute_id')->constrained()->cascadeOnDelete();
            $table->foreignId('signal_id')->constrained()->cascadeOnDelete();
            $table->primary(['persona_attribute_id', 'signal_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('persona_attribute_signal');
        Schema::dropIfExists('persona_attributes');
        Schema::dropIfExists('personas');
    }
};
