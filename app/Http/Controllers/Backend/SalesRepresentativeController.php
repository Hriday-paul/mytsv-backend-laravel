<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\SalesRepresentative;
use Exception;
use Google\Cloud\Storage\StorageClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SalesRepresentativeController extends Controller
{

    public function __construct()
    {
        $storage = new StorageClient([
            'projectId' => config('filesystems.disks.gcs.project_id'),
            'keyFilePath' => storage_path('app/gcp-key.json')
        ]);

        $this->bucket = $storage->bucket(config('filesystems.disks.gcs.bucket'));
    }
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $sales_representatives = SalesRepresentative::latest('id');
        if ($request->search) {
            $sales_representatives = $sales_representatives->where(function ($query) use ($request) {
                $query->where('name', 'like', '%' . $request->search . '%')->orWhere('phone', 'like', '%' . $request->search . '%')->orWhere('location', 'like', '%' . $request->search . '%');
            });
        }

        $sales_representatives = $sales_representatives->paginate($request->per_page ?? 10);
        return response()->json([
            'status' => true,
            'message' => 'Sales representative retreived successfully.',
            'data' => $sales_representatives,
        ], 200);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'photo' => 'sometimes|image|mimes:png,jpg|max:10240',
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:15',
            'email' => 'required|email',
            'location' => 'required|string',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();
            return response()->json([
                'message' => $firstError,
                'errors' => $validator->errors(),
            ], 422);
        }
        $secret_key = 'SL' . rand(1000, 9999);
        $sales_representatives = new SalesRepresentative();
        $sales_representatives->name = $request->name;
        $sales_representatives->secret_key = $secret_key;
        $sales_representatives->phone = $request->phone;
        $sales_representatives->email = $request->email;
        $sales_representatives->location = $request->location;

        if ($request->hasFile('photo')) {
            $photo = $request->file('photo');
            $fileName = time() . '_' . Str::random(10) . '.' . $photo->getClientOriginalExtension();
            $this->bucket->upload(
                file_get_contents($photo),
                ['name' => 'representatives/' . $fileName]
            );
            $sales_representatives->photo = "https://storage.googleapis.com/mytsv/representatives/" . $fileName;
        }

        $sales_representatives->save();
        return response()->json([
            'status' => true,
            'message' => 'Sales representative created successfully.',
            'data' => $sales_representatives,
        ], 200);
    }
    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $sales_representative = SalesRepresentative::with('users:id,sales_representative_id,channel_name,avatar,created_at,username')
            ->findOrFail($id);

        foreach ($sales_representative->users as $user) {
            $user->created_at_date_formatted = $user->created_at ? $user->created_at->format('d M Y') : null;
            $user->created_at_time_formatted = $user->created_at ? $user->created_at->format(' h:i A') : null;
        }

        return response()->json([
            'status' => true,
            'message' => 'Sales representative detail retrieved successfully.',
            'data' => $sales_representative,
        ], 200);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        try {
            $sales_representative = SalesRepresentative::findOrFail($id);
            if ($sales_representative) {
                $has_user = $sales_representative->users()->count();
                if ($has_user) {
                    return response()->json([
                        'status' => false,
                        'message' => 'You cannot delete this sales representative. There are related users.',
                        'data' => null,
                    ], 200);
                }
            }

            if ($sales_representative) {
                $thumbnailName = basename($sales_representative->photo);
                $thumbnailObject = $this->bucket->object('representatives/' . $thumbnailName);

                if ($thumbnailObject->exists()) {
                    $thumbnailObject->delete();
                }
            }
            $sales_representative->delete();

            return response()->json([
                'status' => true,
                'message' => 'Sales representative deleted successfully.',
                'data' => $sales_representative,
            ], 200);
        } catch (Exception $e) {
            Log::error('Sales representative deleted error: ' . $e->getMessage());
            return response()->json([
                'status' => false,
                'message' => 'data not found',
            ]);
        }
    }
}
