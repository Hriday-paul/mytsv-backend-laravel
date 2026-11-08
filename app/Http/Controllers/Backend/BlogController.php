<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\DynamicBlogSitemap;
use Exception;
use Google\Cloud\Storage\StorageClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class BlogController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function __construct()
    {
        $storage = new StorageClient([
            'projectId' => config('filesystems.disks.gcs.project_id'),
            'keyFilePath' => storage_path('app/gcp-key.json'),
        ]);

        $this->bucket = $storage->bucket(config('filesystems.disks.gcs.bucket'));
    }

    public function index(Request $request)
    {
        $blogs = Blog::select('id', 'title', 'slug', 'image', 'short_description', 'created_at', 'updated_at')->withCount('comments')->latest('id')->paginate($request->per_page ?? 10);

        return response()->json([
            'status' => true,
            'message' => 'Blog retrieved successfully.',
            'data' => $blogs,
        ], 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255|unique:blogs,title',
            'description' => 'required|string',
            'short_description' => 'required|string|max:400',
            'image' => 'required|mimes:png,jpg,jpeg|max:10240',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();

            return response()->json([
                'message' => $firstError,
                'errors' => $validator->errors(),
            ], 422);
        }
        $blog = new Blog;
        $blog->title = $request->title;
        $blog->short_description = $request->short_description;
        $blog->description = $request->description;
        if ($request->hasFile('image')) {
            $image = $request->file('image');
            $fileName = time().'_'.Str::random(10).'.'.$image->getClientOriginalExtension();
            $this->bucket->upload(
                file_get_contents($image),
                ['name' => 'blogs/'.$fileName]
            );
            $blog->image = 'https://storage.googleapis.com/mytsv/blogs/'.$fileName;
        }
        $blog->save();
        $blog->slug = Str::slug($blog->title).'-'.$blog->id;
        $blog->save();

        $sitemap = new DynamicBlogSitemap;
        $sitemap->blog_id = $blog->id;
        $sitemap->slug = $blog->slug;
        $sitemap->save();

        return response()->json([
            'status' => true,
            'message' => 'Blog created successfully.',
            'data' => $blog,
        ], 200);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $slug)
    {
        try {
            $blog = Blog::where('slug', $slug)->orwhere('id', $slug)->withCount('comments')->first();

            if (! $blog) {
                return response()->json([
                    'status' => false,
                    'message' => 'data not found',
                ]);
            }

            return response()->json([
                'status' => true,
                'message' => 'Blog retrieved successfully.',
                'data' => $blog,
            ], 200);
        } catch (Exception $e) {
            Log::error('Blog retrieved error: '.$e->getMessage());

            return response()->json([
                'status' => false,
                'message' => 'data not found',
            ]);
        }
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
    public function update(Request $request, string $slug)
    {
        $blog = Blog::where('slug', 'LIKE', '%'.$slug.'%')->first();
        $oldSlug = $blog->slug;

        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255|unique:blogs,title,'.$blog->id,
            'description' => 'required|string',
            'short_description' => 'required|string|max:400',
            'image' => 'sometimes|mimes:png,jpg,jpeg|max:10240',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();

            return response()->json([
                'message' => $firstError,
                'errors' => $validator->errors(),
            ], 422);
        }
        try {

            if ($request->hasFile('image')) {
                if ($blog->image) {
                    $oldImageName = basename($blog->image);
                    $oldImageObject = $this->bucket->object('blogs/'.$oldImageName);

                    if ($oldImageObject->exists()) {
                        $oldImageObject->delete();
                    }
                }

                $image = $request->file('image');
                $newImageName = time().'_'.Str::random(10).'.'.$image->getClientOriginalExtension();

                $this->bucket->upload(
                    file_get_contents($image),
                    ['name' => 'blogs/'.$newImageName]
                );

                $blog->image = 'https://storage.googleapis.com/mytsv/blogs/'.$newImageName;
            }
            $blog->title = $request->title;
            $blog->slug = Str::slug($request->title).'-'.$blog->id;
            $blog->description = $request->description;
            $blog->short_description = $request->short_description;
            $blog->save();

            $sitemap = DynamicBlogSitemap::where('blog_id', $blog->id)->first();

            if ($sitemap) {
                $sitemap->slug = $blog->slug;
                $sitemap->save();
            }

            return response()->json([
                'status' => true,
                'message' => 'Blog updated successfully',
                'data' => $blog,
            ]);
        } catch (Exception $e) {
            Log::error('Blog updated error: '.$e->getMessage());

            return response()->json([
                'status' => false,
                'message' => 'data not found',
            ]);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $slug)
    {
        try {
            $blog = Blog::where('slug', 'LIKE', '%'.$slug.'%')->first();
            if ($blog->image) {
                $imageName = basename($blog->image);
                $imageObject = $this->bucket->object('blogs/'.$imageName);

                if ($imageObject->exists()) {
                    $imageObject->delete();
                }
            }
            $blog->delete();

            return response()->json([
                'status' => true,
                'message' => 'Blog deleted successfully.',
                'data' => $blog,
            ], 200);
        } catch (Exception $e) {
            Log::error('Blog deleted error: '.$e->getMessage());

            return response()->json([
                'status' => false,
                'message' => 'data not found',
            ]);
        }
    }

    public function relatedBlogs()
    {
        $blogs = Blog::select('id', 'title', 'slug', 'image', 'short_description', 'created_at')->inRandomOrder()->limit(5)->get();

        return response()->json([
            'status' => true,
            'message' => 'Related blog retrieved successfully.',
            'data' => $blogs,
        ], 200);
    }
}
