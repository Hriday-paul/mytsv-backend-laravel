<?php
namespace App\Console\Commands;

use App\Models\LikedVideo;
use App\Models\Video;
use Illuminate\Console\Command;

class IncrementPromotedVideoViewsAndLikes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'videos:increment promoted video views and likes';
    protected $description = 'Automatically update views (1–10) and likes (1–6) for promoted videos every 6 hours';
    /**
     * Execute the console command.
     */
    public function handle()
    {
        Video::where('is_promoted', true)
            ->chunk(100, function ($videos) {
                foreach ($videos as $video) {
                    $video->increment('views', rand(1, 10));

                    $randomLikesCount = rand(1, 6);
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
