<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Comment;
use App\Models\Click;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use App\Mail\StatMail;

class SendStat extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:send-stat';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $article_counts = Click::selectRaw('article_title, count(*) as count')
            ->whereNotNull('article_id')
            ->groupBy('article_title')
            ->get()
            ->map(function($item){
                return ['article_title'=>$item->article_title, 'count'=>$item->count];
            });
        $total_clicks = $article_counts->sum('count');
        Click::whereNotNull('article_id')->delete();
        // Log::alert($article_counts);
        $comments = Comment::whereDate('created_at', Carbon::today())->count();
        Mail::to('mariach10@yandex.ru')->send(new StatMail($comments, $article_counts, $total_clicks));
    }
}
