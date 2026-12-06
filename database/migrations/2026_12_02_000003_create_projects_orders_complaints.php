<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->foreignId('pic_id')->constrained('users')->restrictOnDelete();
            $table->date('start_date');
            $table->date('target_date')->nullable();
            $table->string('status', 30)->default('belum_dimulai');
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['status', 'target_date']);
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->foreign('project_id')->references('id')->on('projects')->nullOnDelete();
        });

        Schema::create('project_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'user_id']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('code', 30)->unique();
            $table->string('invoice_code', 50)->unique();
            $table->timestamp('invoice_sent_at')->nullable();
            $table->string('company_name', 150);
            $table->string('pic_name', 100);
            $table->string('phone', 20);
            $table->text('shipping_address');
            $table->text('notes')->nullable();
            $table->boolean('is_self_pickup')->default(false);
            $table->string('status', 30)->default('order_baru');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'status']);
            $table->index('completed_at');
            $table->index('company_name');
            $table->index('pic_name');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('source', 20)->default('manual');
            $table->string('name', 150);
            $table->string('unit', 20)->default('pcs');
            $table->unsignedInteger('qty');
            $table->decimal('unit_price', 15, 2);
            $table->boolean('tracks_stock')->default(true);
            $table->text('notes')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->date('complaint_date');
            $table->text('description');
            $table->string('status', 30)->default('baru');
            $table->text('resolution')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaints');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('project_members');
        Schema::dropIfExists('projects');
    }
};
