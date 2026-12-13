<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('display_name', 150)->nullable();
            $table->string('phone', 32)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('avatar_path', 512)->nullable();
            $table->text('bio')->nullable();
            $table->timestamps();

            $table->foreign('country_code')
                ->references('code')
                ->on('countries')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_profiles');
    }
};
