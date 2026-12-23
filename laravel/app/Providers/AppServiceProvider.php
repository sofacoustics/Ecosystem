<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

use Opcodes\LogViewer\Facades\LogViewer;

/*
 * This *was* necessary to get livewire to upload files. However, it turns
 * out that simply setting the X-Forwarded-Proto header to https fixes *everything*!
 use Illuminate\Support\Facades\URL;
 */
use Illuminate\Database\Eloquent\Model;

use App\Models\Database;
use App\Models\Datafile;
use App\Models\Tool;
use App\Models\User;
use App\Observers\DatafileObserver;

class AppServiceProvider extends ServiceProvider
{
	/**
	 * Register any application services.
	 */
	public function register(): void
	{
			//
	}

	/**
	 * Bootstrap any application services.
	 */
	public function boot(): void
	{
		//
		Datafile::observe(DatafileObserver::class);

		// Always bind {database} route parameters to a Database model, even if the controller
		// method does not type-hint it (e.g. CreatorController::index($id)). Otherwise route
		// middleware such as 'can:own,database' receives a plain id and always denies access.
		Route::model('database', Database::class);
		Route::model('tool', Tool::class); // same for {tool} (e.g. 'can:own,tool' on the tool metadata routes)

		// Increase rate limit to avoid "429 Too Many Requests" error
		//jw:note https://onlinecode.org/fixing-429-too-many-requests-in-laravel-11/
		RateLimiter::for('global', function (Request $request) {
			return Limit::perMinute(5000);
		});

		// global variables available in all blades
		$primary_color = config('settings.primary_color');
		$admin_color = config('settings.admin_color');
		$danger_color = config('settings.danger_color');
		$debug_color = config('settings.debug_color');
		View::share('buttonColorEnabled', "bg-$primary_color-500 hover:bg-$primary_color-700 text-white");
		View::share('buttonColorDisabled', 'bg-gray-400 text-white');
		View::share('buttonColorDelete', "bg-$danger_color-300 hover:bg-$danger_color-700 text-white");
		View::share('buttonStyle', 'font-bold mx-1 my-1 py-1 px-2 rounded');
		View::share('adminInfo', "bg-$admin_color-100 border border-$admin_color-500");

		// admin email recipients: all users with the 'admin' role.
		// Must be an array: Mail::to() treats a comma-separated string as one (invalid) address.
		$admin_emails = \App\Models\User::role('admin')->pluck('email')->filter()->values()->all();
		config(['mail.to.admins' => $admin_emails]);

		//$this->app->useStoragePath(config('app.app_storage_path')); //jw:note this could be used to put all files including cache on external disk in conjunctino with app.php

		//jw:note throw excption if attemptinng to fill and unfillable attribute (https://laravel.com/docs/11.x/eloquent#mass-assignment-json-columns) for local development (production should still ignore silently).
		Model::preventSilentlyDiscardingAttributes($this->app->isLocal());
		//jw:note 2025-10
		// For some reason, ubuntu-vm-2 (ecosystem.sonicom.eu) is not recognising this by
		// forwarded headers alone!. Here we can force it to use https
		$appUrl = config('app.url');
		$scheme = parse_url($appUrl, PHP_URL_SCHEME);
		if ($scheme === 'https') {
			URL::forceScheme('https');
		}
		//jw:note 2025-10
		// This may also be necessary to be on the safe side. Leaving here as documenation
		//URL::forceRootUrl(config('app.url'));

		// define who can access the log viewer
		LogViewer::auth(function (Request $request) {
			if (!config('log-viewer.allow_access')) {
				return false;
			}
			// Return true to allow access for both the main page AND its API endpoints
			return $request->user() && $request->user()->hasRole('admin');
		});
	}
}
