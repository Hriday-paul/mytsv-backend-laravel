<?php
namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\Transactions;
use Illuminate\Http\Request;
use Google\Cloud\Storage\StorageClient;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ContractPageController extends Controller
{
     public function __construct()
    {
        $storage = new StorageClient([
            'projectId' => config('filesystems.disks.gcs.project_id'),
            'keyFilePath' => storage_path('app/gcp-key.json')
        ]);

        $this->bucket = $storage->bucket(config('filesystems.disks.gcs.bucket'));
    }
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|in:Contract Payment',
            'amount' => 'required',
            'payment_intent_id' => 'required',
            'name' => 'required|string',
            'business' => 'required|string',
            'signature' => 'required|image|mimes:jpg,png,jpeg|max:2048',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();
            return response()->json([
                'message' => $firstError,
                'errors' => $validator->errors(),
            ], 422);
        }

        $contract = new Contract();
        $contract->name = $request->name;
        $contract->business = $request->business;

        if ($request->hasFile('signature')) {
            $signature = $request->file('signature');
            $fileName = time() . '_' . Str::random(10) . '.' . $signature->getClientOriginalExtension();
            $this->bucket->upload(
                file_get_contents($signature),
                ['name' => 'signatures/' . $fileName]
            );
            $contract->signature = "https://storage.googleapis.com/mytsv/signatures/" . $fileName;
        }

        $contract->save();

        $payment = Transactions::create([
            'reason' => $request->reason,
            'amount' => $request->amount,
            'payment_intent_id' => $request->payment_intent_id,
        ]);
        return response()->json([
            'status' => true,
            'message' => 'Data submitted successfully.',
            'data' => $contract,
        ], 200);
    }

    public function index(Request $request)
    {
        $contracts = Contract::when($request->status, function ($q) use ($request) {
            $q->where('status', $request->status);
        })
            ->latest('id')
            ->paginate($request->per_page ?? 10);

        return response()->json([
            'status' => true,
            'message' => 'Contract retrieved successfully.',
            'data' => $contracts,
        ], 200);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:new,pending,complete',
        ]);
        $contract = Contract::findOrFail($id);
        $contract->status = $request->status;
        $contract->save();
        return response()->json([
            'status' => true,
            'message' => 'Contract updated successfully.',
            'data' => $contract,
        ], 200);
    }

    public function destroy($id)
    {
        $contract = Contract::findOrFail($id);
        if ($contract) {
            $thumbnailName = basename($contract->signature);
            $thumbnailObject = $this->bucket->object('signatures/' . $thumbnailName);

            if ($thumbnailObject->exists()) {
                $thumbnailObject->delete();
            }
        }

        $contract->delete();
        return response()->json([
            'status' => true,
            'message' => 'Contract deleted successfully.',
            'data' => $contract,
        ], 200);
    }

}
