<?php
namespace App\Test\Integration\Page;

use App\Http\FetchException;
use App\Http\FetchHandler;
use App\Http\RateLimiter;
use App\Request\PrivateRequestRepository;
use App\Request\RequestEntity;
use App\Request\SecretRepository;
use App\Response\ResponseRepository;
use Gt\DomTemplate\Binder;
use Gt\Http\Response;
use Gt\Http\ServerInfo;
use Gt\Http\Uri;
use Gt\Input\Input;
use Gt\Session\Session;
use PHPUnit\Framework\TestCase;

/** Retained handler checks; new page/component flows belong in Behat. */
class RequestEditorTest extends TestCase {
	public static function setUpBeforeClass():void {
		require_once __DIR__ . "/../../../page/_component/request-editor.php";
	}

	public function testSend_localRequestHandoff():void {
		$sut = \do_send(...);
		$request = new RequestEntity("request-local");
		$request->method = "GET";
		$request->endpoint = "http://api.localhost:8080/test";
		$fetch = self::createMock(FetchHandler::class);
		$fetch->expects(self::never())->method("fetchResponse");
		$limiter = self::createMock(RateLimiter::class);
		$limiter->expects(self::never())->method("limit");
		$history = self::createMock(ResponseRepository::class);
		$history->expects(self::never())->method("deleteAll");
		$secrets = self::createStub(SecretRepository::class);
		$secrets->method("getAll")->willReturn([]);
		$binder = self::createMock(Binder::class);
		$binder->expects(self::once())->method("bindKeyValue")->with("browserRequest",
			self::callback(function(string $json):bool {
				$payload = json_decode($json, true);
				return $payload["url"] === "http://api.localhost:8080/test"
					&& strlen($payload["token"]) === 64;
			}));
		$session = self::createMock(Session::class);
		$session->expects(self::once())->method("set")->with("browserRequest:request-local",
			self::callback(fn(array $pending) => $pending["expires"] > time()));
		$sut(self::createStub(PrivateRequestRepository::class), $history, $secrets,
			$request, $fetch, $limiter, new Response(), self::createStub(ServerInfo::class),
			new Uri("https://api.horse/request/example"), $binder, $session);
	}

	public function testStoreBrowserResponse_oneTimeSessionToken():void {
		$sut = \do_store_browser_response(...);
		$request = new RequestEntity("request-local");
		$session = self::createMock(Session::class);
		$session->expects(self::once())->method("get")->with("browserRequest:request-local")
			->willReturn(["token" => "test-token", "expires" => time() + 300]);
		$session->expects(self::once())->method("remove")->with("browserRequest:request-local");
		$input = self::createStub(Input::class);
		$input->method("getString")->willReturnMap([
			["browser-token", "test-token"],
			["browser-response", json_encode(["status" => 200, "statusText" => "OK",
				"headers" => [], "body" => base64_encode("local response"),
				"millisecondsWaiting" => 5, "millisecondsReceiving" => 2])],
		]);
		$history = self::createMock(ResponseRepository::class);
		$history->expects(self::once())->method("deleteAll")->with($request);
		$history->expects(self::once())->method("storeResponse")->with($request,
			self::callback(fn($response) => $response->getBody() === "local response"));
		$response = new Response();
		$sut(self::createStub(PrivateRequestRepository::class),
			$request, $history, $input, $session, $response, new Uri("https://api.horse/request/example"));
		self::assertSame(303, $response->getStatusCode());
		self::assertStringContainsString("browser-saved=1", $response->getHeaderLine("Location"));
	}

	public function testStoreBrowserResponse_missingOrConsumedToken():void {
		$sut = \do_store_browser_response(...);
		$session = self::createStub(Session::class);
		$session->method("get")->willReturn(null);
		$history = self::createMock(ResponseRepository::class);
		$history->expects(self::never())->method("deleteAll");

		$this->expectException(FetchException::class);

		$sut(self::createStub(PrivateRequestRepository::class),
			new RequestEntity("request-local"), $history, self::createStub(Input::class),
			$session, new Response(), new Uri("https://api.horse/request/example"));
	}
}
