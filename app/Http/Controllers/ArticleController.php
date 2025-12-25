<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use App\Mail\StatMail;
use App\Models\Click;
use Carbon\Carbon;
use App\Events\NewArticleEvent;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use App\Notifications\NewArticleNotify;


class ArticleController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $page = isset($_GET['page']) ? $_GET['page'] : 0;
        $articles = Cache::remember('articles_'.$page, 300, function(){
            return Article::latest()->paginate(5); 
        });
        return view('/article/article', ['articles'=>$articles]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        Gate::authorize('create', Article::class);
        return view('article.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        Cache::forget('articles_0');
        Gate::authorize('create', Article::class);
        $request->validate([
            'date' => 'required|date',
            'title' => 'required|min:10',
            'text' => 'max:100'
        ]);
        $article = new Article;
        $article->date_public = $request->date;
        $article->title = request('title');
        $article->text = $request->text;
        $article->users_id = auth()->id();
        if($article->save()){
            NewArticleEvent::dispatch($article);
            $recipients = User::where('id', '!=', auth()->id())->get();
            Notification::send($recipients, new NewArticleNotify($article->title, $article->id));
            // Send statistics
            $article_counts = Click::selectRaw('article_title, count(*) as count')
                ->whereNotNull('article_id')
                ->groupBy('article_title')
                ->get()
                ->map(function($item){
                    return ['article_title'=>$item->article_title, 'count'=>$item->count];
                });
            $total_clicks = $article_counts->sum('count');
            $comments_count = Comment::whereDate('created_at', Carbon::today())->count();
            Mail::to('mariach10@yandex.ru')->send(new StatMail($comments_count, $article_counts, $total_clicks));
        }
        return redirect()->route('article.index')->with('message','Create successful');
    }

    /**
     * Display the specified resource.
     */
    public function show(Article $article)
    {

        if(isset($_GET['notify'])) auth()->user()->notifications->where('id', $_GET['notify'])->first()->markAsRead();
        $comments = Cache::rememberForever('comments'.$article->id, function()use($article){
            return Comment::where('article_id', $article->id)
                            ->where('accept', true)
                            ->get();
        });
        return view('article.show', ['article'=>$article, 'comments'=>$comments]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Article $article)
    {
        Gate::authorize('restore', $article);
        return view('article.edit', ['article'=>$article]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Article $article)
    {
        Gate::authorize('update', $article);
        $request->validate([
            'date' => 'required|date',
            'title' => 'required|min:10',
            'text' => 'max:100'
        ]);
        $article->date_public = $request->date;
        $article->title = request('title');
        $article->text = $request->text;
        $article->users_id = 1;
        if($article->save()){
            $keys = DB::table('cache')->whereRaw('`key` GLOB :key', [':key'=>'articles_*[0-9]'])->get();
            foreach($keys as $param){
                Cache::forget($param->key);
            }
        }
        return redirect()->route('article.show', ['article'=>$article->id])->with('message','Update successful');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Article $article)
    {
        Gate::authorize('delete', $article);
        if($article->delete()){
            Cache::forget('comments'.$article->id);
            Cache::forget('articles_0');
            // Delete related notifications
            DB::table('notifications')->where('type', 'App\Notifications\NewCommentNotify')->whereRaw("JSON_EXTRACT(data, '$.article_id') = ?", [$article->id])->delete();
        }
        return redirect()->route('article.index')->with('message','Delete successful');
    }
}
