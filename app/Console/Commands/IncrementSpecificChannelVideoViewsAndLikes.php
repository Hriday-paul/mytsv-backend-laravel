<?php
namespace App\Console\Commands;

use App\Models\LikedVideo;
use App\Models\Video;
use Illuminate\Console\Command;

class IncrementSpecificChannelVideoViewsAndLikes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'videos:increment specific channels views and likes';
    protected $description = 'Update views (25–50) and likes (5–15) for specific channel videos every 6 hours';
    /**
     * The console command description.
     *
     * @var string
     */

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $channel_ids = [92];

        Video::whereIn('user_id', $channel_ids)
            ->chunk(100, function ($videos) {
                foreach ($videos as $video) {
                    $video->increment('views', rand(25, 50));

                    $randomLikesCount = rand(5, 15);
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
