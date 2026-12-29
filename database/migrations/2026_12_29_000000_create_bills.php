<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bills', function (Blueprint $table) {
            $table->id();
            $table->string('merchant_name')->nullable();
            $table->char('public_token', 64)->unique();
            $table->char('host_token_hash', 64)->unique();
            $table->unsignedSmallInteger('expected_participants');
            foreach (['tax', 'service_charge', 'discount'] as $charge) {
                $table->unsignedBigInteger($charge)->default(0);
                $table->enum($charge.'_method', ['equal', 'proportional'])->default('proportional');
            }
            $table->boolean('tax_included')->default(false);
            $table->boolean('service_charge_included')->default(false);
            $table->unsignedBigInteger('printed_total')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        Schema::create('bill_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->timestamps();
        });

        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->char('edit_token_hash', 64)->unique();
            $table->unsignedSmallInteger('slot');
            $table->unique(['bill_id', 'slot']);
            $table->timestamps();
        });

        Schema::create('item_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedSmallInteger('expected_sharers');
            $table->timestamps();
        });

        Schema::create('allocation_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_allocation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('slot');
            $table->unique(['item_allocation_id', 'slot']);
            $table->unique(['item_allocation_id', 'participant_id'], 'unique_membership');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['allocation_members', 'item_allocations', 'participants', 'bill_items', 'bills'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
