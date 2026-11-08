<?php
namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Video;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Number;

class HomeController extends Controller
{
    public function getPromotionalVideo(Request $request)
    {
        $promotional_videos = Video::with('user:id,channel_name,username,avatar,is_verified')->latest('id')->where('is_promoted', 1)->where('visibility', 'Everyone')->where('is_suspend', 0);
        if ($request->category_id) {
            $promotional_videos->where('category_id', $request->category_id);
        }

        if ($request->location) {
            $promotional_videos->where(function ($query) use ($request) {
                $query->where('states', 'LIKE', '%' . $request->location . '%')
                    ->orWhere('city', 'LIKE', '%' . $request->location . '%');
            });
        }

        if ($request->search) {
            $promotional_videos->where(function ($query) use ($request) {
                $query->where('title', 'LIKE', '%' . $request->search . '%')
                    ->orWhere('description', 'LIKE', '%' . $request->search . '%');
            });
        }
        $promotional_videos = $promotional_videos->paginate($request->per_page ?? 10);

        $promotional_videos->getCollection()->transform(function ($promotional_video) {
            $promotional_video->views_count_formated = Number::abbreviate($promotional_video->views);
            $promotional_video->created_at_format = $promotional_video->created_at->diffForHumans();
            return $promotional_video;
        });
        return response()->json([
            'status' => true,
            'message' => 'Promotional video retrieved successfully.',
            'data' => $promotional_videos,
        ], 200);
    }

    public function getRelatedVideo(Request $request, $id)
    {
        $perPage = $request->per_page ?? 10;
        // $categoryId = Video::findOrFail($id)->category_id;
        $categoryId = $id;
        // Promoted videos
        $promotedVideos = Video::with('user:id,channel_name,username,avatar,is_verified', 'category:id,name')->where('category_id', $categoryId)
            ->where('visibility', 'Everyone')
            ->where('is_suspend', 0)
            ->where('is_promoted', 1)
            ->latest('id')
            ->take(10)
            ->get()
            ->shuffle()
            ->take(3);
        // Latest non-promoted shuffle
        $nonPromotedVideos = Video::with('user:id,channel_name,avatar,is_verified,username', 'category:id,name')->where('category_id', $categoryId)
            ->where('visibility', 'Everyone')
            ->where('is_suspend', 0)
            ->where('is_promoted', 0)
            ->latest('id')
            ->get()

            ->shuffle();

        $related_videos = $promotedVideos->concat($nonPromotedVideos);
        $related_videos = $related_videos->map(function ($video) {
            $video->views_count_formated = Number::abbreviate($video->views);
            $video->created_at_format = $video->created_at->diffForHumans();
            return $video;
        });

        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $pagedData = $related_videos->forPage($currentPage, $perPage)->values();

        $paginated = new LengthAwarePaginator(
            $pagedData,
            $related_videos->count(),
            $perPage,
            $currentPage,
            ['path' => url()->current()]
        );

        return response()->json([
            'status' => true,
            'message' => 'Related videos retrieved successfully.',
            'data' => $paginated,
        ], 200);
    }
    public function getPromotedRelatedVideo(Request $request, $id)
    {
        $perPage = $request->per_page ?? 10;
        // $categoryId = Video::findOrFail($id)->category_id;
        $categoryId = $id;
        $category = Category::findOrFail($categoryId);
        $nonPromotedVideos = Video::with('user:id,channel_name,avatar,is_verified,username')->where('category_id', $categoryId)
            ->where('visibility', 'Everyone')
            ->where('is_suspend', 0)
            ->where('is_promoted', 1)
            ->latest('id')
            ->get();

        $related_videos = $nonPromotedVideos->map(function ($video) {
            $video->views_count_formated = Number::abbreviate($video->views);
            $video->created_at_format = $video->created_at->diffForHumans();
            return $video;
        });

        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $pagedData = $related_videos->forPage($currentPage, $perPage)->values();

        $paginated = new LengthAwarePaginator(
            $pagedData,
            $related_videos->count(),
            $perPage,
            $currentPage,
            ['path' => url()->current()]
        );

        return response()->json([
            'status' => true,
            'message' => 'Related videos retrieved successfully.',
            'data' => [
                'category_name' => $category->name,
                'videos' => $paginated,
            ],
        ], 200);
    }

    public function searchVideo(Request $request)
    {
        $perPage = $request->per_page ?? 10;
        $currentPage = $request->page ?? 1;

        $baseQuery = Video::with('user:id,channel_name,avatar,is_verified,username')->where('visibility', 'Everyone')
            ->where('is_suspend', 0);

        if ($request->category_id) {
            $baseQuery = $baseQuery->where('category_id', $request->category_id);
        }

        if ($request->location) {
            $baseQuery = $baseQuery->where(function ($query) use ($request) {
                $query->where('city', 'LIKE', '%' . $request->location . '%')
                    ->orWhere('states', 'LIKE', '%' . $request->location . '%');
            });
        }

        // Count totals
        $totalNonPromoted = (clone $baseQuery)->where('is_promoted', 0)->count();
        $totalPromoted = (clone $baseQuery)->where('is_promoted', 1)->count();

        // Get random promoted video on page 1 only
        $promotedVideo = null;
        if ($currentPage == 1 && $totalPromoted > 0) {
            $promotedVideo = (clone $baseQuery)
                ->where('is_promoted', 1)
                ->inRandomOrder()
                ->first();
        }

        // Adjust per page for non-promoted videos
        $nonPromotedPerPage = $promotedVideo ? ($perPage - 1) : $perPage;

        // Calculate offset
        $offset = ($currentPage - 1) * $perPage;
        if ($promotedVideo && $currentPage == 1) {
            $offset = 0; // First page manually added promoted video
        } else if ($promotedVideo) {
            $offset -= 1;
        }

        // Get non-promoted videos
        $nonPromotedVideos = (clone $baseQuery)
            ->where('is_promoted', 0)
            ->latest('id')
            ->offset($offset)
            ->limit($nonPromotedPerPage)
            ->get();

        // Merge videos
        $videos = collect();
        if ($promotedVideo) {
            $videos->push($promotedVideo);
        }
        $videos = $videos->merge($nonPromotedVideos);

        // Total count for paginator
        $total = $totalNonPromoted + ($totalPromoted > 0 ? 1 : 0);

        // Create paginator
        $paginator = new LengthAwarePaginator(
            $videos,
            $total,
            $perPage,
            $currentPage,
            ['path' => url()->current()]
        );

        // Add formatted attributes with map()
        $mappedVideos = $paginator->getCollection()->map(function ($video) {
            $video->views_count_formated = Number::abbreviate($video->views);
            $video->created_at_format = $video->created_at->diffForHumans();
            return $video;
        });

        // Replace collection in paginator
        $paginator->setCollection($mappedVideos);

        $data = [
            'category_name' => Category::where('id', $request->category_id)->first()->name ?? null,
            'videos' => $paginator,
        ];
        // Return response
        return response()->json([
            'status' => true,
            'message' => 'Search videos retrieved successfully.',
            'data' => $data,
        ], 200);
    }

    public function homeVideo(Request $request)
    {
        $videoLimit = $request->video_limit ?? 6;
        $perPage = $request->input('per_page', 10);

        // Paginate categories
        $categories = Category::paginate($perPage);

        // Modify each category with videos
        $categories->getCollection()->transform(function ($category) use ($videoLimit) {
            $promotedVideo = $category->videos()
                ->with('user:id,channel_name,avatar,is_verified,username')
                ->where('is_promoted', 1)
                ->where('visibility', 'Everyone')
                ->where('is_suspend', 0)
                ->inRandomOrder()
                ->first();

            $nonPromotedLimit = $promotedVideo ? ($videoLimit - 1) : $videoLimit;

            $nonPromotedVideos = $category->videos()
                ->with('user:id,channel_name,avatar,is_verified,username')
                ->where('is_promoted', 0)
                ->where('visibility', 'Everyone')
                ->where('is_suspend', 0)
                ->latest('id')
                ->limit($nonPromotedLimit)
                ->get()
                ->shuffle();

            $videos = collect();
            if ($promotedVideo) {
                $videos->push($promotedVideo);
            }
            $videos = $videos->merge($nonPromotedVideos);

            $videos = $videos->map(function ($video) {
                $video->views_count_formated = Number::abbreviate($video->views);
                $video->created_at_format = $video->created_at->diffForHumans();
                return $video;
            });

            $category->setRelation('videos', $videos);

            return $category;
        });

        $sortedCategories = $categories->getCollection()->sortByDesc(function ($category) {
            return $category->videos->count() > 0;
        })->values();

        // Replace the collection in paginator
        $categories->setCollection($sortedCategories);
        return response()->json([
            'status' => true,
            'message' => 'Home page videos retrieved successfully.',
            'data' => $categories,
        ], 200);
    }
    public function allVideo(Request $request)
    {
        $perPage = $request->input('per_page', 10);
        $categoryId = $request->input('category_id');

        $query = Video::with('user:id,channel_name,avatar,is_verified,username');
        if ($request->has('device_type') && $request->device_type == 'app') {

            $query->select(
                'id',
                'user_id',
                'category_id',
                'type',
                'title',
                'slug',
                'description',
                'thumbnail',
                'states',
                'city',
                'tags',
                'is_promoted',
                'promoted_until',
                'views',
                'visibility',
                'is_suspend',
                'suspend_reason',
                'suspend_until',
                'created_at'
            );
        }

        $query->where('visibility', 'Everyone')
            ->where('is_suspend', 0)
            ->inRandomOrder()
            ->latest('id');

        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        $videos = $query->paginate($perPage);

        // Format each video in the collection
        $videos->getCollection()->transform(function ($video) {
            $video->views_count_formated = Number::abbreviate($video->views);
            $video->created_at_format = $video->created_at->diffForHumans();
            return $video;
        });

        return response()->json([
            'status' => true,
            'message' => 'All videos retrieved successfully.',
            'data' => $videos, // includes pagination meta
        ], 200);
    }

    public function promotionalVideoWithLimitation(Request $request)
    {
        $videoLimit = $request->video_limit ?? 6;

        $categories = Category::all();

        $categories->map(function ($category) use ($videoLimit) {

            // Get non-promoted videos with eager loaded user
            $nonPromotedVideos = $category->videos()
                ->with('user:id,channel_name,username,avatar,is_verified')
                ->where('is_promoted', 1)
                ->where('visibility', 'Everyone')
                ->where('is_suspend', 0)
                ->latest('id')
                ->limit($videoLimit)
                ->get()
                ->shuffle();
            $videos = $nonPromotedVideos->map(function ($video) {
                $video->views_count_formated = Number::abbreviate($video->views);
                $video->created_at_format = $video->created_at->diffForHumans();
                return $video;
            });

            // Attach videos back to category relation
            $category->setRelation('videos', $videos);

            return $category;
        });

        return response()->json([
            'status' => true,
            'message' => 'Promotional videos retrieved successfully.',
            'data' => $categories,
        ], 200);
    }

public function promotionalVideoWithPagination(Request $request)
    {
        $videoLimit = $request->video_limit ?? 6;
        $perPage = $request->input('per_page', 10);

        $categories = Category::get();

        $categories = $categories->map(function ($category) use ($videoLimit) {
            $promotedVideos = $category->videos()
                ->with('user:id,channel_name,username,avatar,is_verified')
                ->where('is_promoted', 1)
                ->where('visibility', 'Everyone')
                ->where('is_suspend', 0)
                ->latest('id')
                ->limit($videoLimit)
                ->get();

            $promotedVideos = $promotedVideos->map(function ($video) {
                $video->views_count_formated = Number::abbreviate($video->views);
                $video->created_at_format = $video->created_at->diffForHumans();
                return $video;
            });

            $category->setRelation('videos', $promotedVideos);
            $category->has_promoted_videos = $promotedVideos->isNotEmpty();

            return $category;
        });

        $sortedCategories = $categories->sortByDesc('has_promoted_videos')->values();

        $page = $request->input('page', 1);
        
        $paginatedItems = $sortedCategories->forPage($page, $perPage)->values();

        $paginated = new LengthAwarePaginator(
            $paginatedItems,
            $sortedCategories->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return response()->json([
            'status' => true,
            'message' => 'Promotional videos retrieved successfully.',
            'data' => $paginated,
        ], 200);
    }

    public function togglePromotionalVideo(Request $request, $videoId)
    {
        $video = Video::findOrFail($videoId);
        if (!$video->is_promoted && empty($video->promoted_until)) {
            return response()->json([
                'status' => false,
                'message' => 'This video is not promoted.',
                'action' => 'payment',
            ], 422);
        }

        if ($video->promoted_until && Carbon::parse($video->promoted_until)->lt(Carbon::today())) {
            $video->is_promoted = false;
            $video->save();
            return response()->json([
                'status' => false,
                'message' => 'Promotion period has expired. Please set a new promotion date.',
                'data' => $video,
            ], 422);
        }
        $video->is_promoted = !$video->is_promoted;
        $video->save();

        return response()->json([
            'status' => true,
            'message' => 'Video removed from promoted videos.',
            'data' => $video,
        ], 200);
    }
}
