<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->string('name');
            $table->string('company');
            $table->string('email')->unique();

            $table->enum('status', ['active', 'inactive', 'pending'])
                  ->default('pending');

            $table->boolean('is_public')->nullable()->default(false);
            $table->boolean('is_viewer')->nullable()->default(false);
            $table->boolean('is_sale')->nullable()->default(false);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
