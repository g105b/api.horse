<?php
namespace App\Http;

use App\Response\ResponseEntity;

class BrowserResponse {
	public function decode(string $json):ResponseEntity {
		// Base64 grows by 4/3. Bound the envelope before decoding it.
		if(strlen($json) > BrowserRequest::MAX_RESPONSE_BODY_BYTES * 1.4
			+ FetchHandler::MAX_RESPONSE_HEADER_BYTES * 6) {
			throw new FetchException('Browser response exceeds the maximum size.');
		}

		$data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
		if(!is_array($data) || !is_int($data['status'] ?? null)
			|| $data['status'] < 200 || $data['status'] > 599
			|| !is_string($data['statusText'] ?? null)
			|| strlen($data['statusText']) > 1024
			|| !is_string($data['body'] ?? null)
			|| !is_array($data['headers'] ?? null)) {
			throw new FetchException('Invalid browser response.');
		}

		$body = base64_decode($data['body'], true);
		if($body === false || strlen($body) > BrowserRequest::MAX_RESPONSE_BODY_BYTES) {
			throw new FetchException('Invalid or oversized browser response body.');
		}

		$response = new ResponseEntity();
		$response->headers = [];
		$response->setStatus($data['status'], $data['statusText']);
		$headerBytes = 0;

		foreach($data['headers'] as $header) {
			if(!is_array($header) || count($header) !== 2
				|| !is_string($header[0] ?? null) || !is_string($header[1] ?? null)) {
				throw new FetchException('Invalid browser response header.');
			}
			$headerBytes += strlen($header[0]) + strlen($header[1]) + 4;

			if($headerBytes > FetchHandler::MAX_RESPONSE_HEADER_BYTES) {
				throw new FetchException('Browser response headers exceed the maximum size.');
			}

			$response->addHeader($header[0], $header[1]);
		}

		$response->setBody($body);

		foreach(['millisecondsWaiting', 'millisecondsReceiving'] as $timing) {
			$value = $data[$timing] ?? null;

			if(!is_numeric($value) || !is_finite((float)$value) || $value < 0 || $value > 3_600_000) {
				throw new FetchException('Invalid browser response timing.');
			}

			$response->$timing = (float)$value;
		}

		return $response;
	}
}
