<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
{
    Schema::table('venues', function (Blueprint $table) {
        if (!Schema::hasColumn('venues', 'owner_id')) {
            $table->foreignId('owner_id')->nullable()->after('id')->constrained('users')->onDelete('set null');
        }
    });
}

public function down()
{
    Schema::table('venues', function (Blueprint $table) {
        $table->dropForeign(['owner_id']);
        $table->dropColumn('owner_id');
    });
}
};
