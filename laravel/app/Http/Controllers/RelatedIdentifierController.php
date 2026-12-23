<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\Route;

use Illuminate\Http\Request;
use App\Models\RelatedIdentifier;
use App\Models\Database;
use App\Models\Tool;

class RelatedIdentifierController extends Controller
{
 	public function index($id)
	{
		$route = Route::current();
		if($route->named('databases.relatedidentifiers'))
		{
			$relatedidentifierable = $id instanceof Database ? $id : Database::find($id); // {database} is bound to a model (AppServiceProvider)
			if($relatedidentifierable == null) return; // no entry found
			return view('databases.relatedidentifiers.index', ['relatedidentifierable' =>$relatedidentifierable]);
		}
		else
		{
			$relatedidentifierable = $id instanceof Tool ? $id : Tool::find($id); // {tool} is bound to a model (AppServiceProvider)
			if($relatedidentifierable == null) return; // no entry found
			return view('tools.relatedidentifiers.index', ['relatedidentifierable' =>$relatedidentifierable]);
		}
	}
	
	public function edit(RelatedIdentifier $relatedidentifier)
	{
		if($relatedidentifier->relatedidentifierable == null) return; // no database or tool found
		if($relatedidentifier->relatedidentifierable_type === 'App\Models\Database')
			return view('databases.relatedidentifiers.edit', ['relatedidentifierable' =>$relatedidentifier->relatedidentifierable, 'relatedidentifier' => $relatedidentifier]);
		else
			return view('tools.relatedidentifiers.edit', ['relatedidentifierable' =>$relatedidentifier->relatedidentifierable, 'relatedidentifier' => $relatedidentifier]);
	}

	public function destroy(RelatedIdentifier $relatedidentifier)
	{
		$this->authorize('update', $relatedidentifier->relatedidentifierable); // only owners of the parent (if not locked for publication) or admins
		if($relatedidentifier->relatedidentifierable_type === 'App\Models\Database')
			\App\Models\Database::find($relatedidentifier->relatedidentifierable_id)->touch();
		else
			\App\Models\Tool::find($relatedidentifier->relatedidentifierable_id)->touch();
		$relatedidentifier->delete();
		return redirect()->back();
	}

	public function copyRelatedIdentifier(RelatedIdentifier $A, RelatedIdentifier $B)
	{
		$B->relatedidentifierable_id = $A->relatedidentifierable_id;
		$B->relatedidentifierable_type = $A->relatedidentifierable_type;
		$B->name = $A->name;
		$B->relatedidentifiertype = $A->relatedidentifiertype;
		$B->relationtype = $A->relationtype;
		$B->created_at = $A->created_at;
		$B->updated_at = $A->updated_at;
		return $B;
	}

	public function up($id)
	{
		$relatedidentifierA = RelatedIdentifier::findOrFail($id);
		$this->authorize('update', $relatedidentifierA->relatedidentifierable); // only owners of the parent (or admins) may reorder
		$relatedidentifierB = RelatedIdentifier::where('relatedidentifierable_id',$relatedidentifierA->relatedidentifierable_id)
			->where('relatedidentifierable_type',$relatedidentifierA->relatedidentifierable_type)
			->where('id','<', $id)
			->get()
			->last();
		$temp = new RelatedIdentifier;
		$temp = $this->copyRelatedIdentifier($relatedidentifierA, $temp); 
		$relatedidentifierA = $this->copyRelatedIdentifier($relatedidentifierB, $relatedidentifierA);
		$relatedidentifierB = $this->copyRelatedIdentifier($temp, $relatedidentifierB);
		$relatedidentifierA->save(); 
		$relatedidentifierB->save();
		return redirect()->back();
	}

	public function down($id)
	{
		$relatedidentifierA = RelatedIdentifier::findOrFail($id);
		$this->authorize('update', $relatedidentifierA->relatedidentifierable); // only owners of the parent (or admins) may reorder
		$relatedidentifierB = RelatedIdentifier::where('relatedidentifierable_id',$relatedidentifierA->relatedidentifierable_id)
			->where('relatedidentifierable_type',$relatedidentifierA->relatedidentifierable_type)
			->where('id','>', $id)
			->get()
			->first();
		$temp = new RelatedIdentifier;
		$temp = $this->copyRelatedIdentifier($relatedidentifierA, $temp); 
		$relatedidentifierA = $this->copyRelatedIdentifier($relatedidentifierB, $relatedidentifierA);
		$relatedidentifierB = $this->copyRelatedIdentifier($temp, $relatedidentifierB);
		$relatedidentifierA->save(); 
		$relatedidentifierB->save();
		return redirect()->back();
	}
}
