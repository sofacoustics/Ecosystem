<?php

namespace App\Policies;

use App\Models\Database;
use App\Models\Dataset;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DatasetPolicy
{
	/**
	 * Determine whether the user can view any models.
	 * Guests are allowed; DatasetController::index filters out datasets of hidden databases.
	 */
	public function viewAny(?User $user): bool
	{
		return true;
	}

	/**
	 * Determine whether the user can view the dataset. Admin role overwrites. 
	 */
	public function view(?User $user, Dataset $dataset): Response
	{
		$database = $dataset->database;
		$isVisible = (bool) ($database?->visible ?? false);

		if ($user !== null) {
			if ($user->hasRole('admin')) {
				return Response::allow();
			}

			if ($database !== null && (int) $user->id === (int) $database->user_id) {
				return Response::allow();
			}
		}

		if ($isVisible) {
			return Response::allow();
		}

		return Response::deny('You cannot view this dataset because it is not public and you do not own it!');
	}

	/**
	 * Determine whether the user can create models. Admin role overwrites
	 *
	 * Note that we're passing a *database* here!
	 */
	public function create(User $user, Database $database): Response
	{
		if(auth()->user()->hasRole('admin'))
			$access = true;
		else
			$access = ($user->id == $database->user_id && $database->radar_status < 2);
		return $access
			? Response::allow()
			: Response::deny('You can not create a dataset because you do not own this database or it is locked for persistent publication!');
	}

	/**
	 * Determine whether the user can update the model.
	 */
	public function update(User $user, Dataset $dataset): bool
	{
		if(auth()->user()->hasRole('admin'))
			return true;
		if($user->id === $dataset->database->user_id && $dataset->database->radar_status < 2)
			return true;
		return false;
	}

	/**
	 * Determine whether the user can delete the model.
	 */
	public function delete(User $user, Dataset $dataset): bool
	{
		if(auth()->user()->hasRole('admin'))
			return true;
		if($user->id === $dataset->database->user_id && $dataset->database->radar_status < 2)
			return true;
		return false;
	}

	/**
	 * Determine whether the user can restore the model.
	 */
	public function restore(User $user, Dataset $dataset): bool
	{
		if($user->id === $dataset->database->user_id)
			return true;
		return false;
	}

	/**
	 * Determine whether the user can permanently delete the model.
	 */
	public function forceDelete(User $user, Dataset $dataset): bool
	{
		if($user->id === $dataset->database->user_id)
			return true;
		return false;
	}
}
