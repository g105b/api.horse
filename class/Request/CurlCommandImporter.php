<?php
namespace App\Request;

use GT\Http\Uri;
use GT\Ulid\Ulid;
use InvalidArgumentException;

class CurlCommandImporter {
	private const array VALUE_OPTIONS = [
		"-X" => "method", "--request" => "method",
		"-H" => "header", "--header" => "header",
		"--url" => "url", "-d" => "data", "--data" => "data",
		"--data-raw" => "raw", "--data-binary" => "binary",
		"--data-urlencode" => "encoded", "-F" => "form", "--form" => "form",
		"--form-string" => "form-string", "-A" => "agent", "--user-agent" => "agent",
		"-e" => "referer", "--referer" => "referer", "-b" => "cookie", "--cookie" => "cookie",
		"-u" => "user", "--user" => "user",
	];
	private const array FLAGS = [
		"--location", "--compressed", "--silent", "--show-error", "--verbose",
		"--insecure", "--http1.1", "--http2", "--globoff",
	];

	public function parse(string $command, string $id):RequestEntity {
		if(strlen($command) > 1_048_576) {
			throw new InvalidArgumentException("The cURL command is too large to import.");
		}
		$tokens = (new CurlCommandTokenizer())->tokenize($command);
		if(array_shift($tokens) !== "curl") {
			throw new InvalidArgumentException("The command must start with curl.");
		}
		$request = new RequestEntity($id);
		$data = [];
		$method = null;
		$get = false;
		$positional = false;
		$tokenCount = count($tokens);
		for($index = 0; $index < $tokenCount; $index++) {
			$token = $tokens[$index];
			if($token === "--" && !$positional) {
				$positional = true;
				continue;
			}
			if($positional || !str_starts_with($token, "-")) {
				$this->setUrl($request, $token);
				continue;
			}
			if(in_array($token, self::FLAGS, true) || preg_match('/^-[LsSkv]+$/', $token)) {
				continue;
			}
			if(in_array($token, ["-I", "--head", "-G", "--get"], true)) {
				if($token === "-I" || $token === "--head") {
					$method = "HEAD";
				}
				else {
					$get = true;
				}
				continue;
			}
			[$option, $value] = $this->option($token, $tokens, $index);
			switch($option) {
			case "url":
				$this->setUrl($request, $value);
				break;
			case "method":
				if(!preg_match('/^[A-Za-z]+$/', $value)) {
					throw new InvalidArgumentException(
						"The HTTP method must contain letters only.",
					);
				}
				$method = strtoupper($value);
				break;
			case "header":
				$this->addHeader($request, $value);
				break;
			case "agent":
			case "referer":
			case "cookie":
				if($option === "cookie" && $value !== "" && !str_contains($value, "=")) {
					throw new InvalidArgumentException("Cookie files cannot be imported. Paste name=value pairs.");
				}
				$key = match($option) {
					"agent" => "User-Agent", "referer" => "Referer", default => "Cookie",
				};
				$this->addHeader($request, "$key: $value");
				break;
			case "user":
				if(!str_contains($value, ":")) {
					throw new InvalidArgumentException("Basic authentication must use username:password.");
				}
				if(str_contains($value, "{{")) {
					throw new InvalidArgumentException(
						"Import variable authentication using an Authorization header.",
					);
				}
				$request->addHeader("Authorization", "Basic " . base64_encode($value));
				break;
			default:
				$data []= [$option, $value];
			}
		}
		if(!$request->endpoint) {
			throw new InvalidArgumentException("The cURL command needs an HTTP or HTTPS URL.");
		}
		$this->setBody($request, $data, $get);
		$request->method = $method ?? ($get ? "GET" : ($request->body ? "POST" : "GET"));
		return $request;
	}

	/** @param array<string> $tokens
	 * @return array{string, string}
	 */
	private function option(string $token, array $tokens, int &$index):array {
		$value = null;
		$option = $token;
		if(str_starts_with($token, "--") && str_contains($token, "=")) {
			[$option, $value] = explode("=", $token, 2);
		}
		elseif(!str_starts_with($token, "--") && strlen($token) > 2) {
			$option = substr($token, 0, 2);
			$value = substr($token, 2);
		}
		if(!isset(self::VALUE_OPTIONS[$option])) {
			throw new InvalidArgumentException("Unsupported cURL option: $option");
		}
		$value ??= $tokens[++$index] ?? null;
		if($value === null) {
			throw new InvalidArgumentException("Missing value for cURL option: $option");
		}
		return [self::VALUE_OPTIONS[$option], $value];
	}

	private function setUrl(RequestEntity $request, string $url):void {
		if($request->endpoint !== null) {
			throw new InvalidArgumentException("Import one request URL at a time.");
		}
		if(!preg_match('~^https?://[^/\s]+~i', $url)) {
			throw new InvalidArgumentException("Only HTTP and HTTPS URLs can be imported.");
		}
		try {
			$uri = new Uri($url);
		}
		catch(\GT\Http\UriParseErrorException) {
			throw new InvalidArgumentException("The request URL is invalid.");
		}
		if(!$uri->getHost()) {
			throw new InvalidArgumentException("The URL needs a host.");
		}
		$this->addQuery($request, $uri->getQuery());
		$request->endpoint = preg_replace_callback(
			'/%7B%7B(.*?)%7D%7D/i',
			fn(array $match) => "{{" . rawurldecode($match[1]) . "}}",
			(string)$uri->withQuery("")->withFragment(""),
		);
	}

	private function addQuery(RequestEntity $request, string $query):void {
		$seen = [];
		foreach($request->queryStringParameters ?? [] as $parameter) {
			$seen[$parameter->key] = true;
		}
		foreach(explode("&", $query) as $part) {
			if($part === "") {
				continue;
			}
			[$key, $value] = array_pad(explode("=", $part, 2), 2, null);
			$key = urldecode($key);
			if(isset($seen[$key])) {
				throw new InvalidArgumentException("Repeated query names cannot be represented by the editor.");
			}
			$seen[$key] = true;
			$request->addQueryParameter($key, $value === null ? null : urldecode($value));
		}
	}

	private function addHeader(RequestEntity $request, string $header):void {
		if(!str_contains($header, ":") || strpbrk($header, "\r\n") !== false) {
			throw new InvalidArgumentException("Headers must use Name: value on a single line.");
		}
		[$key, $value] = explode(":", $header, 2);
		if(!preg_match('/^[!#$%&\x27*+.^_`|~0-9A-Za-z-]+$/', $key)) {
			throw new InvalidArgumentException("The header name is invalid.");
		}
		$request->addHeader($key, ltrim($value));
	}

	/** @param array<array{string, string}> $data */
	private function setBody(RequestEntity $request, array $data, bool $get):void {
		if(!$data) {
			return;
		}
		$form = in_array($data[0][0], ["form", "form-string"], true);
		$encoded = $data[0][0] === "encoded";
		if($form && $get) {
			throw new InvalidArgumentException("Multipart forms cannot be imported with --get.");
		}
		$body = match(true) {
			$form => new BodyEntityMultipart(new Ulid("body")),
			$encoded => new BodyEntityUrlEncoded(new Ulid("body")),
			default => new BodyEntityRaw(new Ulid("body"), "text"),
		};
		$raw = [];
		$seen = [];
		foreach($data as [$option, $value]) {
			if($form !== in_array($option, ["form", "form-string"], true)
			|| $encoded !== ($option === "encoded")) {
				throw new InvalidArgumentException(
					"These cURL body options cannot be combined in the editor.",
				);
			}
			if(in_array($option, ["data", "binary"], true) && str_starts_with($value, "@")) {
				throw new InvalidArgumentException(
					"File reads cannot be imported. Paste the data instead.",
				);
			}

			if($body instanceof BodyEntityForm) {
				if(!str_contains($value, "=")) {
					throw new InvalidArgumentException("Form parameters must use name=value.");
				}
				[$key, $parameter] = explode("=", $value, 2);
				if($encoded) {
					$key = urldecode($key);
					if(isset($seen[$key])) {
						throw new InvalidArgumentException("Repeated encoded form names are not supported.");
					}
					$seen[$key] = true;
				}
				if($encoded && $key === "") {
					throw new InvalidArgumentException("URL encoded parameters need a name before =.");
				}
				if($option === "form"
				&& (str_starts_with($parameter, "@") || str_starts_with($parameter, "<"))) {
					throw new InvalidArgumentException(
						"File uploads cannot be imported. Paste the data instead.",
					);
				}
				if($option === "form" && str_contains($parameter, ";")) {
					throw new InvalidArgumentException(
						"Use --form-string for literal multipart values with semicolons.",
					);
				}
				$body->addBodyParameter($key, $parameter);
			}
			else {
				$raw []= $value;
			}
		}
		if($get) {
			$this->addQuery($request, $body instanceof BodyEntityForm ? (string)$body : implode("&", $raw));
			return;
		}
		if($body instanceof BodyEntityRaw) {
			$body->content = implode("&", $raw);
			foreach($request->headers ?? [] as $header) {
				if(strtolower($header->key) === "content-type") {
					$body->derivedType = str_contains($header->value, "json") ? "json"
						: (str_contains($header->value, "xml") ? "xml" : "text");
				}
			}
		}
		$request->body = $body;
		if(!$this->hasContentType($request)) {
			$request->addHeader("Content-type",
				$form ? "multipart/form-data" : "application/x-www-form-urlencoded",
			);
			$request->inferredContentType = true;
		}
	}

	private function hasContentType(RequestEntity $request):bool {
		foreach($request->headers ?? [] as $header) {
			if(strtolower($header->key) === "content-type") {
				return true;
			}
		}
		return false;
	}
}
