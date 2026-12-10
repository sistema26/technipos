<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('business_id')->nullable()->after('id')->constrained('businesses')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->after('business_id')->constrained('branches')->nullOnDelete();
            $table->string('phone', 50)->nullable()->after('email');
            $table->boolean('is_active')->default(true)->after('remember_token')->index();
            $table->json('appearance_preferences')->nullable()->after('is_active');

            $table->index(['business_id', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'branch_id']);
            $table->dropIndex(['is_active']);
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('business_id');
            $table->dropColumn(['phone', 'is_active', 'appearance_preferences']);
        });
    }
};
