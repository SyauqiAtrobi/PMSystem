<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->date('expense_date');
            $table->decimal('amount', 15, 2);
            $table->text('description');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->timestamps();
            $table->index(['project_id', 'expense_date']);
        });

        Schema::create('expense_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('unit', 20)->default('pcs');
            $table->unsignedInteger('qty');
            $table->decimal('unit_price', 15, 2);
            $table->timestamps();
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_item_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('return_id')->nullable();
            $table->unsignedInteger('qty');
            $table->date('received_date');
            $table->text('notes')->nullable();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->timestamps();
            $table->index('received_date');
        });

        Schema::create('stock_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_item_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('source_lot_id')->nullable()->constrained('stock_lots')->nullOnDelete();
            $table->foreignId('origin_project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->string('name', 150);
            $table->string('unit', 20)->default('pcs');
            $table->decimal('unit_cost', 15, 2);
            $table->unsignedInteger('qty_on_hand')->default(0);
            $table->unsignedInteger('qty_reserved')->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'name']);
        });

        Schema::create('stock_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_lot_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->string('status', 20)->default('reserved');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['order_item_id', 'status']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_lot_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->integer('qty');
            $table->decimal('unit_cost', 15, 2);
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference_type', 100)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('stock_movements')->nullOnDelete();
            $table->date('occurred_on');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'type', 'occurred_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_allocations');
        Schema::dropIfExists('stock_lots');
        Schema::dropIfExists('goods_receipts');
        Schema::dropIfExists('expense_items');
        Schema::dropIfExists('expenses');
    }
};
