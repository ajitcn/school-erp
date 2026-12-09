<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /** Create bill records without changing existing dues or payments. */
    public function up(): void
    {
        Schema::create('fee_bills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference', 64)->unique();
            $table->decimal('total_amount', 12, 2);
            $table->timestamps();
            $table->index(['tenant_id', 'student_id', 'academic_year_id'], 'fee_bills_tenant_student_year_idx');
        });

        Schema::create('fee_bill_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('fee_bill_id')->constrained()->restrictOnDelete();
            $table->foreignId('fee_structure_id')->constrained()->restrictOnDelete();
            $table->string('description', 255);
            $table->decimal('amount', 12, 2);
            $table->timestamps();
            $table->unique(['fee_bill_id', 'fee_structure_id'], 'fee_bill_items_bill_plan_unique');
        });

        Schema::create('fee_bill_installments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('fee_bill_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('installment_number');
            $table->date('due_date');
            $table->decimal('amount', 12, 2);
            $table->timestamps();
            $table->unique(['fee_bill_id', 'installment_number'], 'fee_bill_installments_number_unique');
        });

        Schema::create('fee_bill_assignment_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('fee_bill_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('fee_bill_installment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('student_fee_assignment_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique('student_fee_assignment_id', 'fee_bill_assignment_link_unique');
        });
    }

    /** Remove only the new bill tables, in dependency order. */
    public function down(): void
    {
        Schema::dropIfExists('fee_bill_assignment_links');
        Schema::dropIfExists('fee_bill_installments');
        Schema::dropIfExists('fee_bill_items');
        Schema::dropIfExists('fee_bills');
    }
};
