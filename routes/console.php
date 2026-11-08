<?php

use App\Console\Commands\IncrementPromotedVideoViewsAndLikes;
use App\Console\Commands\IncrementSpecificChannelVideoViewsAndLikes;
use App\Console\Commands\IncrementVideoViewsAndLikes;
use App\Console\Commands\VideoPromotionClear;
use App\Console\Commands\VideoSuspendClear;
use Illuminate\Support\Facades\Schedule;

Schedule::command(IncrementVideoViewsAndLikes::class)->daily();
Schedule::command(IncrementPromotedVideoViewsAndLikes::class)->everySixHours();
Schedule::command(IncrementSpecificChannelVideoViewsAndLikes::class)->everySixHours();
Schedule::command(VideoSuspendClear::class)->daily();
Schedule::command(VideoPromotionClear::class)->daily();


