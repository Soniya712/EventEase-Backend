<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {

            $table->date('confirmation_date')
                  ->nullable()
                  ->after('event_type');

            $table->date('advance_payment_date')
                  ->nullable()
                  ->after('confirmation_date');

            $table->enum('payment_status', [
                    'unpaid',
                    'partial',
                    'paid'
                ])
                ->default('unpaid')
                ->after('advance_payment_date');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn([
                'confirmation_date',
                'advance_payment_date',
                'payment_status'
            ]);
        });
    }
};
