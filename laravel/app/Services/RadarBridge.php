<?php

namespace App\Services;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http; // guzzle

/*
	Do API call *and* do model database stuff
 */
class RadarBridge
{
	var $access_token; // the access token for accessing RADAR
	var $refresh_token; // the refresh token for accessing RADAR
	var $workspace; // the SONICOM workspace
	var $apiurl; // the URL for the RADAR API

		// Information for calling function other than return code
		// Possibly set in inheriting class
	var $message; // a message about success or failure
	var $details; // details about error
	var $status;  // the last response status code

	/*
	 * Optional token sharing (used by long-running jobs such as DatabaseEmptyRadar, which create
	 * thousands of bridge objects): normally, every bridge object requests its own token. With
	 * shareToken(true), the token is requested once and reused by all following bridge objects
	 * until shareToken(false) or forgetSharedToken() (e.g. after a 401) is called.
	 * Queue workers are long-running processes, so always switch it off again (finally).
	 */
	private static bool $shareToken = false;
	private static ?array $sharedToken = null;

	public static function shareToken(bool $share): void
	{
		self::$shareToken = $share;
		self::$sharedToken = null;
	}

	public static function forgetSharedToken(): void
	{
		self::$sharedToken = null;
	}

	public function __construct()
	{

		$this->workspace = config('services.radar.workspace');
		$this->apiurl = config('services.radar.baseurl').'/radar/api';

		if(self::$shareToken && self::$sharedToken !== null) {
			$this->access_token = self::$sharedToken['access_token'];
			$this->refresh_token = self::$sharedToken['refresh_token'];
			return;
		}

		// Store RADAR credentials in the .env file
		$response = Http::post($this->apiurl."/tokens", [
				'clientId'        => config('services.radar.clientid'),
				'clientSecret'    => config('services.radar.clientsecret'),
				'userName'        => config('services.radar.username'),
				'userPassword'    => config('services.radar.userpassword'),
				'redirectUrl'     => config('services.radar.redirecturl'),
		]);
		$this->status = $response->status();

		$response->throw(); // Throw an exception if a client or server error occurred...
		$body = json_decode($response->body(),true); //jw:todo do we need this 'preg_replace('/[\x00-\x1F\x80-\xFF]/', '', $body)); function?
		$this->access_token = $body['access_token'];
		$this->refresh_token = $body['refresh_token'];
		if(self::$shareToken) {
			self::$sharedToken = ['access_token' => $this->access_token, 'refresh_token' => $this->refresh_token];
		}
	}

	/*
	 * Make a GET request to the RADAR API with the specified endpoint and
	 * return the response body.
	 */
	public function get(string $endpoint)
	{
		$url = $this->apiurl.$endpoint;
		$response = Http::withToken($this->access_token)->get("$url");
		$this->status = $response->status();
		$this->logFailedResponse('GET', $endpoint, $response);
		$response->throw(); // Throw an exception if a client or server error occurred...
		return $this->ensureUTF8($response);
	}

	/*
	 * Make a PUT request to the RADAR API with the specified endpoint and
	 * return the response body.
	 */
	public function put(string $endpoint, array $json)
	{
		$url = $this->apiurl.$endpoint;
		$response = Http::withToken($this->access_token)->put("$url", $json);
		$this->status = $response->status();
		$this->logFailedResponse('PUT', $endpoint, $response);
		$response->throw();
		return $this->ensureUTF8($response);
	}

	/*
	 * Make a POST request to the RADAR API with the specified endpoint and
	 * return the response body.
	 */
	public function post(string $endpoint, array $json = null)
	{
		$url = $this->apiurl.$endpoint;
		$response = Http::withToken($this->access_token)->post($url, $json);
		$this->status = $response->status();
		$this->logFailedResponse('POST', $endpoint, $response);
		$response->throw(); // Throw an exception if a client or server error occurred...
    return $this->ensureUTF8($response);
	}

	/*
	 * Make a POST request to the RADAR API with the specified endpoint including a file
	 * and return the response body.
	 */
	public function postFile(string $endpoint, $path, $name, $mimetype = null)
	{
		if(strncmp($endpoint,'http',4)==0)
			$url = $endpoint; // absolute endpoint, e.g. file upload
		else
			$url = $this->apiurl.$endpoint;
		// Stream the file instead of reading it into memory (files may be several GB)
		$stream = fopen($path, 'r');
		if($stream === false)
			throw new \RuntimeException("Cannot open file for upload: $path");
		try
		{
			$response = Http::withToken($this->access_token)
				->timeout(3600) // large files may take long (default timeout is 30 s)
				->attach('file', $stream, $name, ['Content-Type' => $mimetype])
				->post($url);
		}
		finally
		{
			if(is_resource($stream))
				fclose($stream);
		}
		$this->status = $response->status();
		$this->logFailedResponse('POST (file)', $endpoint, $response);
		$response->throw(); // Throw an exception if a client or server error occurred...
    return $this->ensureUTF8($response);
	}

	/*
	 * Make a DELETE request
	 */
	public function httpdelete(string $endpoint)
	{
		$url = $this->apiurl.$endpoint;
		$response = Http::withToken($this->access_token)
			->delete($url);
		$this->status = $response->status();
		$this->logFailedResponse('DELETE', $endpoint, $response);
		$response->throw(); // Throw an exception if a client or server error occurred...
		return $this->ensureUTF8($response);
	}

	/*
	 * Return a short, readable description of a failed RADAR response (4xx/5xx), for users.
	 *  - JSON from RADAR: its 'exception'/'message'/'error'
	 *  - HTML (e.g. a web server error page): the text without tags, shortened
	 * A 403 with an HTML page means that the request was blocked by the web server in front
	 * of RADAR (e.g. a firewall rule), not by RADAR itself - most likely because of the content.
	 */
	public static function describeFailedResponse(?\Illuminate\Http\Client\Response $response) : string
	{
		if ($response === null)
			return 'No response from the RADAR server.';
		$status = $response->status();
		$body = $response->body();
		$json = json_decode($body, true);
		if (is_array($json))
		{
			$msg = $json['exception'] ?? $json['message'] ?? $json['error'] ?? null;
			if ($msg !== null && !is_string($msg))
				$msg = json_encode($msg);
			return "HTTP $status: " . ($msg ?: $response->reason());
		}
		$text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($body))));
		$msg = "HTTP $status: " . ($text !== '' ? mb_strimwidth($text, 0, 300, '...') : $response->reason());
		if ($status == 403 && str_contains(strtolower($response->header('Content-Type')), 'text/html'))
			$msg .= ' -- The request was blocked by the web server in front of RADAR, not by RADAR itself, '
				. 'probably because of the content of the metadata (e.g., title, creators, related identifiers, license text). '
				. 'Please contact the administrators of the SONICOM Ecosystem.';
		return $msg;
	}

	////////////////////////////////////////////////////////////////////////////////
	// Protected
	////////////////////////////////////////////////////////////////////////////////

	protected function reset()
	{
		$this->message = '';
		$this->details = '';
		$this->status = '';
	}

	protected function getJsonValue(string $key, response $response) : string
	{
		$array = json_decode($response->content(), true); // 'true' == associative array
		$lastErrorMsg = json_last_error_msg();
		if(is_array($array) && array_key_exists($key, $array))
		{
			return $array[$key];
		}
		return "ERROR retrieving the key $key from the response: $lastErrorMsg";
	}

	protected function getNestedJsonValue(string $keyPath, response $response): ?string
	{
		// Decode the JSON string as an associative array
		$data = json_decode($response->content(), true);

		// Check for JSON decoding errors
		if (json_last_error() !== JSON_ERROR_NONE) {
			return null; // Invalid JSON
		}

		// Split the key path by dots
		$keys = explode('.', $keyPath);
		$current = $data;

		// Traverse the nested keys
		foreach ($keys as $key) {
			if (is_array($current) && array_key_exists($key, $current)) {
				$current = $current[$key];
			} else {
				return null; // Key path not found
			}
		}

		// Return the final value
		return $current;
	}

	////////////////////////////////////////////////////////////////////////////////
	// Private
	////////////////////////////////////////////////////////////////////////////////

	/*
	 * Ensure that encoding is UTF-8. Reencode if necessary (RADAR has been returning
	 * ISO-8859-1, even if requesting UTF-8
	 */
	/*
	 * Log the complete body of a failed RADAR response (4xx/5xx). The exception
	 * thrown afterwards by $response->throw() truncates the body to ~120
	 * characters, which hides e.g. RADAR's metadata validation messages.
	 */
	protected function logFailedResponse(string $method, string $endpoint, \Illuminate\Http\Client\Response $response) : void
	{
		if (!$response->failed())
			return;
		app('log')->error('RADAR request failed', [
			'feature' => 'radar',
			'method' => $method,
			'endpoint' => $endpoint,
			'target_url' => config('services.radar.baseurl'),
			'status' => $response->status(),
			'body' => $response->body(),
		]);
	}

	private function ensureUTF8(\Illuminate\Http\Client\Response $response)
	{
		$contentType = $response->getHeader('Content-Type'); // e.g., "text/html; charset=ISO-8859-1"
		$charset = null;
		if (is_array($contentType) && count($contentType) && preg_match('/charset=([a-zA-Z0-9\-]+)/i', $contentType[0], $matches)) {
			    $charset = $matches[1];
		}
		if($charset != null)
		{
			$content = $response->body(); // Get raw body
			$utf8Content = mb_convert_encoding($content, 'UTF-8', $charset); // Convert encoding

			return response($utf8Content, $response->getStatusCode())
					->withHeaders($response->headers())
					->header('Content-Type', 'application/json; charset=UTF-8');
		}
		return response($response->body(), $response->getStatusCode())->withHeaders($response->headers());
    }

}	

