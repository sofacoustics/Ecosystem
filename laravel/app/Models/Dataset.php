<?php

namespace App\Models;

use App\Services\DatasetRadarFolderBridge;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Dataset extends Model
{
	use HasFactory;

	protected $fillable = [
			'id', 'name', 'description', 'database_id'
	];

	/*
	 * Characters not allowed in dataset names (names are used as file/folder names in downloads
	 * and RADAR uploads). The rule is defined in App\Support\SafeName (also control characters).
	 */
	const NAME_FORBIDDEN_CHARS = \App\Support\SafeName::FORBIDDEN_CHARS;

	/*
	 * Return null if $name is a valid dataset name, otherwise a short description of the problem.
	 * (Uniqueness within the database is not checked here.)
	 */
	public static function nameProblem($name): ?string
	{
		$name = (string) $name;
		if (trim($name) === '')
			return 'empty name';
		if (mb_strlen($name) > 255)
			return 'longer than 255 characters';
		$removed = \App\Support\SafeName::removed($name);
		if ($removed !== null)
			return 'contains ' . $removed;
		return null;
	}

	protected static function boot()
	{
		parent::boot();
		static::deleting(function($model) {
			if($model->radar_id)
			{
				$radar = new DatasetRadarFolderBridge($model);
				if(!$radar->delete())
				{
					// abort deleting the dataset (as before, when delete() threw an exception),
					// otherwise the RADAR folder would remain without its Ecosystem dataset
					throw new \RuntimeException($radar->message.' ('.$radar->details.')');
				}
			}
			$model->datafiles->each->delete();
		});
	}
	/**
	 * Get the files for a dataset
	 * 
	 */
	public function datafiles(): HasMany
	{
		return $this->hasMany(Datafile::class)->orderBy('datasetdef_id');
	}

	//jw:note This creates the database->dataset relationship using standard column names
	public function database(): BelongsTo
	{
		return $this->belongsTo(Database::class);
	}

	public function missing_datafiles()
	{
		$requiredDatasetdefs = $this->database->datasetdefs()->pluck('id');
		$existingDatasetdefs = $this->datafiles->pluck('datasetdef_id');
		$missingDatasetdefs = Datasetdef::whereIn('id', $requiredDatasetdefs->diff($existingDatasetdefs))->get();
		return $missingDatasetdefs;
	}

	/*
	 * Return an HTML anchor element to this dataset
	 */
	public function link() : string
	{
		return '<a href="' . route('datasets.show', [ 'dataset' => $this ]) . '">' . $this->name . '</a>';
	}
}
