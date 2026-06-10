<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('channels', function (Blueprint $table) {
            // id dạng string như "ch-1"
            $table->string('id')->primary();

            $table->string('name');
            $table->text('description')->nullable();

            // type: general | private | direct ...
            $table->string('type')->index();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channels');
    }
};
