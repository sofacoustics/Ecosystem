<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\Attributes\Locked;

use App\Models\Publisher;

class PublisherForm extends Component
{
	public $publisherable;
	#[Locked]
	public $publisherable_id;
	#[Locked]
	public $publisherable_type;
	public $publisher;
	public $publisherName;
	public $nameIdentifier;
	public $nameIdentifierSchemeIndex;
	public $schemeURIother;


	protected $rules = [
		'publisherName' => ['required','max:255'],
		'nameIdentifier' => 'max:255',
		'schemeURIother' => 'max:255',
	];

	protected $messages = [
		'publisherName.required' => 'A name is required.',
		'publisherName.max' => 'The publisher name can be only up to 255 characters.',
		'nameIdentifier.max' => 'The name identifier can be only up to 255 characters.',
		'schemeURIother.max' => 'The scheme URL can be only up to 255 characters.',
	];

	public function mount($publisherable, $publisher = null)
	{
		$this->publisherable = $publisherable;
		if($publisher)
		{
			$this->publisher = $publisher;
			$this->publisherable_id = $publisher->publisherable_id;
			$this->publisherable_type = $publisher->publisherable_type;
			$this->publisherName = $publisher->publisherName;
			$this->nameIdentifier = $publisher->nameIdentifier;
			$this->nameIdentifierSchemeIndex = $publisher->nameIdentifierSchemeIndex;
			$this->schemeURIother = $publisher->schemeURI;
		}
		else
		{
			$this->publisherable_id = $publisherable->id;
			$this->publisherable_type = get_class($publisherable);
		}
	}
	
	public function fillinmydata()
	{
		$this->publisherName = auth()->user()->name;
		$this->nameIdentifier = auth()->user()->orcid;
		$this->nameIdentifierSchemeIndex = 1; // ORCID
		$this->schemeURIother = null;
	}
	
	public function reload()
	{
		if($this->publisherable_type === 'App\Models\Database')
		{
			\App\Models\Database::find($this->publisher->publisherable_id)->touch();
			return redirect()->route('databases.publishers',[ 'database' => $this->publisherable->id ]);
		}
		else
		{
			\App\Models\Tool::find($this->publisher->publisherable_id)->touch();
			return redirect()->route('tools.publishers',[ 'tool' => $this->publisherable->id ]);
		}
	}
	
	public function copyFromCreators()
	{
		$this->authorize('update', $this->publisherable); // currently unused, but callable from the browser
		$this->publisher = new Publisher();
			// This is just a dummy entry
		$this->publisher->publisherable_id = $this->publisherable_id;
		$this->publisher->publisherable_type = $this->publisherable_type;
		$this->publisher->publisherName = "test";
		$this->publisher->nameIdentifier = 1;
		$this->publisher->nameIdentifierSchemeIndex = 0;
		$this->publisher->schemeURI = "test";

		$this->publisher->save();

		session()->flash('message', 'publisher copied successfully.');
		
		$this->reload();
	}
	
	/*
	 * If a link (ORCID, ROR, DOI) has been entered, switch to the corresponding scheme
	 * and remove the URL prefix (called when the input field loses focus).
	 */
	public function updatedNameIdentifier()
	{
		$detected = Publisher::detectNameIdentifier($this->nameIdentifier);
		if($detected)
		{
			$this->nameIdentifierSchemeIndex = (string) $detected['scheme']; // string like the <select> values (0 == null in PHP)
			$this->nameIdentifier = $detected['id'];
			if($detected['schemeURI'])
				$this->schemeURIother = $detected['schemeURI'];
		}
	}

	public function save()
	{
		$this->authorize('update', $this->publisherable); // only owners (if not locked for publication) or admins
		$this->updatedNameIdentifier(); // in case the form was submitted directly after pasting a link
		$this->validate();

		$isNew = !$this->publisher;

		if($isNew)
		{
			$this->publisher = new Publisher();
		}
		
		$this->publisher->publisherable_id = $this->publisherable_id;
		$this->publisher->publisherable_type = $this->publisherable_type;
		$this->publisher->publisherName = $this->publisherName;
		
		if($this->nameIdentifierSchemeIndex!=null)
		{
			$this->publisher->nameIdentifierSchemeIndex = $this->nameIdentifierSchemeIndex;
			$this->publisher->nameIdentifier = $this->nameIdentifier;
			$this->publisher->schemeURI = $this->schemeURIother;
		}
		else
		{
			$this->publisher->nameIdentifierSchemeIndex = null;
			$this->publisher->nameIdentifier = null;
			$this->publisher->schemeURI = null;
		}

		$this->publisher->save();

		session()->flash('message', $isNew ? 'publisher created successfully.' : 'publisher updated successfully.');

		$this->reload();
	}

	public function render()
	{
			return view('livewire.publisher-form');
	}
}