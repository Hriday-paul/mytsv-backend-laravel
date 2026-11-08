<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\State;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class StateController extends Controller
{

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $states = State::latest('id')->when($request->name, function ($q) use ($request) {
            $q->where('name', 'like', '%' . $request->name . '%');
        })->paginate($request->per_page ?? 10);
        return response()->json([
            'status'  => true,
            'message' => 'State retrieved successfully.',
            'data'    => $states,
        ], 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255|unique:states,name',
            'description' => 'required|string',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();
            return response()->json([
                'message' => $firstError,
                'errors'  => $validator->errors(),
            ], 422);
        }
        $state              = new State();
        $state->name        = $request->name;
        $state->description = $request->description;
        $state->save();
        return response()->json([
            'status'  => true,
            'message' => 'State created successfully.',
            'data'    => $state,
        ], 200);
    }
    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        try {
            $state = State::findOrFail($id);
            return response()->json([
                'status'  => true,
                'message' => 'State retrieved successfully.',
                'data'    => $state,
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
        $state     = State::findOrFail($id);
        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255|unique:states,name,' . $state->id,
            'description' => 'required|string',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();
            return response()->json([
                'message' => $firstError,
                'errors'  => $validator->errors(),
            ], 422);
        }
        try {
            $state->name        = $request->name;
            $state->description = $request->description;
            $state->save();
            return response()->json([
                'status'  => true,
                'message' => 'State updated successfully',
                'data'    => $state,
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
            $state = State::findOrFail($id);
            $state->delete();
            return response()->json([
                'status'  => true,
                'message' => 'State deleted successfully.',
                'data'    => $state,
            ], 200);
        } catch (Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'data not found',
            ]);
        }
    }
}
