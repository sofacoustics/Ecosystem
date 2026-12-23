<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Models\Database;
use App\Models\Dataset;

use App\Services\DatasetRadarFolderBridge;
use Illuminate\Support\Facades\Cache;

class DatasetController extends Controller
{
	public function __construct()
	{
		// Automatically protects: index, show, store, edit, update, destroy using DatasetPolicy.
		// 'create' is excluded because DatasetPolicy::create needs the parent Database; it is authorized in create().
		$this->authorizeResource(Dataset::class, 'dataset', ['except' => ['create']]);
	}

	/**
	 * Display a listing of the resource.
	 */
	public function index()
	{
		// Guests: datasets of visible databases only; users: plus their own databases; admins: all.
		$user = auth()->user();
		$datasets = Dataset::with('database')
			->when(!$user?->hasRole('admin'), function ($query) use ($user) {
				$query->whereHas('database', function ($db) use ($user) {
					// explicit grouping so the OR does not escape the relation constraint
					$db->where(function ($w) use ($user) {
						$w->where('visible', 1);
						if ($user)
							$w->orWhere('user_id', $user->id);
					});
				});
			})
			->get();
		return view('datasets.index', ['datasets' => $datasets]);
	}

	/**
	 * Show the form for creating a new resource.
	 */
	public function create(Database $database)
	{
		$this->authorize('create', [Dataset::class, $database]); // DatasetPolicy::create($user, $database)
		Cache::forget('database' . $database->id);
		return view('datasets.create', ['database' => $database]);
	}

	/**
	 * Store a newly created resource in storage.
	 */
	public function store(Request $request)
	{
		//
	}

	/**
	 * Display the specified resource.
	 */
	public function show(Dataset $dataset)
	{
		return view('datasets.show', ['dataset' => $dataset]);
	}


	/**
	 * Show the form for editing the specified resource.
	 */
	public function edit(Dataset $dataset)
	{
		Cache::forget('database' . $dataset->database->id);
		return view('datasets.edit', ['dataset' => $dataset]);
	}

	/**
	 * Update the specified resource in storage.
	 */
	public function update(Request $request, string $id)
	{
		//
	}

	/**
	 * Remove the specified resource from storage.
	 */
	public function destroy(Dataset $dataset)
	{
		$dataset->database->touch();
		$dataset->delete();
		Cache::forget('database' . $dataset->database->id);
		return redirect()->back();
	}

	/*
	 * Upload this dataset and it's datafiles to RADAR
	 */
	public function uploadtoradar(Dataset $dataset)
	{
		// create dataset folders
		$radar = new DatasetRadarFolderBridge($dataset);
		if(!$radar->upload())
		{
			return redirect()->back()->with('error', $radar->message.' ('.$radar->details.')');
		}
		else
		{
			return redirect()->back()->with('success', $radar->message);
		}
		//
		//
		// upload datafiles
		return redirect()->back()->with('error', 'Failed to upload to radar. Unknown error');
	}

	public function deletefromradar(Dataset $dataset)
	{
		if($dataset->radar_id)
		{
			$radar = new DatasetRadarFolderBridge($dataset);
			if($radar->delete())
			{
				return redirect()->back()->with('success', $radar->message);
			}
			else
			{
				return redirect()->back()->with('error', $radar->message.' ('.$radar->details.')');
			}
		}
		return redirect()->back()->with('error', 'This dataset is not associated with a RADAR folder');
	}


}
