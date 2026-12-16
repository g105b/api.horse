<?php
namespace App\Test\Http;

use App\Http\BrowserRequest;
use App\Http\FetchException;
use App\Http\FetchHandler;
use App\Request\BodyEntityMultipart;
use App\Request\BodyEntityRaw;
use App\Request\RequestEntity;
use Gt\Http\Uri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BrowserRequestTest extends TestCase {
	#[DataProvider("destinationProvider")]
	public function testIsRequired_localAndPublicDestinations(string $url, bool $expected):void {
		$sut = new BrowserRequest();

		self::assertSame($expected, $sut->isRequired(new Uri($url)));
	}

	public static function destinationProvider():array {
		$local = ["localhost", "API.LOCALHOST.", "api.local", "intranet", "127.0.0.1",
			"127.99.5.2", "10.1.2.3", "172.16.0.1", "172.31.255.255", "192.168.0.1",
			"169.254.1.1", "100.64.0.1", "100.127.255.255", "0.0.0.0", "[::1]",
			"[::]", "[fd12::1]", "[fc00::1]", "[fe80::1]", "[::ffff:127.0.0.1]",
			"[::ffff:192.168.1.2]", "127.1", "2130706433", "0x7f000001", "0177.0.0.1"];
		$public = ["example.com", "localhost.example.com", "notlocalhost.com",
			"192.168.1.1.example.com", "8.8.8.8", "172.15.0.1", "172.32.0.1",
			"100.63.255.255", "100.128.0.1", "192.169.0.1", "[2606:4700:4700::1111]",
			"[::ffff:8.8.8.8]"];
		$result = [];
		foreach($local as $host) {
			$result[$host] = ["http://$host:8080/path", true];
		}

		foreach($public as $host) {
			$result[$host] = ["https://$host/path?target=localhost", false];
		}

		$result["non-http"] = ["ftp://localhost/file", false];
		return $result;
	}

	public function testPrepare_queryHeadersAndRawBody():void {
		$request = new RequestEntity("request-1");
		$request->endpoint = "http://localhost:8000/path?existing=yes";
		$request->method = "PATCH";
		$request->addQueryParameter("page", "2");
		$request->addHeader("Authorization", "Bearer test");
		$request->body = new BodyEntityRaw("body", "json");
		$request->body->content = '{"hello":"horse"}';

		$sut = new BrowserRequest();

		$payload = $sut->prepare($request);

		self::assertSame("http://localhost:8000/path?existing=yes&page=2", $payload["url"]);
		self::assertSame("PATCH", $payload["method"]);
		self::assertSame(["Authorization" => "Bearer test"], (array)$payload["headers"]);
		self::assertSame('{"hello":"horse"}', $payload["body"]);
		self::assertNull($payload["parameters"]);
	}

	public function testPrepare_multipartPreservesDuplicateFieldsAndDelegatesBoundary():void {
		$request = new RequestEntity("request-1");
		$request->endpoint = "http://localhost/";
		$request->method = "POST";
		$request->addHeader("Content-Type", "multipart/form-data");
		$request->body = new BodyEntityMultipart("body");
		$request->body->addBodyParameter("tag", "one");
		$request->body->addBodyParameter("tag", "two");

		$sut = new BrowserRequest();

		$payload = $sut->prepare($request);

		self::assertSame([["tag", "one"], ["tag", "two"]], $payload["parameters"]);
		self::assertSame([], (array)$payload["headers"]);
		self::assertNull($payload["body"]);
	}

	public function testPrepare_oversizedRequestBody():void {
		$request = new RequestEntity("request-1");
		$request->endpoint = "http://localhost/";
		$request->method = "POST";
		$request->body = new BodyEntityRaw("body", "text");
		$request->body->content = str_repeat("x", FetchHandler::MAX_REQUEST_BODY_BYTES + 1);

		$sut = new BrowserRequest();

		$this->expectException(FetchException::class);
		$this->expectExceptionMessage("Request body exceeds the maximum size");

		$sut->prepare($request);
	}
}
