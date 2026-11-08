<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\City;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CityController extends Controller
{
    public function index(Request $request)
    {
        $cities = City::where('state_id', $request->state_id)->latest('id')->when($request->name, function ($q) use ($request) {
            $q->where('name', 'like', '%' . $request->name . '%');
        })->paginate($request->per_page ?? 10);
        return response()->json([
            'status'  => true,
            'message' => 'City retrieved successfully.',
            'data'    => $cities,
        ], 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255|unique:cities,name',
            'description' => 'required|string',
            'state_id'    => 'required|exists:states,id',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();
            return response()->json([
                'message' => $firstError,
                'errors'  => $validator->errors(),
            ], 422);
        }
        $city              = new City();
        $city->name        = $request->name;
        $city->description = $request->description;
        $city->state_id    = $request->state_id;
        $city->save();
        return response()->json([
            'status'  => true,
            'message' => 'City created successfully.',
            'data'    => $city,
        ], 200);
    }
    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {

        try {
            $city = City::findOrFail($id);
            return response()->json([
                'status'  => true,
                'message' => 'City retrieved successfully.',
                'data'    => $city,
            ], 200);
        } catch (Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'data not found',
            ]);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $city      = City::findOrFail($id);
        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255|unique:cities,name,' . $city->id,
            'description' => 'required|string',
            'state_id'    => 'required|exists:states,id',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();
            return response()->json([
                'message' => $firstError,
                'errors'  => $validator->errors(),
            ], 422);
        }
        try {
            $city->name        = $request->name;
            $city->description = $request->description;
            $city->state_id    = $request->state_id;
            $city->save();
            return response()->json([
                'status'  => true,
                'message' => 'City updated successfully',
                'data'    => $city,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'data not found',
            ]);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        try {
            $city = City::findOrFail($id);
            $city->delete();
            return response()->json([
                'status'  => true,
                'message' => 'City deleted successfully.',
                'data'    => $city,
            ], 200);
        } catch (Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'data not found',
            ]);
        }
    }
}
