<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('manager_two_factor', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->unsignedInteger('user_id')->primary();
            $table->text('secret')->nullable();
            $table->text('pending_secret')->nullable();
            $table->unsignedBigInteger('pending_until')->default(0);
            $table->text('recovery_hashes')->nullable();
            $table->bigInteger('last_step')->default(-1);
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedBigInteger('window_until')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manager_two_factor');
    }
};
