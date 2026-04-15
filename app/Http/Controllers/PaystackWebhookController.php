<?php

namespace App\Http\Controllers;

use App\Http\Controllers\FailedPaymentController;
use App\Models\FailedBooking;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

class PaystackWebhookController extends Controller
{
    /**
     * Handle Paystack webhook events.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function handle(Request $request)
    {
        try {
            // Retrieve the request's body (raw content as per Paystack docs)
            $payload = $request->getContent();

            // Verify the webhook signature (HMAC SHA512 as per Paystack docs)
            $signature = $request->header('x-paystack-signature');
            $secret = config('paystack.secretKey');

            if (empty($secret)) {
                Log::error('Paystack webhook secret key not configured');

                return response()->json(['message' => 'Webhook secret not configured'], 500);
            }

            // Compute HMAC SHA512 signature of the payload using secret key
            $computedSignature = hash_hmac('sha512', $payload, $secret);

            // Verify signature matches (as per Paystack documentation)
            if ($signature !== $computedSignature) {
                Log::warning('Paystack webhook signature verification failed', [
                    'received' => $signature,
                    'computed' => $computedSignature,
                ]);

                return response()->json(['message' => 'Invalid signature'], 400);
            }

            // Decode the JSON payload
            $event = json_decode($payload, true);

            // Validate event structure
            if (!isset($event['event']) || !isset($event['data'])) {
                Log::warning('Paystack webhook: Invalid event structure', ['event' => $event]);

                return response()->json(['message' => 'Invalid event structure'], 400);
            }

            // Log webhook for debugging
            \DB::table('webhook_test')->insert(['data' => json_encode($event)]);

            // Send webhook data to webhook.site for testing
            try {
                Http::post('https://webhook.site/fd150fa3-dd34-4825-854c-f6292c6331ca', [
                    'type' => 'webhook',
                    'event' => $event['event'],
                    'data' => $event['data'],
                    'timestamp' => now()->toIso8601String(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('Failed to send webhook data to webhook.site', ['error' => $e->getMessage()]);
            }

            // Handle the event based on event type
            switch ($event['event']) {
                case 'charge.success':
                    $this->handleChargeSuccess($event['data']);

                    break;

                case 'charge.failed':
                    $this->handleChargeFailed($event['data']);

                    break;

                default:
                    Log::info('Paystack webhook event not handled', ['event' => $event['event']]);

                    // Return 200 OK even for unhandled events (as per Paystack docs)
                    return response()->json(['message' => 'Event not handled'], 200);
            }

            // Return 200 OK to acknowledge receipt (as per Paystack documentation)
            return response()->json(['status' => 'success'], 200);
        } catch (\Throwable $th) {
            Log::error('Paystack webhook error', [
                'message' => $th->getMessage(),
                'trace' => $th->getTraceAsString(),
            ]);

            return response()->json(['message' => 'Webhook processing failed'], 500);
        }
    }

    /**
     * Handle successful charge event.
     */
    protected function handleChargeSuccess(array $data): void
    {
        try {
            // Log received webhook data for debugging
            Log::info('Paystack webhook: charge.success received', [
                'reference' => $data['reference'] ?? null,
                'order_number' => $data['metadata']['order_number'] ?? null,
                'status' => $data['status'] ?? null,
                'gateway_response' => $data['gateway_response'] ?? null,
            ]);

            // Paystack reference is stored in data.reference
            $reference = $data['reference'] ?? null;

            if (empty($reference)) {
                Log::warning('Paystack webhook: reference not found in charge.success event');

                return;
            }

            // Check if transaction already exists (prevent duplicate bookings)
            $existingTransaction = \DB::table('transactions')->where(['txn_id' => $reference])->first();

            if (!empty($existingTransaction)) {
                Log::info('Paystack webhook: Transaction already processed', ['reference' => $reference]);

                return;
            }

            // Find failed booking by order_number stored in metadata or reference
            // Paystack allows metadata to be passed, check if order_number is in metadata
            $orderNumber = $data['metadata']['order_number'] ?? $reference;

            $failedBooking = FailedBooking::whereJsonContains('pre_payment->order_number', $orderNumber)
                ->orWhere('orderId', $orderNumber)
                ->first();

            if (empty($failedBooking)) {
                Log::warning('Paystack webhook: Failed booking not found', ['order_number' => $orderNumber, 'reference' => $reference]);

                return;
            }

            // Check if booking is already successful
            if ($failedBooking->success == 1) {
                Log::info('Paystack webhook: Booking already processed successfully', [
                    'order_number' => $orderNumber,
                    'reference' => $reference,
                    'failed_booking_id' => $failedBooking->id,
                ]);

                return;
            }

            // Check if payment failed
            if ($failedBooking->payment_failed == 1) {
                Log::info('Paystack webhook: Booking marked as payment failed, skipping', [
                    'order_number' => $orderNumber,
                    'reference' => $reference,
                    'failed_booking_id' => $failedBooking->id,
                ]);

                return;
            }

            // Get user and login
            $user = User::find($failedBooking->customer_id);

            if (empty($user)) {
                Log::error('Paystack webhook: User not found', ['customer_id' => $failedBooking->customer_id]);

                return;
            }

            Auth::login($user);

            // Process the booking
            $failedPaymentController = new FailedPaymentController;
            $failedPaymentController->WebhookPaystackMakeBooking($failedBooking, $data);
        } catch (\Throwable $th) {
            Log::error('Paystack webhook handleChargeSuccess error', [
                'message' => $th->getMessage(),
                'trace' => $th->getTraceAsString(),
            ]);
        }
    }

    /**
     * Handle failed charge event.
     */
    protected function handleChargeFailed(array $data): void
    {
        try {
            $reference = $data['reference'] ?? null;

            if (empty($reference)) {
                return;
            }

            $orderNumber = $data['metadata']['order_number'] ?? $reference;

            FailedBooking::whereJsonContains('pre_payment->order_number', $orderNumber)
                ->orWhere('orderId', $orderNumber)
                ->where(['success' => 0, 'payment_failed' => 0])
                ->update(['payment_failed' => 1]);

            Log::info('Paystack webhook: Charge failed marked', ['order_number' => $orderNumber]);
        } catch (\Throwable $th) {
            Log::error('Paystack webhook handleChargeFailed error', [
                'message' => $th->getMessage(),
            ]);
        }
    }
}
