<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Comment;
use App\Models\User;
use App\Models\Article;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Models\Click;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use App\Mail\StatMail;
use Illuminate\Support\Facades\Notification;
use App\Jobs\VeryLongJob;
use App\Notifications\NewCommentNotify;



class CommentController extends Controller
{
    public function index(){
        $page = (isset($_GET['page'])) ? $_GET["page"] : 0;
        $comments = Cache::rememberForever('comments_'.$page, function(){
        return Comment::latest()->paginate(10);
        });
        return view('comment.index', ['comments'=>$comments]);
    }

    public function store(Request $request){

        $request->validate([
            'text'=>'min:10|required',
        ]);
        $article = Article::FindOrFail($request->article_id);
        $comment = new Comment;
        $comment-> text = $request->text;
        $comment->article_id = $request->article_id;
        $comment->user_id = auth()->id();
        if($comment->save()){
            VeryLongJob::dispatch($article, $comment, auth()->user()->name);
            // Notify the article author about new comment
            if($article->user){
                Notification::send($article->user, new NewCommentNotify($article->title, $article->id));
            }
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
            // Drop all cached comment pages so new entries are visible to moderators immediately
            Cache::flush();
        }
        return redirect()->route('article.show', $request->article_id)->with('message', "Comment add succesful and enter for moderation");
    }

    public function edit(Comment $comment){
        Gate::authorize('comment', $comment);
        return view('comment.edit', ['comment' => $comment]);
    }
    public function update(Request $request, Comment $comment){
        Gate::authorize('comment', $comment);
        $request->validate([
            'text'=>'min:10|required',
        ]);
        $comment->text = $request->text;
        if($comment->save()){
            Cache::flush();
        }
        return redirect()->route('article.show', $comment->article_id)->with('message', "Comment updated successfully");
    }

    public function delete(Comment $comment){
        Gate::authorize('comment', $comment);
        $comment->delete();
        Cache::flush();
        return redirect()->back();
    }

    public function accept(Comment $comment){
        Gate::authorize('comment', $comment);
        $comment->accept = true;
        $article = Article::findOrFail($comment->article_id);
        $users = User::where('id', '!=', $comment->user_id)->get();
        if($comment->save()){
            Notification::send($users, new NewCommentNotify($article->title, $article->id));
            Cache::flush();
        }
        return redirect()->route('comment.index')->with('message', 'Comment accepted successfully');
    }

    public function reject(Comment $comment){
        Gate::authorize('comment', $comment);
        $comment->accept = false;
        $comment->save();
        Cache::flush();
        return redirect()->route('comment.index')->with('message', 'Comment rejected successfully');
    }
}
