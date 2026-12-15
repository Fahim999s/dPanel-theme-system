<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Standby copies: `standby_copies` are websites of another dPanel kept up to
 * date here, ready to take over; `standby_sources` are this panel's websites
 * another dPanel keeps a copy of. Both use the same id on the two panels.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('standby_copies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('connection_id')->nullable()->constrained('panel_connections')->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('website_id', 64)->nullable()->index();
            $table->string('domain', 255)->unique();
            $table->string('status', 16)->default('setting_up');
            $table->text('message')->nullable();
            $table->json('options')->nullable();
            $table->json('health')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('main_down_since')->nullable();
            $table->string('alerted', 64)->nullable();
            $table->boolean('fence_pending')->default(false);
            $table->timestamp('promoted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('standby_sources', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('website_id', 64)->index();
            $table->string('domain', 255);
            $table->string('standby_name', 255)->nullable();
            $table->timestamp('fenced_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('standby_sources');
        Schema::dropIfExists('standby_copies');
    }
};
