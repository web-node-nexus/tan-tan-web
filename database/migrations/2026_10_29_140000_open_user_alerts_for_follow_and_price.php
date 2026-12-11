<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL refuses to drop the unique index while an FK still depends on it.
        Schema::table('user_alerts', function (Blueprint $table): void {
            $table->dropForeign(['saved_search_id']);
            $table->dropForeign(['listing_id']);
        });

        Schema::table('user_alerts', function (Blueprint $table): void {
            $table->dropUnique(['saved_search_id', 'listing_id']);
            if (! Schema::hasColumn('user_alerts', 'kind')) {
                $table->string('kind', 24)->default('saved_search')->after('user_id');
            }
            if (! Schema::hasColumn('user_alerts', 'dedupe')) {
                $table->string('dedupe', 120)->nullable()->unique()->after('kind');
            }
        });

        Schema::table('user_alerts', function (Blueprint $table): void {
            $table->unsignedBigInteger('saved_search_id')->nullable()->change();
            $table->foreign('saved_search_id')->references('id')->on('saved_searches')->nullOnDelete();
            $table->foreign('listing_id')->references('id')->on('listings')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('user_alerts', function (Blueprint $table): void {
            $table->dropForeign(['saved_search_id']);
            $table->dropForeign(['listing_id']);
        });

        Schema::table('user_alerts', function (Blueprint $table): void {
            $table->unsignedBigInteger('saved_search_id')->nullable(false)->change();
            if (Schema::hasColumn('user_alerts', 'dedupe')) {
                $table->dropUnique(['dedupe']);
                $table->dropColumn('dedupe');
            }
            if (Schema::hasColumn('user_alerts', 'kind')) {
                $table->dropColumn('kind');
            }
            $table->unique(['saved_search_id', 'listing_id']);
            $table->foreign('saved_search_id')->references('id')->on('saved_searches')->cascadeOnDelete();
            $table->foreign('listing_id')->references('id')->on('listings')->cascadeOnDelete();
        });
    }
};
