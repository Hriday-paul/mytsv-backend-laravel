<?php

namespace App\Http\Controllers;

use App\Models\DefaultSitemap;
use Illuminate\Http\Request;

class DefaultSitemapController extends Controller
{
    public function index()
    {
        $sitemaps = DefaultSitemap::latest('id')->get();
        return response()->json([
            'status' => true,
            'message' => 'Sitemap retrieved successfully.',
            'data' => $sitemaps,
        ], 200);
    }

    public function store(Request $request)
    {
        $request->validate([
            'path' => 'required|string|max:255|unique:default_sitemaps,path',
            'frequency' => 'nullable|string|max:20',
            'priority' => 'nullable|numeric|min:0|max:1',
        ]);
        $sitemap = DefaultSitemap::create([
            'path' => $request->path,
            'frequency' => $request->frequency,
            'priority' => $request->priority
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Sitemap added successfully',
            'data' => $sitemap
        ], 201);
    }

    public function destroy($id)
    {
        $sitemap = DefaultSitemap::find($id);

        if (!$sitemap) {
            return response()->json([
                'status' => false,
                'message' => 'Sitemap not found'
            ], 404);
        }

        $sitemap->delete();

        return response()->json([
            'status' => true,
            'message' => 'Sitemap deleted successfully'
        ], 200);
    }
}
