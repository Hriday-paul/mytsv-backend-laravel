<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\BlogComment;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class BlogCommentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $blog_comments = BlogComment::with('user:id,name,email,avatar,username,is_verified')->where('blog_id', $request->blog_id)->latest('id')->paginate($request->per_page ?? 10);
        return response()->json([
            'status'  => true,
            'message' => 'Blog comments retrieved successfully.',
            'data'    => $blog_comments,
        ], 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'comment' => 'required|string',
            'blog_id' => 'required|exists:blogs,id',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();
            return response()->json([
                'message' => $firstError,
                'errors'  => $validator->errors(),
            ], 422);
        }
        $blog_comment          = new BlogComment();
        $blog_comment->comment = $request->comment;
        $blog_comment->user_id = Auth::id();
        $blog_comment->blog_id = $request->blog_id;
        $blog_comment->save();
        return response()->json([
            'status'  => true,
            'message' => 'Blog comment created successfully.',
            'data'    => $blog_comment,
        ], 200);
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
        $blog_comment = BlogComment::findOrFail($id);
        $validator    = Validator::make($request->all(), [
            'comment' => 'required|string',
            'blog_id' => 'required|exists:blogs,id',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();
            return response()->json([
                'message' => $firstError,
                'errors'  => $validator->errors(),
            ], 422);
        }
        try {
            $blog_comment->comment = $request->comment;
            $blog_comment->blog_id = $request->blog_id;
            $blog_comment->save();
            return response()->json([
                'status'  => true,
                'message' => 'Blog comment updated successfully',
                'data'    => $blog_comment,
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
            $blog_comment = BlogComment::findOrFail($id);
            $blog_comment->delete();
            return response()->json([
                'status'  => true,
                'message' => 'Blog comment deleted successfully.',
                'data'    => $blog_comment,
            ], 200);
        } catch (Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'data not found',
            ]);
        }
    }
}
