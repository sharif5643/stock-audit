<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock Audit App's own database: only the counting process. Products, branches and stock stay in each
 * shop's system (single source of truth); here we keep their ids, a read-only snapshot and what was counted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('api_base_url', 255)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('audit_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('shops');
            $table->string('audit_no', 40)->unique();             // sent to the shop as audit_ref
            $table->uuid('main_location_id');
            $table->string('location_name', 120);
            $table->uuid('main_warehouse_id');
            $table->string('warehouse_code', 40);
            $table->string('scope', 20);                           // full | phones
            // counting → submitted (waiting for the shop) → approved | rejected | matched; or cancelled
            $table->string('status', 20)->default('counting');
            $table->unsignedBigInteger('snapshot_seq');
            $table->timestamp('snapshot_at');
            $table->uuid('counter_user_id');                       // the counter's user id in that shop's system
            $table->string('counter_name', 120);
            $table->json('extra_scans')->nullable();               // scanned values not belonging to the snapshot
            $table->uuid('idempotency_key');
            $table->timestamp('submitted_at')->nullable();
            $table->string('main_count_no', 40)->nullable();
            $table->string('main_adjustment_no', 40)->nullable();
            $table->json('main_result')->nullable();               // last answer from the shop
            $table->timestamps();
            $table->index(['shop_id', 'counter_user_id', 'created_at']);
        });

        Schema::create('audit_stock_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('audit_session_id')->constrained('audit_sessions')->cascadeOnDelete();
            $table->uuid('main_variant_id');
            $table->string('sku', 80);
            $table->string('name', 255);
            $table->json('barcodes');
            $table->string('count_by', 10);                        // quantity | unit
            $table->integer('system_qty');                         // as of snapshot_seq — never shown to the counter
            $table->json('units')->nullable();                     // [{id, values: [...]}] for phones
            $table->boolean('added_during_count')->default(false); // scanned but had no stock at the snapshot
            $table->unique(['audit_session_id', 'main_variant_id']);
        });

        Schema::create('audit_session_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('audit_session_id')->constrained('audit_sessions')->cascadeOnDelete();
            $table->uuid('main_variant_id');
            $table->integer('counted_qty')->default(0);
            $table->json('scanned')->nullable();                   // phone IMEI / serials seen
            $table->unsignedBigInteger('seq_at_count');            // shop ledger position when last counted
            $table->unsignedTinyInteger('round')->default(1);      // 2 = recounted
            $table->boolean('needs_recount')->default(false);      // set from the results page; counts as "not counted yet"
            $table->timestamp('counted_at');
            $table->timestamps();
            $table->unique(['audit_session_id', 'main_variant_id']);
        });

        Schema::create('audit_approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('audit_session_id')->constrained('audit_sessions')->cascadeOnDelete();
            // submit | recount | status | cancel — the shop owner approves in the shop's system, this is the record
            $table->string('action', 20);
            $table->string('by_name', 120);
            $table->string('note', 500)->nullable();
            $table->json('main_response')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('audit_session_id')->nullable()->index();
            $table->uuid('shop_id')->nullable();
            $table->string('user_name', 120)->nullable();
            $table->string('event', 60);
            $table->json('data')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'audit_approvals', 'audit_session_items', 'audit_stock_snapshots', 'audit_sessions', 'shops'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
