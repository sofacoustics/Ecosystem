<?php

use App\Http\Controllers\WidgetController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\CreatorController;
use App\Http\Controllers\PublisherController;
use App\Http\Controllers\SubjectAreaController;
use App\Http\Controllers\RightsholderController;
use App\Http\Controllers\KeywordController;
use App\Http\Controllers\RelatedIdentifierController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\DatabaseController;
use App\Http\Controllers\DatafileController;
use App\Http\Controllers\DatasetController;
use App\Http\Controllers\DatasetdefController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ServiceLogController;
//use App\Http\Controllers\RadarController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\ToolController;
use Illuminate\Support\Facades\Route;
use Illuminate\Database\Eloquent\Model;

//
//jw:test route to display X-Forwarded headers
//
//use Illuminate\Http\Request;
//Route::get('/test-proxy-headers', function (Request $request) {
//	return response()->json([
//	'X-Forwarded-For' => $request->header('X-Forwarded-For'),
//	'X-Forwarded-Host' => $request->header('X-Forwarded-Host'),
//	'X-Forwarded-Port' => $request->header('X-Forwarded-Port'),
//	'X-Forwarded-Proto' => $request->header('X-Forwarded-Proto'),
//	'All Received Headers' => $request->headers->all(),
//	]);
//});
//
//jw:test test '500' error page
//Route::get('/test-500', function() {
//	abort(500, 'Simulated Internal Server Error');
//});


/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () { return view('landing', [
	'database' => \App\Models\Database::where('databases.visible', '=', 1)->orderBy('updated_at', 'desc')->first(),
	'datafile' => \App\Models\Datafile::whereIn('dataset_id', 
									\App\Models\Dataset::whereIn('database_id', 
										\App\Models\Database::where('databases.visible', '=', 1)->pluck('id')
										)->pluck('id')
									)->orderBy('updated_at', 'desc')->first(), 
	'tool' => \App\Models\Tool::orderBy('updated_at', 'desc')->first()]
); })->name('home');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

// SONICOM
/// RADAR
//Route::get('/radar', [RadarController::class, 'index'])->name('radar');

/// ABOUT etc
Route::view('/about', 'pages.about')->name('about');
Route::view('/scenarios', 'pages.scenarios')->name('scenarios');
Route::view('/challenges', 'pages.challenges')->name('challenges');
Route::view('/terms-of-use', 'pages.terms-of-use')->name('terms-of-use');

////////////////////////////////////////////////////////////////////////////////
// DATABASE
////////////////////////////////////////////////////////////////////////////////
//jw:note If you specify 'database' where the id is in the URL, then it will be used to get model data for the controller method
//jw:note 'implicit binding' https://laravel.com/docs/11.x/routing#implicit-binding

// All CRUD routes are protected in the controller __construct() function by the $this->authorizeResource(Database::class, 'database'); function
Route::resource('databases', DatabaseController::class)->except(['store', 'update']); // saving is done by the Livewire DatabaseForm; the old store/update accepted arbitrary fields

// Grouping all non CRUD routes so we don't need to specify /database/{database} for every route
Route::prefix('databases/{database}')->group(function () {

	// admin routes
	Route::middleware(['auth', 'admin'])->group(function () {
		Route::get('/datathek', [DatabaseController::class, 'datathek'])->name('databases.datathek'); // display Datathek status and actions for admin testing
	});

	// owner routes ('own' policy)
	Route::middleware(['auth', 'can:own,database'])->group(function () { 
		Route::get('/update', [DatabaseController::class, 'upload'])->name('databases.upload'); // bulk upload
		Route::get('/subjectareas', [SubjectAreaController::class, 'index'])->name('databases.subjectareas');
		Route::get('/rightsholders', [RightsholderController::class, 'index'])->name('databases.rightsholders');
		Route::get('/keywords', [KeywordController::class, 'index'])->name('databases.keywords');
		Route::get('/relatedidentifiers', [RelatedIdentifierController::class, 'index'])->name('databases.relatedidentifiers');
		Route::get('/creators', [CreatorController::class, 'index'])->name('databases.creators');
		Route::get('/publishers', [PublisherController::class, 'index'])->name('databases.publishers');
		Route::get('/purge', [DatabaseController::class, 'purge'])->name('databases.purge');
		Route::get('/visibility', [DatabaseController::class, 'visibility'])->name('databases.visibility');
	});

	// duplicate: anyone who may create databases, from any database they can view (the copy belongs to them)
	Route::get('/duplicate', [DatabaseController::class, 'duplicate'])->name('databases.duplicate')
		->middleware(['auth', 'can:create,App\Models\Database', 'can:view,database']);

	// auth routes (logged in users)
	Route::middleware(['auth'])->group(function () {
		Route::get('/comments', [CommentController::class, 'index'])->name('databases.comments');
	});

	// public routes, also for guests ('download' policy protects hidden databases)
	Route::get('/download', [DatabaseController::class, 'download'])->name('databases.download')->middleware('can:download,database');

	// public routes, also for guests ('view' policy protects hidden databases)
	Route::middleware(['can:view,database'])->group(function () {
		Route::get('/datasetdefs', [DatabaseController::class, 'datasetdefs'])->name('databases.datasetdefs');
		Route::get('/showdatasets', [DatabaseController::class, 'showdatasets'])->name('databases.showdatasets');
	});
});

// Reordering of metadata entries and dataset definitions.
// These are called with the id of the entry (not of the database), thus they are not in the
// 'databases/{database}' group. Authorization ('update' on the parent database or tool) is
// done in the controllers.
Route::middleware(['auth'])->group(function () {
	Route::get('/rightsholders/{rightsholder}/up', [RightsholderController::class, 'up'])->name('rightsholders.up');
	Route::get('/rightsholders/{rightsholder}/down', [RightsholderController::class, 'down'])->name('rightsholders.down');
	Route::get('/keywords/{keyword}/up', [KeywordController::class, 'up'])->name('keywords.up');
	Route::get('/keywords/{keyword}/down', [KeywordController::class, 'down'])->name('keywords.down');
	Route::get('/creators/{creator}/up', [CreatorController::class, 'up'])->name('creators.up');
	Route::get('/creators/{creator}/down', [CreatorController::class, 'down'])->name('creators.down');
	Route::get('/publishers/{publisher}/up', [PublisherController::class, 'up'])->name('publishers.up');
	Route::get('/publishers/{publisher}/down', [PublisherController::class, 'down'])->name('publishers.down');
	Route::get('/relatedidentifiers/{relatedidentifier}/up', [RelatedIdentifierController::class, 'up'])->name('relatedidentifiers.up');
	Route::get('/relatedidentifiers/{relatedidentifier}/down', [RelatedIdentifierController::class, 'down'])->name('relatedidentifiers.down');
	Route::get('/datasetdefs/{datasetdef}/up', [DatabaseController::class, 'datasetdefup'])->name('datasetdefs.up');
	Route::get('/datasetdefs/{datasetdef}/down', [DatabaseController::class, 'datasetdefdown'])->name('datasetdefs.down');
});

////////////////////////////////////////////////////////////////////////////////
// DATASET
////////////////////////////////////////////////////////////////////////////////
Route::resource('datasets', DatasetController::class)->only(['index', 'show', 'edit', 'destroy']); // saving: Livewire DatasetForm
Route::resource('databases.datasets', DatasetController::class)->only(['create']); // /databases/{{database}}/datasets (https://davecalnan.blog/laravel-routing-gotchas)
Route::post('/datasets/{dataset}/uploadtoradar', [DatasetController::class, 'uploadtoradar'])->name('datasets.uploadtoradar')->middleware('auth', 'admin');
Route::delete('/datasets/{dataset}/deletefromradar', [DatasetController::class, 'deletefromradar'])->name('datasets.deletefromradar')->middleware('auth', 'admin');
////////////////////////////////////////////////////////////////////////////////
// DATAFILES
////////////////////////////////////////////////////////////////////////////////
Route::resource('datafiles', DatafileController::class)->only(['index', 'show', 'destroy']);
Route::post('/datafiles/{datafile}/uploadtoradar', [DatafileController::class, 'uploadtoradar'])->name('datafiles.uploadtoradar')->middleware('auth', 'admin');
Route::delete('/datafiles/{datafile}/deletefromradar', [DatafileController::class, 'deletefromradar'])->name('datafiles.deletefromradar')->middleware('auth', 'admin');
Route::post('/datafiles/{datafile}/rerunservice', [DatafileController::class, 'rerunService'])->name('datafiles.rerunservice')->middleware('auth', 'role:admin');
////////////////////////////////////////////////////////////////////////////////
// DATASETDEFS
////////////////////////////////////////////////////////////////////////////////
Route::resource('datasetdefs', DatasetdefController::class)->only(['edit', 'destroy']); // datasetdefs are listed/created via databases.datasetdefs
Route::get('datasetdefs/{datasetdef}/duplicate', [DatasetdefController::class, 'duplicate'])->name('datasetdefs.duplicate');
Route::post('datasetdefs/{datasetdef}/rerunservice', [DatasetdefController::class, 'rerunService'])->name('datasetdefs.rerunservice')->middleware('auth', 'role:admin');
////////////////////////////////////////////////////////////////////////////////
// CREATORS
////////////////////////////////////////////////////////////////////////////////
Route::resource('creators', CreatorController::class)->only(['edit', 'destroy']); // list: databases.creators / tools.creators; saving: Livewire form
////////////////////////////////////////////////////////////////////////////////
// Publishers
////////////////////////////////////////////////////////////////////////////////
Route::resource('publishers', PublisherController::class)->only(['edit', 'destroy']); // list: databases.publishers / tools.publishers; saving: Livewire form
////////////////////////////////////////////////////////////////////////////////
// SubjectAreas
////////////////////////////////////////////////////////////////////////////////
Route::resource('subjectareas', SubjectAreaController::class)->only(['edit', 'destroy']); // list: databases.subjectareas / tools.subjectareas; saving: Livewire form
////////////////////////////////////////////////////////////////////////////////
// Rightsholders
////////////////////////////////////////////////////////////////////////////////
Route::resource('rightsholders', RightsholderController::class)->only(['edit', 'destroy']); // list: databases.rightsholders / tools.rightsholders; saving: Livewire form
////////////////////////////////////////////////////////////////////////////////
// Keywords
////////////////////////////////////////////////////////////////////////////////
Route::resource('keywords', KeywordController::class)->only(['edit', 'destroy']); // list: databases.keywords / tools.keywords; saving: Livewire form
////////////////////////////////////////////////////////////////////////////////
// RelatedIdentifiers
////////////////////////////////////////////////////////////////////////////////
Route::resource('relatedidentifiers', RelatedIdentifierController::class)->only(['edit', 'destroy']); // list: databases.relatedidentifiers / tools.relatedidentifiers; saving: Livewire form
////////////////////////////////////////////////////////////////////////////////
// Comments
////////////////////////////////////////////////////////////////////////////////
Route::resource('comments', CommentController::class)->only(['edit', 'destroy']); // creating/saving: Livewire CommentForm
////////////////////////////////////////////////////////////////////////////////
/// WIDGETs
////////////////////////////////////////////////////////////////////////////////
Route::resource('widgets', WidgetController::class)->only(['index', 'show']);
////////////////////////////////////////////////////////////////////////////////
/// TOOLS
////////////////////////////////////////////////////////////////////////////////
Route::resource('tools', ToolController::class)->only(['index', 'show', 'create', 'edit', 'destroy']); // saving: Livewire ToolForm
Route::prefix('tools/{tool}')->group(function () {
	// admin routes
	Route::middleware(['auth', 'admin'])->group(function () {
		Route::get('/datathek', [ToolController::class, 'datathek'])->name('tools.datathek'); // display Datathek status and actions for admin testing
	});

	// owner routes ('own' policy), same as for databases
	Route::middleware(['auth', 'can:own,tool'])->group(function () {
		Route::get('/upload', [ToolController::class, 'upload'])->name('tools.upload');
		Route::get('/doi', [ToolController::class, 'doi'])->name('tools.doi');
		Route::get('/creators', [CreatorController::class, 'index'])->name('tools.creators');
		Route::get('/publishers', [PublisherController::class, 'index'])->name('tools.publishers');
		Route::get('/subjectareas', [SubjectAreaController::class, 'index'])->name('tools.subjectareas');
		Route::get('/rightsholders', [RightsholderController::class, 'index'])->name('tools.rightsholders');
		Route::get('/keywords', [KeywordController::class, 'index'])->name('tools.keywords');
		Route::get('/relatedidentifiers', [RelatedIdentifierController::class, 'index'])->name('tools.relatedidentifiers');
	});

	// duplicate: anyone who may create tools (the copy belongs to them)
	Route::get('/duplicate', [ToolController::class, 'duplicate'])->name('tools.duplicate')
		->middleware(['auth', 'can:create,App\Models\Tool']);

	// auth routes (logged in users)
	Route::middleware(['auth'])->group(function () {
		Route::get('/comments', [CommentController::class, 'index'])->name('tools.comments');
	});
});
////////////////////////////////////////////////////////////////////////////////
/// SERVICEs
////////////////////////////////////////////////////////////////////////////////
// admin: status of service jobs and failed service logs (not database specific)
Route::middleware(['auth', 'admin'])->group(function () {
	Route::get('/admin/services', [ServiceController::class, 'status'])->name('admin.services');
	Route::get('/admin/services/jobs/{id}/remove', [ServiceLogController::class, 'removejob'])->name('servicelog.removejob');
	Route::delete('/admin/services/jobs', [ServiceLogController::class, 'removealljobs'])->name('servicelog.removealljobs'); // Service jobs only
	Route::delete('/admin/services/logs/{id}', [ServiceLogController::class, 'removelog'])->name('servicelog.removelog'); // single log entry
});
Route::resource('services', ServiceController::class)->only(['index', 'show']);
////////////////////////////////////////////////////////////////////////////////
/// PROFILE
////////////////////////////////////////////////////////////////////////////////
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile', [ProfileController::class, 'process'])->name('profile.process');
    Route::get('/profile/callback', [ProfileController::class, 'callback'])->name('profile.callback');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
