<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('client_name');
            $table->string('website')->nullable();
            $table->text('offer_description');
            $table->string('language', 8)->default('de');
            $table->jsonb('regions');
            $table->jsonb('competitors')->nullable();
            $table->string('campaign_goal', 32);
            $table->string('market_relationship', 32);
            $table->string('reach', 32);
            $table->string('decision_mode', 32);
            $table->string('ticket_size', 16);
            // Client briefing notes. Classified client_confidential: only ever sent to the local model.
            $table->text('confidential_notes')->nullable();
            $table->string('status', 32)->default('draft')->index();
            $table->boolean('auto_continue')->default(false);
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
