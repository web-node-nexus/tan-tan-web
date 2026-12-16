<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_alerts', function (Blueprint $table): void {
            $table->dropForeign(['listing_id']);
        });

        Schema::table('user_alerts', function (Blueprint $table): void {
            $table->unsignedBigInteger('listing_id')->nullable()->change();
            $table->foreign('listing_id')->references('id')->on('listings')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('user_alerts', function (Blueprint $table): void {
            $table->dropForeign(['listing_id']);
        });

        Schema::table('user_alerts', function (Blueprint $table): void {
            $table->unsignedBigInteger('listing_id')->nullable(false)->change();
            $table->foreign('listing_id')->references('id')->on('listings')->cascadeOnDelete();
        });
    }
};
