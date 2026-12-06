<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('type', 20);
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('expense_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('stock_lot_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('stock_allocation_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('is_undelivered')->default(false);
            $table->unsignedInteger('qty');
            $table->decimal('unit_cost', 15, 2)->nullable();
            $table->decimal('credit_amount', 15, 2)->default(0);
            $table->string('resolution', 20)->default('refund');
            $table->string('condition', 20)->nullable();
            $table->text('reason');
            $table->date('return_date');
            $table->string('status', 30)->default('diproses');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'type', 'status']);
            $table->index('return_date');
        });

        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->foreign('return_id')->references('id')->on('returns')->nullOnDelete();
        });

        Schema::table('stock_allocations', function (Blueprint $table) {
            $table->foreignId('return_id')->nullable()->after('order_item_id')->constrained()->nullOnDelete();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('return_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('direction', 20);
            $table->decimal('amount', 15, 2);
            $table->string('status', 30)->default('diproses');
            $table->date('realized_date')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['status', 'realized_date']);
        });

        Schema::create('loss_records', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('type', 30);
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stock_lot_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('return_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('refund_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('complaint_id')->nullable()->constrained()->nullOnDelete();
            $table->string('item_name', 150)->nullable();
            $table->unsignedInteger('qty')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->date('incident_date');
            $table->string('cause', 150)->nullable();
            $table->text('description');
            $table->string('status', 30)->default('dilaporkan');
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->timestamps();
            $table->unique(['type', 'return_id']);
            $table->index(['project_id', 'status', 'incident_date']);
        });

        Schema::create('financial_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('type', 20);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['name', 'type']);
        });

        Schema::create('financial_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('type', 20);
            $table->foreignId('category_id')->constrained('financial_categories')->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->date('transaction_date');
            $table->decimal('amount', 15, 2);
            $table->text('description');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->timestamps();
            $table->index(['type', 'transaction_date']);
            $table->index('project_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_transactions');
        Schema::dropIfExists('financial_categories');
        Schema::dropIfExists('loss_records');
        Schema::dropIfExists('refunds');

        Schema::table('stock_allocations', function (Blueprint $table) {
            $table->dropForeign(['return_id']);
            $table->dropColumn('return_id');
        });

        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->dropForeign(['return_id']);
        });

        Schema::dropIfExists('returns');
    }
};
