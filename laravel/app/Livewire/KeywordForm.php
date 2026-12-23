<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\Attributes\Locked;

use App\Models\Keyword;

class KeywordForm extends Component
{
	public $keywordable;
	#[Locked]
	public $keywordable_id;
	#[Locked]
	public $keywordable_type;
	public $keyword;
	public $keywordName;
	public $keywordSchemeIndex;
	public $schemeURI;
	public $valueURI;
	public $classificationCode;


	protected $rules = [
		'keywordName' => ['required','max:255'],
		'schemeURI' => 'max:255',
		'valueURI' => 'max:255',
		'classificationCode' => 'max:255',
	];

	protected $messages = [
		'keywordName.required' => 'A keyword is required.',
		'keywordName.max' => 'The keyword can be only up to 255 characters.',
		'schemeURI.max' => 'The scheme URL can be only up to 255 characters.',
		'valueURI.max' => 'The full URL can be only up to 255 characters.',
		'classificationCode.max' => 'The classification code can be only up to 255 characters.',
	];

	public function mount($keywordable, $keyword = null)
	{
		$this->keywordable = $keywordable;
		if($keyword)
		{
			$this->keyword = $keyword;
			$this->keywordable_id = $keyword->keywordable_id;
			$this->keywordable_type = $keyword->keywordable_type;
			$this->keywordName = $keyword->keywordName;
			$this->keywordSchemeIndex = $keyword->keywordSchemeIndex;
			$this->schemeURI = $keyword->schemeURI;
			$this->valueURI = $keyword->valueURI;
			$this->classificationCode = $keyword->classificationCode;
		}
		else
		{
			$this->keywordable_id = $keywordable->id;
			$this->keywordable_type = get_class($keywordable);
		}
	}

	public function save()
	{
		$this->authorize('update', $this->keywordable); // only owners (if not locked for publication) or admins
		$this->validate();

		$isNew = !$this->keyword;

		if($isNew)
		{
			$this->keyword = new Keyword();
		}
		
		$this->keyword->keywordable_id = $this->keywordable_id;
		$this->keyword->keywordable_type = $this->keywordable_type;

		if (empty($this->keywordSchemeIndex))
		{	 $this->keyword->keywordSchemeIndex = 0; } // 0 = Other
		else
		{	 $this->keyword->keywordSchemeIndex = $this->keywordSchemeIndex; }
		$this->keyword->keywordName = $this->keywordName;
		$this->keyword->schemeURI = $this->schemeURI;
		$this->keyword->valueURI = $this->valueURI;
		$this->keyword->classificationCode = $this->classificationCode;

		$this->keyword->save();

    session()->flash('message', $isNew ? 'keyword created successfully.' : 'keyword updated successfully.');

		if($this->keywordable_type === 'App\Models\Database')
		{
			\App\Models\Database::find($this->keyword->keywordable_id)->touch();
			return redirect()->route('databases.keywords',[ 'database' => $this->keywordable->id ]);
		}
		else
		{
			\App\Models\Tool::find($this->keyword->keywordable_id)->touch();
			return redirect()->route('tools.keywords',[ 'tool' => $this->keywordable->id ]);
		}
	}

	public function render()
	{
			return view('livewire.keyword-form');
	}
}