<?php
namespace App\Http;

use App\Request\BodyEntityMultipart;
use App\Request\RequestEntity;
use Psr\Http\Message\UriInterface;

/** Prepares local requests without making a connection from the server. */
class BrowserRequest {
	// Keep the base64 upload below the usual PHP 8 MiB post_max_size.
	public const int MAX_RESPONSE_BODY_BYTES = 5 * 1_024 * 1_024;
	public function isRequired(UriInterface $uri):bool {
		$host = strtolower(rtrim(trim($uri->getHost(), '[]'), '.'));
		if(!in_array(strtolower($uri->getScheme()), ['http', 'https'], true)) {
			return false;
		}
		if($host === 'localhost' || str_ends_with($host, '.localhost')
			|| str_ends_with($host, '.local')) {
			return true;
		}
		$ip = inet_pton($host);
		if($ip !== false && strlen($ip) === 16) {
			if(substr($ip, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
				$host = inet_ntop(substr($ip, 12));
			}
			else {
				return $ip === inet_pton('::1') || $ip === inet_pton('::')
					|| (ord($ip[0]) & 0xfe) === 0xfc
					|| (ord($ip[0]) === 0xfe && (ord($ip[1]) & 0xc0) === 0x80);
			}
		}
		if(filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
			[$a, $b] = array_map('intval', explode('.', $host));
			return $a === 0 || $a === 10 || $a === 127
				|| ($a === 172 && $b >= 16 && $b <= 31)
				|| ($a === 192 && $b === 168)
				|| ($a === 169 && $b === 254)
				|| ($a === 100 && $b >= 64 && $b <= 127);
		}
		// Browser URL parsing accepts shortened, integer, octal and hexadecimal IPv4.
		// Send ambiguous numeric forms to the browser rather than resolving on the server.
		return $host !== '' && (!str_contains($host, '.') && !str_contains($host, ':')
			|| preg_match('/^(?:0x[0-9a-f]+|[0-9]+)(?:\.(?:0x[0-9a-f]+|[0-9]+))*$/i', $host));
	}

	/** @return array<string, mixed> */
	public function prepare(RequestEntity $request):array {
		$body = $request->getFetchableBody();
		if(strlen($body ?? '') > FetchHandler::MAX_REQUEST_BODY_BYTES) {
			throw new FetchException('Request body exceeds the maximum size.');
		}
		$headers = $request->getFetchableHeaders() ?? [];
		unset($headers['']);
		$parameters = null;
		if($request->body instanceof BodyEntityMultipart) {
			$parameters = [];
			foreach($request->body->parameters ?? [] as $parameter) {
				$parameters []= [$parameter->key, $parameter->value];
			}
			// Let the browser generate a matching multipart boundary.
			foreach(array_keys($headers) as $name) {
				if(strtolower($name) === 'content-type') {
					unset($headers[$name]);
				}
			}
			$body = null;
		}
		return [
			'url' => (string)$request->getFetchableUri(),
			'method' => $request->getMethod(),
			'headers' => (object)$headers,
			'body' => $body,
			'parameters' => $parameters,
			'maxBytes' => self::MAX_RESPONSE_BODY_BYTES,
		];
	}
}
