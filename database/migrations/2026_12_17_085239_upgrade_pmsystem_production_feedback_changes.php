<?php

use App\Enums\Permission;
use App\Enums\RoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('telegram_username', 100)->nullable()->after('phone');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('physical_invoice_required')->default(false)->after('invoice_sent_at');
            $table->boolean('physical_invoice_sent')->default(false)->after('physical_invoice_required');
            $table->string('courier_option', 100)->nullable()->after('is_self_pickup');
            $table->boolean('issue_bupot')->default(false)->after('courier_option');
            $table->decimal('package_price', 15, 2)->nullable()->after('issue_bupot');
            $table->decimal('package_qty', 12, 3)->nullable()->after('package_price');
            $table->decimal('shipping_cost', 15, 2)->default(0)->after('package_qty');
            $table->decimal('tax_percent', 5, 2)->default(0)->after('shipping_cost');
            $table->decimal('tax_amount', 15, 2)->default(0)->after('tax_percent');
            $table->string('payment_terms', 100)->nullable()->after('tax_amount');
        });

        Schema::create('order_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('courier_name', 100);
            $table->string('tracking_number', 255)->nullable();
            $table->date('shipped_date')->nullable();
            $table->decimal('customer_shipping_cost', 15, 2)->default(0);
            $table->decimal('actual_shipping_cost', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['order_id', 'shipped_date']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('qty', 12, 3)->change();
            $table->decimal('unit_price', 15, 2)->default(0)->change();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropForeign(['project_id']);
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->unsignedBigInteger('project_id')->nullable()->change();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->string('category', 40)->default('proyek')->after('project_id');
            $table->decimal('shipping_cost', 15, 2)->default(0)->after('amount');
            $table->decimal('discount_amount', 15, 2)->default(0)->after('shipping_cost');
            $table->decimal('dp_percentage', 5, 2)->nullable()->after('discount_amount');
            $table->decimal('dp_amount', 15, 2)->nullable()->after('dp_percentage');
        });

        Schema::table('expense_items', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('expense_id')->constrained()->restrictOnDelete();
            $table->decimal('qty', 12, 3)->change();
        });

        // Backfill existing expense_items.project_id from their parent expense so multi-project queries stay consistent.
        DB::statement('UPDATE expense_items INNER JOIN expenses ON expenses.id = expense_items.expense_id SET expense_items.project_id = expenses.project_id WHERE expense_items.project_id IS NULL');

        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->decimal('qty', 12, 3)->change();
        });

        Schema::table('stock_lots', function (Blueprint $table) {
            $table->string('sku', 60)->nullable()->after('name');
            $table->string('category', 80)->nullable()->after('sku');
            $table->text('notes')->nullable()->after('unit');
            $table->decimal('qty_on_hand', 12, 3)->default(0)->change();
            $table->decimal('qty_reserved', 12, 3)->default(0)->change();
        });

        Schema::table('stock_allocations', function (Blueprint $table) {
            $table->decimal('qty', 12, 3)->change();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->decimal('qty', 12, 3)->change();
        });

        Schema::table('returns', function (Blueprint $table) {
            $table->dropForeign(['project_id']);
        });

        Schema::table('returns', function (Blueprint $table) {
            $table->unsignedBigInteger('project_id')->nullable()->change();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->decimal('qty', 12, 3)->change();
        });

        Schema::table('loss_records', function (Blueprint $table) {
            $table->decimal('qty', 12, 3)->nullable()->change();
        });

        // Ensure all roles (including Owner, Finance, Purchase, Admin, Staff) exist with default permissions on production.
        $now = now();

        foreach (RoleName::cases() as $roleName) {
            $roleId = DB::table('roles')->where('name', $roleName->value)->value('id');

            if ($roleId === null) {
                $roleId = DB::table('roles')->insertGetId([
                    'name' => $roleName->value,
                    'label' => $roleName->label(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                foreach (Permission::defaultsFor($roleName) as $permission) {
                    DB::table('role_permissions')->insertOrIgnore([
                        'role_id' => $roleId,
                        'permission' => $permission->value,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('loss_records', function (Blueprint $table) {
            $table->unsignedInteger('qty')->nullable()->change();
        });

        Schema::table('returns', function (Blueprint $table) {
            $table->unsignedInteger('qty')->change();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->integer('qty')->change();
        });

        Schema::table('stock_allocations', function (Blueprint $table) {
            $table->unsignedInteger('qty')->change();
        });

        Schema::table('stock_lots', function (Blueprint $table) {
            $table->dropColumn(['sku', 'category', 'notes']);
            $table->unsignedInteger('qty_on_hand')->default(0)->change();
            $table->unsignedInteger('qty_reserved')->default(0)->change();
        });

        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->unsignedInteger('qty')->change();
        });

        Schema::table('expense_items', function (Blueprint $table) {
            $table->dropForeign(['project_id']);
            $table->dropColumn('project_id');
            $table->unsignedInteger('qty')->change();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn(['category', 'shipping_cost', 'discount_amount', 'dp_percentage', 'dp_amount']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedInteger('qty')->change();
        });

        Schema::dropIfExists('order_deliveries');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'physical_invoice_required', 'physical_invoice_sent', 'courier_option',
                'issue_bupot', 'package_price', 'package_qty', 'shipping_cost',
                'tax_percent', 'tax_amount', 'payment_terms',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('telegram_username');
        });
    }
};
