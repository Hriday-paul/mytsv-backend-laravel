<?php
namespace App\Console\Commands;

use App\Models\LikedVideo;
use App\Models\Video;
use Illuminate\Console\Command;

class IncrementVideoViewsAndLikes extends Command
{

    protected $signature = 'videos:increment video views and likes';
    protected $description = 'Automatically update views (1–5) and likes (1–3) for normal videos daily';
    /**
     * Execute the console command.
     */
    public function handle()
    {
        Video::where('is_promoted', false)
            ->chunk(100, function ($videos) {
                foreach ($videos as $video) {
                    $video->increment('views', rand(1, 5));

                    $randomLikesCount = rand(1, 3);
                    for ($i = 0; $i < $randomLikesCount; $i++) {
                        LikedVideo::create([
                            'video_id' => $video->id,
                            'user_id' => null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            });
    }
}
