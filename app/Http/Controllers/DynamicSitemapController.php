<?php

namespace App\Http\Controllers;

use App\Models\DynamicBlogSitemap;
use App\Models\DynamicVideoSitemap;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DynamicSitemapController extends Controller
{

    public function videoSitemap(Request $request)
    {
        $startId = $request->query('start_id', 1);
        $endId = $request->query('end_id', 1000);

        $sitemaps = DB::table('dynamic_video_sitemaps')
            ->select('id', 'slug', 'updated_at')
            ->whereBetween('id', [$startId, $endId])
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Video sitemap retrieved successfully.',
            'filters' => [
                'start_id' => (int) $startId,
                'end_id' => (int) $endId,
            ],
            'data' => $sitemaps
        ]);
    }
    public function blogSitemap(Request $request)
    {
        $startId = $request->query('start_id', 1);
        $endId = $request->query('end_id', 1000);

        $sitemaps = DB::table('dynamic_blog_sitemaps')
            ->select('id', 'slug', 'updated_at')
            ->whereBetween('id', [$startId, $endId])
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Blog sitemap retrieved successfully.',
            'filters' => [
                'start_id' => (int) $startId,
                'end_id' => (int) $endId,
            ],
            'data' => $sitemaps
        ]);
    }


    public function totalCount()
    {
        return response()->json([
            'success' => true,
            'message' => 'Total count retrieved successfully.',
            'counts' => [
                'video' => DynamicVideoSitemap::count(),
                'blog' => DynamicBlogSitemap::count(),
            ],
        ]);
    }
}
