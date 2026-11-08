<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\DislikedVideo;
use App\Models\DynamicVideoSitemap;
use App\Models\LikedVideo;
use App\Models\User;
use App\Models\Video;
use App\Notifications\VideoPublishNotification;
use Carbon\Carbon;
use Exception;
use Google\Cloud\Storage\StorageClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

class VideoController extends Controller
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

        $videos = Video::with('user:id,channel_name,username,avatar,is_verified')->withCount(['likes', 'dislikes', 'comments', 'reply'])->where('user_id', Auth::id());
        if ($request->search) {
            $videos = $videos->where('title', 'LIKE', '%'.$request->search.'%');
        }
        if ($request->type == 'normal') {
            $videos = $videos->where('is_promoted', 0);
        } elseif ($request->type == 'promoted') {
            $videos = $videos->whereDate('promoted_until', '>=', now());
        }

        $videos = $videos->latest('id')->paginate($request->per_page ?? 10);

        $videos->getCollection()->transform(function ($video) {
            $video->total_comment = $video->comments_count + $video->reply_count;
            $video->comment_replies_count = $video->total_comment;
            $video->comment_replies_count_formated = Number::abbreviate($video->total_comment);
            $video->created_date = $video->created_at->format('d-m-Y');
            $video->created_time = $video->created_at->format('h:i A');
            $video->views_count_formated = Number::abbreviate($video->views);
            $video->created_at_format = $video->created_at->diffForHumans();

            return $video;
        });

        return response()->json([
            'status' => true,
            'message' => 'Videos retrieved successfully.',
            'data' => $videos,
        ], 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'category_id' => 'required|numeric|exists:categories,id',
            'type' => 'required|string|in:video,link',
            'title' => 'required|string|max:255|unique:videos,title',
            'description' => 'required|string',
            'thumbnail' => 'required|mimes:png,jpg,jpeg|max:10240',
            'video' => 'required_if:type,video|mimes:mp4,mov,mkv,webm|max:5242880',
            'link' => 'required_if:type,link|url',
            'states' => 'required|string',
            'city' => 'required|string',
            'tags' => 'required',
            'is_promoted' => 'required|in:1,0',
            'visibility' => 'required|in:Everyone,Only me',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();

            return response()->json([
                'message' => $firstError,
                'errors' => $validator->errors(),
            ], 422);
        }
        $video = new Video;
        $video->user_id = Auth::user()->id;
        $video->category_id = $request->category_id;
        $video->type = $request->type;
        $video->title = $request->title;
        $video->slug = Str::slug($request->title).'-'.Str::random(5);
        $video->description = $request->description;
        if ($request->hasFile('thumbnail')) {
            $thumbnail = $request->file('thumbnail');
            $fileName = time().'_'.Str::random(10).'.'.$thumbnail->getClientOriginalExtension();
            $this->bucket->upload(
                file_get_contents($thumbnail),
                ['name' => 'thumbnails/'.$fileName]
            );
            $video->thumbnail = 'https://storage.googleapis.com/mytsv/thumbnails/'.$fileName;
        }
        if ($request->type == 'video' && $request->hasFile('video')) {
            set_time_limit(0);
            ini_set('memory_limit', '1024M');

            $uploadedVideo = $request->file('video');
            $fileName = time().'_'.Str::random(10).'.'.$uploadedVideo->getClientOriginalExtension();

            $fileStream = fopen($uploadedVideo->getRealPath(), 'r');
            $this->bucket->upload(
                $fileStream,
                ['name' => 'videos/'.$fileName]
            );

            if (is_resource($fileStream)) {
                fclose($fileStream);
            }

            $video->video = 'https://storage.googleapis.com/mytsv/videos/'.$fileName;
        }

        if ($request->type == 'link') {
            $video->link = $request->link;
        }
        $video->states = $request->states;
        $video->city = $request->city;
        $video->tags = $request->tags;
        $video->is_promoted = $request->is_promoted;
        if ($video->is_promoted == 1) {
            $video->promoted_until = $request->promoted_until ?? Carbon::now()->addMonth()->endOfDay();
        }
        $video->visibility = $request->visibility;
        $video->save();

        $sitemap = new DynamicVideoSitemap;
        $sitemap->video_id = $video->id;
        $sitemap->slug = $video->slug;
        $sitemap->save();

        $admin = User::findOrFail(1);
        $existingNotification = $admin->unreadNotifications()
            ->where('type', VideoPublishNotification::class)
            ->first();
        if ($existingNotification) {
            $data = $existingNotification->data;

            $data['count'] += 1;

            if ($data['count'] > 9) {
                $data['title'] = '9+ new video published.';
            } else {
                $data['title'] = "{$data['count']} new video published.";
            }

            $existingNotification->update([
                'data' => $data,
            ]);
        } else {
            $count = 1;
            $message = "{$count} new video published.";

            $admin->notify(new VideoPublishNotification($count, $message));
        }

        return response()->json([
            'status' => true,
            'message' => 'Video created successfully.',
            'data' => $video,
        ], 200);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $slug)
    {
        try {
            $video = Video::with('category', 'user:id,name,channel_name,username,avatar,is_verified')->withCount(['likes', 'dislikes', 'comments', 'reply'])
                ->where('is_suspend', 0)->where('slug', $slug)->first();
            $comment_replies_count = $video->comments_count + $video->reply_count;
            $video->views_count_formated = Number::abbreviate($video->views);
            $video->likes_count_formated = Number::abbreviate($video->likes_count);
            $video->dislikes_count_formated = Number::abbreviate($video->dislikes_count);
            $video->comment_replies_count_formated = Number::abbreviate($comment_replies_count);
            $video->publish_time_formated = $video->created_at->diffForHumans();
            $video->publish_date = $video->created_at->format('d-m-Y');
            $video->publish_time = $video->created_at->format('H:i A');

            // Check like/dislike status for auth user
            if (auth()->check()) {
                $video->is_liked = $video->likes()->where('user_id', auth()->id())->exists();
                $video->is_disliked = $video->dislikes()->where('user_id', auth()->id())->exists();
            } else {
                $video->is_liked = false;
                $video->is_disliked = false;
            }

            return response()->json([
                'status' => true,
                'message' => 'Video details retrieved successfully.',
                'data' => $video,
            ], 200);
        } catch (Exception $e) {
            Log::error('Video update error: '.$e->getMessage());

            return response()->json([
                'status' => false,
                'message' => 'data not found',
            ]);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $video = Video::findOrFail($id);
        $oldSlug = $video->slug;

        $validator = Validator::make($request->all(), [
            'category_id' => 'required|numeric|exists:categories,id',
            'title' => 'required|string|max:255|unique:videos,title,'.$video->id,
            'description' => 'required|string',
            'thumbnail' => 'sometimes|mimes:png,jpg,jpeg|max:10240',
            'video' => 'sometimes|mimes:mp4,mov,mkv,webm|max:5242880',
            'link' => 'sometimes|url',
            'states' => 'required|string',
            'city' => 'required|string',
            'tags' => 'required',
            'visibility' => 'required|in:Everyone,Only me',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();

            return response()->json([
                'message' => $firstError,
                'errors' => $validator->errors(),
            ], 422);
        }
        try {
            $video = Video::findOrFail($id);
            $video->user_id = Auth::user()->id;
            $video->category_id = $request->category_id;
            $video->title = $request->title;
            $video->slug = Str::slug($request->title).'-'.$video->id;
            $video->description = $request->description;
            // Thumbnail upload
            if ($request->hasFile('thumbnail')) {

                if ($video->thumbnail) {
                    $oldThumbnailName = basename($video->thumbnail);
                    $oldThumbnailObject = $this->bucket->object('thumbnails/'.$oldThumbnailName);

                    if ($oldThumbnailObject->exists()) {
                        $oldThumbnailObject->delete();
                    }
                }

                $thumbnail = $request->file('thumbnail');
                $newThumbnailName = time().'_'.Str::random(10).'.'.$thumbnail->getClientOriginalExtension();

                $this->bucket->upload(
                    file_get_contents($thumbnail),
                    ['name' => 'thumbnails/'.$newThumbnailName]
                );

                $video->thumbnail = 'https://storage.googleapis.com/mytsv/thumbnails/'.$newThumbnailName;
            }

            // Video upload
            if ($request->hasFile('video')) {
                set_time_limit(0);
                ini_set('memory_limit', '1024M');

                if ($video->video) {
                    $oldVideoName = basename($video->video);
                    $oldVideoObject = $this->bucket->object('videos/'.$oldVideoName);

                    if ($oldVideoObject->exists()) {
                        $oldVideoObject->delete();
                    }
                }

                $uploadedVideo = $request->file('video');
                $newVideoName = time().'_'.Str::random(10).'.'.$uploadedVideo->getClientOriginalExtension();

                $fileStream = fopen($uploadedVideo->getRealPath(), 'r');

                $this->bucket->upload(
                    $fileStream,
                    ['name' => 'videos/'.$newVideoName]
                );

                if (is_resource($fileStream)) {
                    fclose($fileStream);
                }
                $video->video = 'https://storage.googleapis.com/mytsv/videos/'.$newVideoName;
            }
            $video->link = $request->link;
            $video->states = $request->states;
            $video->city = $request->city;
            $video->tags = $request->tags;
            if ($video->is_suspend == 1) {
                $video->visibility = 'Only me';
            } else {
                $video->visibility = $request->visibility;
            }
            $video->save();

            $sitemap = DynamicVideoSitemap::where('video_id', $video->id)->first();
            if ($sitemap) {
                $sitemap->slug = $video->slug;
                $sitemap->save();
            }

            return response()->json([
                'status' => true,
                'message' => 'Video update successfully.',
                'data' => $video,
            ], 200);
        } catch (Exception $e) {
            Log::error('Video update error: '.$e->getMessage());

            return response()->json([
                'status' => false,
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
            $video = Video::findOrFail($id);
            if ($video->thumbnail) {
                $thumbnailName = basename($video->thumbnail);
                $thumbnailObject = $this->bucket->object('thumbnails/'.$thumbnailName);

                if ($thumbnailObject->exists()) {
                    $thumbnailObject->delete();
                }
            }

            if ($video->video) {
                $videoName = basename($video->video);
                $videoObject = $this->bucket->object('videos/'.$videoName);

                if ($videoObject->exists()) {
                    $videoObject->delete();
                }
            }
            $video->delete();

            return response()->json([
                'status' => true,
                'message' => 'Video deleted successfully.',
                'data' => $video,
            ], 200);
        } catch (Exception $e) {
            Log::error('Video deleted error: '.$e->getMessage());

            return response()->json([
                'status' => false,
                'message' => 'data not found',
            ]);
        }
    }

    public function bulkDelete(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:videos,id',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();

            return response()->json([
                'message' => $firstError,
                'errors' => $validator->errors(),
            ], 422);
        }
        $videos = Video::whereIn('id', $request->ids)->get();
        foreach ($videos as $video) {
            if ($video->thumbnail) {
                $thumbnailName = basename($video->thumbnail);
                $thumbnailObject = $this->bucket->object('thumbnails/'.$thumbnailName);

                if ($thumbnailObject->exists()) {
                    $thumbnailObject->delete();
                }
            }

            if ($video->video) {
                $videoName = basename($video->video);
                $videoObject = $this->bucket->object('videos/'.$videoName);

                if ($videoObject->exists()) {
                    $videoObject->delete();
                }
            }
            $video->delete();
        }

        return response()->json([
            'status' => true,
            'message' => 'Videos deleted successfully.',
        ]);
    }

    public function changeVisibility(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'visibility' => 'required|in:Everyone,Only me',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();

            return response()->json([
                'message' => $firstError,
                'errors' => $validator->errors(),
            ], 422);
        }
        try {
            $video = Video::findOrFail($id);
            if ($video->is_suspend == 1) {
                return response()->json([
                    'status' => false,
                    'message' => 'You are not able to change the visibility because this video already suspended.',
                ]);
            }
            $video->visibility = $request->visibility;
            $video->save();

            return response()->json([
                'status' => true,
                'message' => 'Video visibility updated successfully.',
                'data' => $video,
            ], 200);
        } catch (Exception $e) {
            Log::error('Video visibility update error: '.$e->getMessage());

            return response()->json([
                'status' => false,
                'message' => 'data not found',
            ]);
        }
    }

    public function videoAnalytics(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|in:monthly,yearly,custom',
            'month' => 'required_if:type,custom|in:Jan,Feb,Mar,Apr,May,Jun,Jul,Aug,Sep,Oct,Nov,Dec',
        ]);
        if ($validator->fails()) {
            $firstError = collect($validator->errors()->all())->first();

            return response()->json([
                'message' => $firstError,
                'errors' => $validator->errors(),
            ], 422);
        }
        if ($request->type === 'monthly') {
            $now = Carbon::now();
            $daysInMonth = $now->daysInMonth;

            $counts = DB::table('watch_histories')
                ->where('video_id', $id)
                ->select(DB::raw('DAY(created_at) as day'), DB::raw('COUNT(*) as total_watch'))
                ->whereMonth('created_at', $now->month)
                ->whereYear('created_at', $now->year)
                ->groupBy(DB::raw('DAY(created_at)'))
                ->pluck('total_watch', 'day');

            $views_analytics = collect(range(1, $daysInMonth))->map(function ($day) use ($counts) {
                return [
                    'day' => $day,
                    'total_watch' => $counts->get($day, 0),
                ];
            });
            $total_watch_count = $counts->sum();
            $total_like_count = LikedVideo::where('video_id', $id)->whereMonth('created_at', $now->month)
                ->whereYear('created_at', $now->year)->count();
            $total_dislike_count = DislikedVideo::where('video_id', $id)->whereMonth('created_at', $now->month)
                ->whereYear('created_at', $now->year)->count();
            $message = 'Video analytics retrieved successfully for '.now()->format('F').' '.now()->format('Y').'.';
        }
        if ($request->type === 'yearly') {
            $now = Carbon::now();

            // Monthly watch count
            $counts = DB::table('watch_histories')
                ->where('video_id', $id)
                ->select(DB::raw('MONTH(created_at) as month'), DB::raw('COUNT(*) as total_watch'))
                ->whereYear('created_at', $now->year)
                ->groupBy(DB::raw('MONTH(created_at)'))
                ->pluck('total_watch', 'month');

            // Prepare analytics for 12 months
            $views_analytics = collect(range(1, 12))->map(function ($month) use ($counts) {
                return [
                    'month' => Carbon::create()->month($month)->format('M'),
                    'total_watch' => $counts->get($month, 0),
                ];
            });

            $total_watch_count = $counts->sum();
            $total_like_count = LikedVideo::where('video_id', $id)
                ->whereYear('created_at', $now->year)
                ->count();

            $total_dislike_count = DislikedVideo::where('video_id', $id)
                ->whereYear('created_at', $now->year)
                ->count();
            $message = 'Video analytics retrieved successfully for '.now()->format('Y').'.';
        }
        if ($request->type === 'custom') {
            $month = Carbon::createFromFormat('M', $request->month)->month;
            $year = $request->year ?? now()->year;

            $date = Carbon::createFromDate($year, $month, 1);

            $daysInMonth = $date->daysInMonth;
            $counts = DB::table('watch_histories')
                ->where('video_id', $id)
                ->select(DB::raw('DAY(created_at) as day'), DB::raw('COUNT(*) as total_watch'))
                ->whereMonth('created_at', $month)
                ->whereYear('created_at', $year)
                ->groupBy(DB::raw('DAY(created_at)'))
                ->pluck('total_watch', 'day');

            $views_analytics = collect(range(1, $daysInMonth))->map(function ($day) use ($counts) {
                return [
                    'day' => $day,
                    'total_watch' => $counts->get($day, 0),
                ];
            });

            $total_watch_count = $counts->sum();
            $total_like_count = LikedVideo::where('video_id', $id)->whereMonth('created_at', $month)
                ->whereYear('created_at', $year)->count();
            $total_dislike_count = DislikedVideo::where('video_id', $id)->whereMonth('created_at', $month)
                ->whereYear('created_at', $year)->count();
            $message = 'Video analytics retrieved successfully for '.$request->month.' '.$year.'.';
        }
        $data = [
            'total_views' => $total_watch_count,
            'total_likes' => $total_like_count,
            'total_dislikes' => $total_dislike_count,
            'analytics' => $views_analytics,
        ];

        return response()->json([
            'status' => true,
            'message' => $message,
            'data' => $data,
        ], 200);
    }

    // public function globalSearchVideos(Request $request)
    // {
    //     $message = null;
    //     $videos = Video::with('user:id,channel_name,username,avatar,is_verified')->where('visibility', 'Everyone')
    //         ->where('is_suspend', 0)
    //         ->withCount(['likes', 'dislikes', 'comments', 'reply'])
    //         ->latest('id');
    //     if ($request->service) {
    //         $category_id = Category::where('name', 'like', '%'.$request->service.'%')->orWhere('id', $request->service)->first()->id;
    //         $videos->where('category_id', $category_id);
    //     }
    //     if ($request->state) {
    //         $videos->where('states', 'LIKE', '%'.$request->state.'%');
    //     }
    //     if ($request->city) {
    //         $videos->where('city', 'LIKE', '%'.$request->city.'%');
    //     }
    //     if ($request->search) {
    //         if (str_starts_with($request->search, '#')) {
    //             $tag = ltrim($request->search, '#');
    //             $videos->where('tags', 'LIKE', '%'.$tag.'%');
    //         } else {
    //             $videos->where('title', 'LIKE', '%'.$request->search.'%');
    //         }
    //     }

    //     $videos = $videos->paginate($request->per_page ?? 10);
    //     if ($videos->total() == 0) {
    //         $message = 'No matching services are currently available. Please explore alternative providers in your vicinity.';

    //         $videos = Video::with('user:id,channel_name,username,avatar,is_verified')
    //             ->where('visibility', 'Everyone')
    //             ->where('is_suspend', 0)
    //             ->withCount(['likes', 'dislikes', 'comments', 'reply'])
    //             ->inRandomOrder()
    //             ->paginate($request->per_page ?? 10);
    //     }

    //     $videos->getCollection()->transform(function ($video) {
    //         $video->total_comment = $video->comments_count + $video->reply_count;
    //         $video->comment_replies_count = $video->total_comment;
    //         $video->comment_replies_count_formated = Number::abbreviate($video->total_comment);
    //         $video->created_date = $video->created_at->format('d-m-Y');
    //         $video->created_time = $video->created_at->format('h:i A');
    //         $video->views_count_formated = Number::abbreviate($video->views);
    //         $video->created_at_format = $video->created_at->diffForHumans();

    //         return $video;
    //     });

    //     // Get all categories once
    //     $categories = Category::select('id', 'name')->where('id', $request->service)->get();

    //     return response()->json([
    //         'status' => true,
    //         'message' => 'Videos and categories retrieved successfully.',
    //         'data' => [
    //             'message' => $message,
    //             'categories' => $categories,
    //             'videos' => $videos,
    //         ],
    //     ], 200);
    // }

    public function globalSearchVideos(Request $request)
    {
        $message = null;

        $videos = Video::with('user:id,channel_name,username,avatar,is_verified')
            ->where('visibility', 'Everyone')
            ->where('is_suspend', 0)
            ->withCount(['likes', 'dislikes', 'comments', 'reply'])
            ->latest('id');

        $category = null;

        if ($request->service) {
            $category = Category::where('name', 'like', '%'.$request->service.'%')
                ->orWhere('id', $request->service)
                ->first();

            if ($category) {
                $videos->where('category_id', $category->id);
            }
        }

        if ($request->state) {
            $videos->where('states', 'LIKE', '%'.$request->state.'%');
        }

        if ($request->city) {
            $videos->where('city', 'LIKE', '%'.$request->city.'%');
        }

        if ($request->search) {
            if (str_starts_with($request->search, '#')) {
                $tag = ltrim($request->search, '#');
                $videos->where('tags', 'LIKE', '%'.$tag.'%');
            } else {
                $videos->where('title', 'LIKE', '%'.$request->search.'%');
            }
        }

        $perPage = $request->per_page ?? 10;

        $videos = $videos->paginate($perPage);

        if ($videos->total() == 0) {

            $message = 'No matching services are currently available. Please explore alternative providers in your vicinity.';

            $baseQuery = Video::with('user:id,channel_name,username,avatar,is_verified')
                ->where('visibility', 'Everyone')
                ->where('is_suspend', 0)
                ->withCount(['likes', 'dislikes', 'comments', 'reply']);

            if ($category && $request->city) {

                $query = clone $baseQuery;

                $query->where('category_id', $category->id)
                    ->where('city', 'LIKE', '%'.$request->city.'%');

                $videos = $query->latest('id')->paginate($perPage);
            }
            if ($videos->total() == 0 && $category && $request->state) {

                $query = clone $baseQuery;

                $query->where('category_id', $category->id)
                    ->where('states', 'LIKE', '%'.$request->state.'%');

                $videos = $query->latest('id')->paginate($perPage);
            }
            if ($videos->total() == 0 && $category) {

                $query = clone $baseQuery;

                $query->where('category_id', $category->id);

                $videos = $query->latest('id')->paginate($perPage);
            }

            if ($videos->total() == 0) {

                $videos = $baseQuery
                    ->inRandomOrder()
                    ->paginate($perPage);
            }
        }

        $videos->getCollection()->transform(function ($video) {
            $video->total_comment = $video->comments_count + $video->reply_count;
            $video->comment_replies_count = $video->total_comment;
            $video->comment_replies_count_formated = Number::abbreviate($video->total_comment);
            $video->created_date = $video->created_at->format('d-m-Y');
            $video->created_time = $video->created_at->format('h:i A');
            $video->views_count_formated = Number::abbreviate($video->views);
            $video->created_at_format = $video->created_at->diffForHumans();

            return $video;
        });

        $categories = $category
            ? Category::select('id', 'name')->where('id', $category->id)->get()
            : collect();

        return response()->json([
            'status' => true,
            'message' => 'Videos and categories retrieved successfully.',
            'data' => [
                'message' => $message,
                'categories' => $categories,
                'videos' => $videos,
            ],
        ], 200);
    }
}
