<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_report_views', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('report_key', 64);
            $table->string('name', 100);
            $table->json('filters');
            $table->timestamps();

            $table->unique(['user_id', 'report_key', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_report_views');
    }
};
