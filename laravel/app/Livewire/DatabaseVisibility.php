<?php

namespace App\Livewire;

use App\Exceptions\ReferenceException;
use App\Jobs\DatabasePublishToRadar;
use App\Jobs\DatabasePublishInBatchToRadar;
use App\Mail\DatabaseDOIAssigned;
use App\Mail\DatabaseDOIAssignmentFailed;
use App\Models\Database;

use App\Http\Resources\DatabaseResource;
use App\Services\DatabaseRadarDatasetBridge;
use App\Services\RadarBridge;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

use Livewire\Component;

use Throwable;

/*
 * https://neon.tech/guides/laravel-livewire-blog#implementing-the-blog-functionality
 */
class DatabaseVisibility extends Component
{
	public $database;
	public $visible;
	public $doi;
	public $status; // set messages to be viewed in view
	public $warning;
	public $error; // set error messages to be viewed in view
	public $radar_status; // null or 0: nothing happened with RADAR yet; 1: DOI assigned; 2: Requested publication (started) 3: Requested publication (finished), curator notified; 4: Database persistently published.

	protected $rules = [
	];

	public function mount(Database $database)
	{
		if($database) 
		{
			$this->database = $database;
			$this->visible = $database->visible;
			$this->doi = $database->doi;
			if ($database->radar_status == null)
				$this->radar_status = 0;
			else
				$this->radar_status = $database->radar_status;
		}
	}

	public function expose()
	{
		$this->authorize('own', $this->database);
		app('log')->info('Exposing database', [
			'feature' => 'database-visibility',
			'database_id' => $this->database->id,
			'user_id' => auth()->user()->id,
		]);
		$this->database->visible = true;
		$this->database->save();
		$this->visible = $this->database->visible;
		$this->js('window.location.reload()'); 
	}

	public function hide()
	{
		$this->authorize('own', $this->database);
		app('log')->info('Hiding database', [
			'feature' => 'database-visibility',
			'database_id' => $this->database->id,
			'user_id' => auth()->user()->id,
		]);
		$this->database->visible = false;
		$this->database->save();
		$this->visible = $this->database->visible;
		$this->js('window.location.reload()'); 
	}

	public function assignDOI()
	{
		$this->authorize('own', $this->database);
		$start = microtime(true);
		$this->dispatch('status-message', 'Starting DOI assignment');
		$this->error = "";
		$this->warning = "";
		$logContext = [
			'method' => __METHOD__,
			'feature' => 'database-visibility',
			'database_id' => $this->database->id,
			'target_url' => config('services.radar.baseurl'),
			'radar_id' => $this->database->radar_id,
			'doi' => $this->database->doi,
		];

		try {
			$radar = new DatabaseRadarDatasetBridge($this->database);
			// create RADAR dataset
			if(!$this->database->radar_id)
			{
					Log::debug("Creating RADAR dataset", [...$logContext, 'duration' => microtime(true) - $start]);
					if($radar->create())
					{
						$this->dispatch('radar-status-changed', 'Dataset created'); // let other livewire components know the radar status has changed
						$this->dispatch('status-message', $radar->message);
						$content_created = $radar->content;
					}
					else
					{
						$this->dispatch('status-message', $radar->message);
						$this->error = $radar->message.' RADAR Message: '.$radar->details.' *** Content created: *** '.json_encode($radar->content);
						return;
					}
			}
			// validate metadata
			else if(!$radar->metadataValidate())
			{
				$this->dispatch('radar-status-changed', 'Validation failed');
				$this->error = $radar->message.' RADAR Message: '.$radar->details;
				// Since there is radar_id, let's check if there is a DOI too
				// We should only delete a radar dataset on errors if there is *no* DOI
				if(is_null($this->database->doi))
					$radar->delete();
				else
					Log::error('The RADAR metadata is invalid for a database with a DOI!', $logContext);
				return;
			}
			if($radar->read())
			{
				$state = $radar?->radar_dataset?->state ?? 'INVALID RADAR STATE';
				if($state  == "PENDING")
				{
					// we need to start the review process in order to get the DOI
					if(!$radar->startreview())
					{
						$this->error = $radar->message.' RADAR Message: '.$radar->details;
						return;
					}
				}
			}
			else
			{
				$this->error = $radar->message.' RADAR Message: '.$radar->details;
				return;
			}
			// retrieve doi
			if($radar->getDOI())
			{
				$this->doi = $radar->doi; 
				$this->dispatch('status-message', $radar->message);
			}
			else
			{
				$this->error = $radar->message.' RADAR Message: '.$radar->details;
				return;
			}
			// stop review process
			if(!$radar->endreview())
			{
				$this->error = $radar->details;
				return;
			}

			$this->database->radar_status = $this->radar_status = 1;
			$this->database->doi = $this->doi;
			$this->database->save();
			Log::info('DOI assigned to database', [...$logContext, 'duration' => microtime(true) - $start]);
			Mail::to($this->database->user->email)->queue(new DatabaseDOIAssigned($this->database));
			Mail::to(config('mail.to.admins'))->queue(new DatabaseDOIAssigned($this->database, true));
		} catch (\Illuminate\Http\Client\RequestException $e) {
			// RADAR (or the web server in front of it) rejected a request: show a readable message
			// instead of the generic error page. The full response is logged by RadarBridge.
			$throwableException = new ReferenceException("Assigning the DOI to database '".$this->database->id."' failed: the RADAR server rejected a request", 0, $e);
			Mail::to($this->database->user->email)->queue(new DatabaseDOIAssignmentFailed($this->database, false, $throwableException));
			Mail::to(config('mail.to.admins'))->queue(new DatabaseDOIAssignmentFailed($this->database, true, $throwableException));
			$this->error = 'The RADAR server rejected a request. ' . RadarBridge::describeFailedResponse($e->response)
				. ' (Reference: ' . $throwableException->getReference() . ')';
			return;
		} catch (\Throwable $e) {
			// Wrap it in your custom exception to generate the reference
			$throwableException = new ReferenceException("Assigning the DOI to database '".$this->database->id."' failed due to an exception", 0, $e);
			$reference = $throwableException->getReference();
			//jw:note Don't log here, do it in Handler.php Log::notice("DatabaseVisibility::assignDOI(): Caught exception when trying to assign a DOI. (". $e->getMessage().")");
			Mail::to($this->database->user->email)->queue(new DatabaseDOIAssignmentFailed($this->database, false, $throwableException));
			Mail::to(config('mail.to.admins'))->queue(new DatabaseDOIAssignmentFailed($this->database, true, $throwableException));
			throw $throwableException; // rethrow our exception with the reference so the default handling also occurs (output reference code for user and log).
		}
		// reload the page so that non-Livewire parts (e.g., the header) show the new DOI
		return redirect()->route('databases.visibility', $this->database)->with('success', 'A DOI has been assigned to your database: '.$this->doi);
	}

	public function submitToPublish()
	{
		$this->authorize('own', $this->database);
		try {
			return $this->submitToPublishSteps();
		} catch (\Illuminate\Http\Client\RequestException $e) {
			// RADAR (or the web server in front of it) rejected a request: show a readable message
			$this->error = 'The RADAR server rejected a request. ' . RadarBridge::describeFailedResponse($e->response);
		}
	}

	protected function submitToPublishSteps() // not public: must not be callable from the browser
	{
		//$this->dispatch('status-message', 'Updating metadata');
		$this->error = "";
		$this->warning = "";

		// sanity check: does RADAR ddataset exist?

		// check that all datasets have the correct number of datafiles
		if(!$this->database->checkForIncompleteDatasets($message))
		{
			$this->warning = "Your dataset contains datasets with missing datafiles. $message";
		}
		$radar = new DatabaseRadarDatasetBridge($this->database);
		if(!$radar->verifyExists()) // RADAR dataset deleted in RADAR? Then warn, do not reset automatically
		{
			$this->error = 'The DOI of this database could not be found at DOI publishing systems, thus, this database cannot be published. '
				. 'Please contact the administrators of the SONICOM Ecosystem (the DOI needs to be reset).';
			return;
		}
		if($radar->update())
		{
			$this->dispatch('radar-status-changed', 'Dataset updated'); // let other livewire components know the radar status has changed
			$this->dispatch('status-message', $radar->message);
			$content_created = $radar->content;
		}
		else
		{
			$this->dispatch('status-message', $radar->message);
			$this->error = $radar->message.' RADAR Message: '.$radar->details.' *** Content updated: *** '.json_encode($radar->content);
			return;
		}
			// validate metadata
		if(!$radar->metadataValidate())
		{
			$this->dispatch('radar-status-changed', 'Validation failed');
			$this->error = $radar->message.' RADAR Message: '.$radar->details.' *** Content created: *** '.json_encode($content_created);
			return;
		}

		$this->database->radar_status = $this->radar_status = 2; // started publishing. Will set to '3' when publication upload has finished.
		$this->database->save();

		// upload and review start now in job
		//DatabasePublishToRadar::dispatch($this->database, auth()->user());
		DatabasePublishInBatchToRadar::dispatch($this->database, auth()->user());

		return redirect()->route('databases.visibility', $this->database)->with('success', 'Your database is being published and you will be informed per email when the task has finished');
	}

	public function render()
	{
		return view('livewire.database-visibility');
	}
}
