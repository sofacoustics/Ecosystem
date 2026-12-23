<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CommentPolicy
{
	public function viewAny(?User $user) : Response
	{
		return Response::allow();
	}

	public function view(?User $user, Comment $comment) : Response
	{
		return Response::allow();
	}

	/**
	 * Any logged-in user may comment. Comments are created via the Livewire CommentForm, which is
	 * only reachable on pages the user can view (hidden databases: owner and admins only).
	 */
	public function create(User $user): Response
	{
		return Response::allow();
	}

	/**
	 * Determine whether the user can update the model. Admin role overwrites.
	 */
	public function update(User $user, Comment $comment): Response
	{
		if($user->hasRole('admin') || $user->id == $comment->user_id) // allow only for authors and admins
			return Response::allow();
		return Response::deny('You cannot edit this comment because you do not own it!');
	}

	/**
	 * Determine whether the user can delete the model. Admin role overwrites.
	 */
	public function delete(User $user, Comment $comment): Response
	{
		if($user->hasRole('admin') || $user->id == $comment->user_id) // allow only for authors and admins
			return Response::allow();
		return Response::deny('You cannot delete this comment because you do not own it!');
	}
}
