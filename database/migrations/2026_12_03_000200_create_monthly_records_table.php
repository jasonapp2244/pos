<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One saved month per user per calculator: the raw inputs plus the figures the server
     * computed from them. Records outlive their user (user_id becomes NULL, the name and
     * email stay), so deleting an account never loses earnings history.
     */
    public function up(): void
    {
        Schema::create('monthly_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name');
            $table->string('user_email');
            $table->foreignId('calculator_id')->constrained()->restrictOnDelete();
            $table->foreignId('calculator_version_id')->nullable()->constrained()->nullOnDelete();
            $table->char('month', 7)->index();
            $table->string('designation_key', 60);
            $table->string('designation_name', 120);
            $table->json('inputs');
            $table->json('results');
            $table->bigInteger('total')->default(0);
            $table->unsignedInteger('save_count')->default(1);
            $table->boolean('is_demo')->default(false)->index();
            $table->timestamps();

            $table->unique(['user_id', 'calculator_id', 'month']);
            $table->index(['calculator_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_records');
    }
};
