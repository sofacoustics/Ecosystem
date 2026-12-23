<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Resources\DatabaseCollection;
use App\Http\Resources\DatabaseResource;
use App\Models\Database;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

/*
 * API DEACTIVATED: it is unused, and the routes below returned all databases, including hidden ones,
 * with all fields to anyone. Before reactivating: filter by visibility/'view' policy and limit
 * the exposed fields (DatabaseResource uses parent::toArray()). Note: Database::getRadarJson() uses
 * /api/databases/{id}?format=radar and does not work while the API is deactivated.
 */

/*
Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::get('/databases', function () {
    return new DatabaseCollection(Database::all());
});
*/
/*
Route::get('/databases/{id}', function (string $id) {
    return new DatabaseResource(Database::findOrFail($id));
});
*/
/*
Route::get('/databases/{id}/{option?}', function (string $id) {
    return new DatabaseResource(Database::findOrFail($id));
});
*/
/*
Route::get('/databases/{id}', function ($id) {
    return (new DatabaseResource(Database::findOrFail($id)));
});
*/
// Use Api controller so we can eager load databases
//Route::get('/databases/{database}', [ App\Http\Controllers\Api\DatabaseController::class, 'show']); // this is unused currently and it is not extended to Tools!

