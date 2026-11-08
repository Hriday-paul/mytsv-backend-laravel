<?php
namespace App\Console\Commands;

use App\Models\Video;
use Carbon\Carbon;
use Illuminate\Console\Command;

class VideoPromotionClear extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:video-promotion-clear';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Remove promoted videos after promoted date expired';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $removePromotedVideos = Video::where('is_promoted', true)
            ->where('promoted_until', '<=', Carbon::today())
            ->get();

        foreach ($removePromotedVideos as $video) {
            $video->is_promoted = false;
            $video->promoted_until = null;
            $video->save();

            $this->info("Remove video: {$video->title} (ID: {$video->id}) from promoted videos");
        }

        $this->info('Promoted video removed successfully.');
    }
}
