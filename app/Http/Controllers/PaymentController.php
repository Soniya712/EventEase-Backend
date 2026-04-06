<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    // Step 1: Initiate eSewa v1 payment
    public function initiateEsewa(Request $request)
    {
        $request->validate([
            'booking_id' => 'required|integer|exists:bookings,id',
        ]);

        $user = $request->user();
        $booking = Booking::where('user_id', $user->id)->findOrFail($request->booking_id);

        if ($booking->payment_status === 'paid') {
            return response()->json(['error' => 'Already paid'], 400);
        }
        if ($booking->status !== 'confirmed') {
            return response()->json(['error' => 'Booking not confirmed'], 400);
        }

        $amount = (int) $booking->total_amount; // e.g., 300000
        $merchantCode = env('ESEWA_MERCHANT_CODE');
        $secretKey = env('ESEWA_SECRET_KEY');
        $successUrl = env('ESEWA_SUCCESS_URL');
        $failureUrl = env('ESEWA_FAILURE_URL');
        $transactionUuid = $booking->id . '_' . time();

        // v1 signature: HMAC-SHA256 of concatenated string
        $signature = hash_hmac('sha256', 
            "total_amount={$amount},transaction_uuid={$transactionUuid},product_code={$merchantCode}", 
            $secretKey
        );

        $formData = [
            'amt' => $amount,               // total amount
            'txAmt' => 0,                  // tax amount
            'psc' => 0,                    // service charge
            'pdc' => 0,                    // delivery charge
            'tAmt' => $amount,             // total amount = amt + txAmt + psc + pdc
            'pid' => $transactionUuid,     // product ID (unique)
            'scd' => $merchantCode,        // merchant code
            'su' => $successUrl,
            'fu' => $failureUrl,
            'signature' => $signature,
        ];

        Log::info('eSewa v1 Initiate', $formData);

        return response()->json(['formData' => $formData]);
    }

    // Step 2: eSewa success callback (v1 returns GET parameters)
    public function esewaSuccess(Request $request)
    {
        Log::info('eSewa v1 Success Callback', $request->all());

        $pid = $request->query('pid');          // transaction_uuid
        $amt = $request->query('amt');
        $refId = $request->query('refId');
        $oid = $request->query('oid');          // optional

        if (!$pid || !$refId) {
            return redirect(env('FRONTEND_URL') . '/my-bookings?payment=failed');
        }

        // Verify with eSewa v1 status API
        $verified = $this->verifyEsewaV1Payment($pid, $amt, $refId);
        
        if ($verified) {
            $bookingId = explode('_', $pid)[0];
            $booking = Booking::find($bookingId);
            if ($booking && $booking->payment_status !== 'paid') {
                $booking->payment_status = 'paid';
                $booking->advance_payment_date = now();
                $booking->save();
            }
            return redirect(env('FRONTEND_URL') . '/my-bookings?payment=success');
        }

        return redirect(env('FRONTEND_URL') . '/my-bookings?payment=failed');
    }

    // Step 3: eSewa failure callback
    public function esewaFailure(Request $request)
    {
        Log::info('eSewa v1 Failure Callback', $request->all());
        return redirect(env('FRONTEND_URL') . '/my-bookings?payment=failed');
    }

    // Verify payment with eSewa v1 status API
    private function verifyEsewaV1Payment($pid, $amt, $refId)
    {
        try {
            $merchantCode = env('ESEWA_MERCHANT_CODE');
            $response = Http::get('https://uat.esewa.com.np/epay/transrec', [
                'pid' => $pid,
                'amt' => $amt,
                'scd' => $merchantCode,
                'rid' => $refId,
            ]);

            // Response contains "Success" if payment is verified
            return str_contains($response->body(), 'Success');
        } catch (\Exception $e) {
            Log::error('eSewa v1 verification failed: ' . $e->getMessage());
            return false;
        }
    }
}