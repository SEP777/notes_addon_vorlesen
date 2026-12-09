<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Gewählter Sprecher pro Konto.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vorlesen_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('voice', 40);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vorlesen_settings');
    }
};
