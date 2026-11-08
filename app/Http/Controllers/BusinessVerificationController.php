<?php
namespace App\Http\Controllers;

use App\Mail\BusinessVerificationMail;
use App\Models\BusinessVerification;
use App\Models\SystemSetting;
use Google\Cloud\Storage\StorageClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class BusinessVerificationController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function __construct()
    {
        $storage = new StorageClient([
            'projectId' => config('filesystems.disks.gcs.project_id'),
            'keyFilePath' => storage_path('app/gcp-key.json')
        ]);

        $this->bucket = $storage->bucket(config('filesystems.disks.gcs.bucket'));
    }
    public function index(Request $request)
    {
        $search = $request->input('search');
        $filter = $request->input('filter', 'pending');
        $perPage = $request->input('per_page', 10);

        $query = BusinessVerification::with([
            'user:id,name,email,channel_name,contact,avatar,username,is_verified',
        ])->latest('id');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('business_email', 'like', "%{$search}%")
                    ->orWhere('business_phone', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('channel_name', 'like', "%{$search}%");
                    });
            });
        }

        $businessVerifications = $query->where('status', $filter)->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Business verifications retrieved successfully.',
            'data' => $businessVerifications,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'business_email' => 'required|email|max:255',
            'business_phone' => 'required|string|max:20',
            'business_banner' => 'required|mimes:png,jpg,jpeg|max:10240',
        ]);
        $user = Auth::user();

        $business_verification = new BusinessVerification();
        $business_verification->user_id = $user->id;
        $business_verification->business_email = $request->business_email;
        $business_verification->business_phone = $request->business_phone;
        $business_verification->status = 'pending';

        if ($request->hasFile('business_banner')) {
            $business_banner = $request->file('business_banner');
            $fileName = time() . '_' . Str::random(10) . '.' . $business_banner->getClientOriginalExtension();
            $this->bucket->upload(
                file_get_contents($business_banner),
                ['name' => 'business_banners/' . $fileName]
            );
            $business_verification->business_banner = "https://storage.googleapis.com/mytsv/business_banners/" . $fileName;
        }
        $business_verification->save();

        return response()->json([
            'status' => 'success',
            'message' => '',
            'message' => 'Business verification request submitted successfully.',
            'data' => $business_verification,
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $request->validate([
            'type' => 'required|in:accept,reject',
            'admin_note' => 'required_if:type,reject|string',
        ]);

        $businessVerification = BusinessVerification::with('user')->findOrFail($id);

        if ($request->type === 'accept') {
            $businessVerification->status = 'approved';

            $businessVerification->user->is_verified = true;
            $businessVerification->user->save();
        } else {
            $businessVerification->status = 'rejected';
            $businessVerification->admin_note = $request->admin_note;
        }

        $businessVerification->reviewed_at = now();
        $businessVerification->reviewed_by = Auth::id();
        $businessVerification->save();

        $mailData = [
            'user_name' => $businessVerification->user->name,
            'status' => $businessVerification->status,
            'admin_note' => $businessVerification->admin_note,
        ];

        Mail::to($businessVerification->user->email)
            ->send(new BusinessVerificationMail($mailData));

        return response()->json([
            'status' => 'success',
            'message' => "Business verification {$request->type} successfully.",
            'data' => $businessVerification,
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        try {
            $businessVerification = BusinessVerification::findOrFail($id);

            if ($businessVerification->business_banner) {
                $thumbnailName = basename($businessVerification->business_banner);
                $thumbnailObject = $this->bucket->object('business_banners/' . $thumbnailName);

                if ($thumbnailObject->exists()) {
                    $thumbnailObject->delete();
                }
            }
            $businessVerification->delete();

            return response()->json([
                'status' => 'success',
                'message' => 'Business verification deleted successfully.',
            ], 200);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {

            return response()->json([
                'status' => 'error',
                'message' => 'Business verification not found.',
            ], 404);

        } catch (\Throwable $th) {

            return response()->json([
                'status' => 'error',
                'message' => 'Something went wrong while deleting.',
            ], 500);
        }
    }

    public function updateMessage()
    {
        $setting = SystemSetting::findOrFail(1);
        $setting->business_verification_message = request('message');
        $setting->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Business verification message updated successfully.',
            'data' => $setting,
        ], 200);
    }

    public function getMessage()
    {
        $setting = SystemSetting::findOrFail(1);
        return response()->json([
            'status' => 'success',
            'message' => 'Business verification message retreived successfully.',
            'data' => $setting,
        ], 200);
    }

}
