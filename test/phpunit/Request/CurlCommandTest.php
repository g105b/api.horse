<?php
namespace App\Test\Request;

use App\Request\BodyEntityMultipart;
use App\Request\BodyEntityRaw;
use App\Request\BodyEntityUrlEncoded;
use App\Request\RequestEntity;
use PHPUnit\Framework\TestCase;

class CurlCommandTest extends TestCase {
	public function testIncomplete():void {
		self::assertSame("INCOMPLETE", (new RequestEntity("old"))->getCurlCommand());
	}

	public function testShellQuotingAndSecrets():void {
		$request = new RequestEntity("request");
		$request->method = "post";
		$request->endpoint = "https://example.com/{{HOST}}";
		$request->addQueryParameter("token", "{{TOKEN}}");
		$request->addHeader("Authorization", "Bearer {{API_KEY}}");
		$request->body = new BodyEntityRaw("body", "text");
		$request->body->content = "it's \$(touch /tmp/should-not-run) `whoami` {{PASSWORD}}";
		$command = $request->getCurlCommand();
		self::assertStringContainsString("curl --location", $command);
		self::assertStringContainsString("--request 'POST'", $command);
		self::assertStringContainsString('"${HOST}"', $command);
		self::assertStringContainsString('"${TOKEN}"', $command);
		self::assertStringContainsString('"${API_KEY}"', $command);
		self::assertStringContainsString('"${PASSWORD}"', $command);
		self::assertStringContainsString("it'\\''s", $command);
		self::assertStringNotContainsString("{{", $command);
		self::assertSame(substr_count($command, "\n") + 1, $request->getCurlCommandLines());
	}

	public function testFormBodies():void {
		$request = new RequestEntity("request");
		$request->method = "POST";
		$request->endpoint = "https://example.com";
		foreach([BodyEntityMultipart::class => "--form-string", BodyEntityUrlEncoded::class => "--data-urlencode"] as $class => $option) {
			$request->body = new $class("body");
			$request->body->addBodyParameter("name", "@literal {{SECRET}}");
			self::assertStringContainsString($option . " 'name=@literal '", $request->getCurlCommand());
		}
	}

	public function testOldSerializedRequestNeedsNoMigration():void {
		$request = unserialize('O:25:"App\\Request\\RequestEntity":3:{s:2:"id";s:3:"old";s:6:"method";s:3:"GET";s:8:"endpoint";s:19:"https://example.com";}');
		$before = serialize($request);
		self::assertSame(["--location", "--request", "GET", "--url", "https://example.com"], $this->arguments($request));
		self::assertSame($before, serialize($request), "Rendering must not mutate saved data");
		$request->method = "DELETE";
		$request->addHeader("X-New", "added after upgrade");
		$request = unserialize(serialize($request));
		self::assertSame([
			"--location", "--request", "DELETE", "--url", "https://example.com",
			"--header", "X-New: added after upgrade",
		], $this->arguments($request));
	}

	/** Execute Bash with a fake curl that reports its argv without making requests. */
	private function arguments(RequestEntity $request, array $variables = []):array {
		$script = "curl() { printf '%s\\0' \"$@\"; }\n" . $request->getCurlCommand();
		$process = proc_open(["/bin/bash", "--noprofile", "--norc", "-c", $script],
			[["pipe", "r"], ["pipe", "w"], ["pipe", "w"]], $pipes, env_vars: $variables);
		self::assertIsResource($process);
		fclose($pipes[0]);
		$output = stream_get_contents($pipes[1]);
		$error = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		self::assertSame(0, proc_close($process), $error);
		self::assertSame("", $error);
		return explode("\0", substr($output, 0, -1));
	}

	public function testBashPreservesLiteralPayloadsAndDoesNotExecuteThem():void {
		$request = new RequestEntity("request");
		$request->method = "PATCH";
		$request->endpoint = "https://example.com:8443/path?existing=yes#fragment";
		$request->addQueryParameter("q", "space & plus+ 'quote'");
		$payload = "@/etc/passwd\n' \" \\ \$(printf INJECTED) `printf INJECTED` $" . "HOME ; echo bad\n";
		$request->addHeader("X-Literal", $payload);
		$request->addHeader("", "ignored");
		$request->body = new BodyEntityRaw("body", "text");
		$request->body->content = $payload;
		self::assertSame([
			"--location", "--request", "PATCH", "--url", (string)$request->getFetchableUri(),
			"--header", "X-Literal: $payload", "--data-raw", $payload,
		], $this->arguments($request));
	}

	public function testSecretExpansionIsOneArgumentAndNeverReevaluatedByBash():void {
		$request = new RequestEntity("request");
		$request->method = "POST";
		$request->endpoint = "https://example.com/{{host}}";
		$request->addHeader("Authorization", "Bearer {{api_key}}/{{MISSING}}");
		$request->body = new BodyEntityRaw("body", "json");
		$request->body->content = '{"password":"{{PASSWORD}}"}';
		$secret = "a b'\"; \$(printf INJECTED) `printf INJECTED` &";
		self::assertSame([
			"--location", "--request", "POST", "--url", "https://example.com/service",
			"--header", "Authorization: Bearer $secret/", "--data-raw", '{"password":"' . $secret . '"}',
		], $this->arguments($request, ["HOST" => "service", "API_KEY" => $secret, "PASSWORD" => $secret]));
		self::assertStringNotContainsString($secret, $request->getCurlCommand());
	}

	public function testFormArgumentsPreserveDuplicatesEmptyValuesAndLiteralFilePrefixes():void {
		foreach([BodyEntityMultipart::class => "--form-string", BodyEntityUrlEncoded::class => "--data-urlencode"] as $class => $option) {
			$request = new RequestEntity("request");
			$request->method = "POST";
			$request->endpoint = "https://example.com";
			$request->body = new $class("body");
			$request->body->addBodyParameter("item", "@file;type=text/plain");
			$request->body->addBodyParameter("item", "{{VALUE}}");
			$request->body->addBodyParameter("empty", "");
			self::assertSame([
				"--location", "--request", "POST", "--url", "https://example.com",
				$option, "item=@file;type=text/plain", $option, "item=a & b+", $option, "empty=",
			], $this->arguments($request, ["VALUE" => "a & b+"]));
		}
	}

	public function testEmptyRawBodyIsSentButAbsentBodyAddsNoDataOption():void {
		$request = new RequestEntity("request");
		$request->method = "GET";
		$request->endpoint = "https://example.com";
		$expected = ["--location", "--request", "GET", "--url", "https://example.com"];
		self::assertSame($expected, $this->arguments($request));
		$request->body = new BodyEntityRaw("body", "text");
		self::assertSame([...$expected, "--data-raw", ""], $this->arguments($request));
	}

	public function testPercentEncodedBracesInBodyAndHeaderRemainLiteral():void {
		$request = new RequestEntity("request");
		$request->method = "POST";
		$request->endpoint = "https://example.com";
		$request->addHeader("X-Encoded", "%7B%7BTOKEN%7D%7D");
		$request->body = new BodyEntityRaw("body", "text");
		$request->body->content = "%7B%7BTOKEN%7D%7D";
		self::assertSame([
			"--location", "--request", "POST", "--url", "https://example.com",
			"--header", "X-Encoded: %7B%7BTOKEN%7D%7D", "--data-raw", "%7B%7BTOKEN%7D%7D",
		], $this->arguments($request, ["TOKEN" => "must-not-expand"]));
	}

	public function testUnusualAndMalformedPlaceholderNamesCannotInjectShellSyntax():void {
		$request = new RequestEntity("request");
		$request->method = "POST";
		$request->endpoint = "https://example.com";
		$request->body = new BodyEntityRaw("body", "text");
		$request->body->content = '{{123}} {{}} {{a-b}} {{x;$(printf BAD)}} {{unfinished';
		self::assertSame([
			"--location", "--request", "POST", "--url", "https://example.com", "--data-raw",
			"number empty hyphen  {{unfinished",
		], $this->arguments($request, ["SECRET_123" => "number", "SECRET_" => "empty", "A_B" => "hyphen"]));
	}

	public function testPartiallyConfiguredRequestsRemainIncomplete():void {
		$request = new RequestEntity("request");
		$request->endpoint = "https://example.com";
		self::assertSame("INCOMPLETE", $request->getCurlCommand());
		$request->endpoint = null;
		$request->method = "GET";
		self::assertSame("INCOMPLETE", $request->getCurlCommand());
	}

}
