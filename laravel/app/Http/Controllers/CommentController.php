<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Models\Comment;
use App\Models\Database;
use App\Models\Tool;

class CommentController extends Controller
{

	public function __construct()
	{
		// Automatically protects: index, show, create, store, edit, update, destroy
		$this->authorizeResource(Comment::class, 'comment');
	}

	public function index($id)
	{
		$route = Route::current();
		if($route->named('databases.comments'))
		{
			$commentable = $id instanceof Database ? $id : Database::find($id); // {database} is bound to a model (AppServiceProvider)
			if($commentable == null) return; // no entry found
			return view('databases.comments.index', ['commentable' =>$commentable]);
		}
		else
		{
			$commentable = $id instanceof Tool ? $id : Tool::find($id); // {tool} is bound to a model (AppServiceProvider)
			if($commentable == null) return; // no entry found
			return view('tools.comments.index', ['commentable' =>$commentable]);
		}
	}
	
	public function edit(Comment $comment)
	{
		if($comment->commentable == null) return; // no database or tool found
		if($comment->commentable_type === 'App\Models\Database')
			return view('databases.comments.edit', ['commentable' =>$comment->commentable, 'comment' => $comment]);
		else
			return view('tools.comments.edit', ['commentable' =>$comment->commentable, 'comment' => $comment]);
	}
	
	public function destroy(Comment $comment)
	{
		$comment->delete();
		return redirect()->back();
	}
}
