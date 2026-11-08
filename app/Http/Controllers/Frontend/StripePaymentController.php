<?php
namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Transactions;
use App\Models\User;
use App\Models\Video;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Stripe\PaymentIntent;
use Stripe\Stripe;

class StripePaymentController extends Controller
{
    public function paymentIntent(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string',
            'amount' => 'required',
            // 'payment_method' => 'required',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();
            return response()->json([
                'message' => $firstError,
                'errors'  => $validator->errors(),
            ], 422);
        }
        Stripe::setApiKey(env('STRIPE_SECRET'));
        try {
            $paymentIntent = PaymentIntent::create([
                'amount'                    => $request->amount * 100,
                'currency'                  => 'usd',
                // 'payment_method' => $request->payment_method,
                'automatic_payment_methods' => [
                    'enabled' => true,
                ],
                'metadata'                  => [
                    'service_name' => $request->reason,
                ],
            ]);
            return response()->json([
                'data' => $paymentIntent,
            ]);
        } catch (Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function paymentSuccess(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'reason'            => 'required|string',
            'user_id'           => 'required',
            'amount'            => 'required',
            'payment_intent_id' => 'required',
            'video_id'          => 'required_if:reason,Promoting Video',
            'promoted_until'    => 'required_if:reason,Promoting Video|date',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();
            return response()->json([
                'message' => $firstError,
                'errors'  => $validator->errors(),
            ], 422);
        }
        if ($request->reason == 'Onsite account creation') {
            $user         = User::find($request->user_id);
            $user->is_pay = 1;
            $user->save();
        }
        if ($request->reason == 'Promoting Video') {
            $video                 = Video::find($request->video_id);
            $video->is_promoted    = 1;
            $video->promoted_until = $request->promoted_until;
            $video->save();
        }
        $payment = Transactions::create([
            'user_id'           => $request->user_id,
            'reason'            => $request->reason,
            'amount'            => $request->amount,
            'payment_intent_id' => $request->payment_intent_id,
        ]);
        return response()->json([
            'status'  => true,
            'message' => 'Payment information stored successfully.',
            'data'    => $payment,
        ], 200);
    }
}
