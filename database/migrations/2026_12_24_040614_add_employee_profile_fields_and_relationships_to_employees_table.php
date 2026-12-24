<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('father_name')->nullable();
            $table->string('mother_name')->nullable();
            $table->string('marital_status')->nullable();
            $table->string('blood_group')->nullable();
            $table->text('present_address')->nullable();
            $table->text('permanent_address')->nullable();
            $table->string('tin_number')->nullable();
            $table->foreignId('branch_id')
                ->nullable()
                ->constrained('branches')
                ->nullOnDelete();

            $table->unique('user_id', 'employees_user_id_unique');
            $table->foreign('user_id', 'employees_user_id_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropForeign('employees_user_id_foreign');
            $table->dropForeign('employees_branch_id_foreign');
            $table->dropUnique('employees_user_id_unique');
            $table->dropColumn([
                'father_name',
                'mother_name',
                'marital_status',
                'blood_group',
                'present_address',
                'permanent_address',
                'tin_number',
                'branch_id',
            ]);
        });
    }
};
