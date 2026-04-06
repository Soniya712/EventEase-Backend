<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();

            // Relations
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('venue_id')->constrained()->onDelete('cascade');

            // Booking Info
            $table->date('event_date');
            $table->integer('guest_count');
            $table->string('event_type');

            // Dates
            $table->date('confirmation_date')->nullable();
            $table->date('advance_payment_date')->nullable();
            $table->date('advance_paid_at')->nullable();

            // Pricing
            $table->decimal('total_amount', 15, 2);
            $table->decimal('advance_paid', 10, 2)->default(0);
            $table->decimal('remaining_due', 10, 2)->default(0);

            // Payment
            $table->enum('payment_status', ['unpaid', 'partial', 'paid'])->default('unpaid');

            // Other
            $table->text('special_requests')->nullable();

            $table->enum('status', [
                'pending',
                'confirmed',
                'cancelled',
                'completed'
            ])->default('pending');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};