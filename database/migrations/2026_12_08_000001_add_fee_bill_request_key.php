<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /** Add replay protection while leaving any existing bill records intact. */
    public function up(): void
    {
        Schema::table('fee_bills', function (Blueprint $table): void {
            $table->uuid('request_key')->nullable();
            $table->unique(['tenant_id', 'request_key'], 'fee_bills_tenant_request_unique');
        });
    }

    public function down(): void
    {
        Schema::table('fee_bills', function (Blueprint $table): void {
            $table->dropUnique('fee_bills_tenant_request_unique');
            $table->dropColumn('request_key');
        });
    }
};
