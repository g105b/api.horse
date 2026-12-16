<?php
namespace App\Test\Http;

use App\Http\BrowserResponse;
use App\Http\BrowserRequest;
use App\Http\FetchException;
use App\Http\FetchHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BrowserResponseTest extends TestCase {
	private static function payload():array {
		return ["status" => 404, "statusText" => "Not Found",
			"headers" => [["content-type", "image/png"]],
			"body" => base64_encode("\x89PNG\x00\xff"),
			"millisecondsWaiting" => 12.5, "millisecondsReceiving" => 3.25];
	}

	public function testDecode_binaryBodyHttpErrorAndTimings():void {
		$sut = new BrowserResponse();

		$response = $sut->decode(json_encode(self::payload()));

		self::assertSame(404, $response->status);
		self::assertSame("\x89PNG\x00\xff", $response->getBody());
		self::assertSame(6, $response->bytes);
		self::assertSame("image/png", $response->getContentType());
		self::assertSame(15.75, $response->getMillisecondsTotal());
	}

	#[DataProvider("invalidPayloadProvider")]
	public function testDecode_invalidClientResponse(array $payload):void {
		$sut = new BrowserResponse();

		$this->expectException(FetchException::class);

		$sut->decode(json_encode($payload));
	}

	public static function invalidPayloadProvider():array {
		$result = [];
		$invalidValues = [
			"status" => 0,
			"body" => "not base64!",
			"headers" => [["bad"]],
			"millisecondsWaiting" => -1,
			"millisecondsReceiving" => "invalid",
		];

		foreach($invalidValues as $key => $value) {
			$payload = self::payload();
			$payload[$key] = $value;
			$result[$key] = [$payload];
		}

		foreach(array_keys(self::payload()) as $key) {
			$payload = self::payload();
			unset($payload[$key]);
			$result["missing $key"] = [$payload];
		}

		$payload = self::payload();
		$payload["body"] = base64_encode(str_repeat("x", BrowserRequest::MAX_RESPONSE_BODY_BYTES + 1));
		$result["oversized body"] = [$payload];

		$payload = self::payload();
		$payload["headers"] = [["X-Large", str_repeat("x", FetchHandler::MAX_RESPONSE_HEADER_BYTES)]];
		$result["oversized headers"] = [$payload];

		return $result;
	}
}
