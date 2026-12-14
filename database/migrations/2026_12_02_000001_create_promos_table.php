<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promos', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('type', 20); // discount, cashback
            $table->string('value_type', 20); // fixed, percentage
            $table->unsignedBigInteger('value'); // cents (fixed) atau basis points 1% = 100 (percentage)
            $table->bigInteger('max_discount_cents')->nullable();
            $table->bigInteger('min_transaction_cents')->default(0);
            $table->unsignedInteger('quota')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->unsignedInteger('per_user_limit')->default(1);
            $table->bigInteger('budget_limit_cents')->nullable();
            $table->bigInteger('budget_used_cents')->default(0);
            $table->foreignId('target_category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->foreignId('target_user_tier_id')->nullable()->constrained('user_tiers')->nullOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'starts_at', 'ends_at']);
            $table->index(['type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promos');
    }
};
