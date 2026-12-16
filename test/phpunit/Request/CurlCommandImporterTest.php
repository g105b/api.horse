<?php
namespace App\Test\Request;

use App\Request\BodyEntityMultipart;
use App\Request\BodyEntityRaw;
use App\Request\BodyEntityUrlEncoded;
use App\Request\CurlCommandImporter;
use App\Request\RequestEntity;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CurlCommandImporterTest extends TestCase {
	public function testBrowserCommandReconstructsAnEditableRequest():void {
		$command = <<<'CURL'
			curl 'https://example.com:8443/api?q=two%20words&empty=#ignored' \
			  -X PATCH -H 'Content-Type: application/json' \
			  -H 'Authorization: Bearer token:with:colons' \
			  --data-raw '{"name":"Horse","literal":"$(not-executed)"}' --compressed
			CURL;
		$request = (new CurlCommandImporter())->parse($command, "existing-id");
		self::assertSame("existing-id", $request->id);
		self::assertSame("PATCH", $request->method);
		self::assertSame("https://example.com:8443/api", $request->endpoint);
		self::assertSame("two words", $request->queryStringParameters[0]->value);
		self::assertSame("", $request->queryStringParameters[1]->value);
		self::assertSame("Bearer token:with:colons", $request->getFetchableHeaders()["Authorization"]);
		self::assertInstanceOf(BodyEntityRaw::class, $request->body);
		self::assertSame("json", $request->body->derivedType);
		self::assertSame('{"name":"Horse","literal":"$(not-executed)"}', $request->getFetchableBody());
		self::assertFalse($request->inferredContentType);
	}

	public function testVariablesBecomeSecretReferencesRatherThanServerEnvironmentValues():void {
		$request = (new CurlCommandImporter())->parse(<<<'CURL'
			curl --url "https://example.com/${PATH}" -H "Authorization: Bearer $HOME" --data-raw 'prefix '"${TOKEN}"' suffix'
			CURL, "id");
		self::assertSame("https://example.com/{{PATH}}", $request->endpoint);
		self::assertSame("Bearer {{HOME}}", $request->headers[0]->value);
		self::assertSame("prefix {{TOKEN}} suffix", $request->getFetchableBody());
	}

	public function testAnsiQuotedBrowserPayloadIsDecodedWithoutExecutingIt():void {
		$request = (new CurlCommandImporter())->parse(<<<'CURL'
			curl https://example.com --data-raw $'it\'s a horse\nline\t\x41\101 $(id) `id`'
			CURL, "id");
		self::assertSame("it's a horse\nline\tAA \$(id) `id`", $request->getFetchableBody());
	}

	#[DataProvider("methods")]
	public function testMethodInference(string $options, string $method, ?string $body):void {
		$request = (new CurlCommandImporter())->parse("curl https://example.com $options", "id");
		self::assertSame($method, $request->method);
		self::assertSame($body, $request->getFetchableBody());
	}

	public static function methods():array {
		return [
			["", "GET", null], ["-I", "HEAD", null], ["--head", "HEAD", null],
			["-XDELETE", "DELETE", null], ["--request=put --data-raw ''", "PUT", ""],
			["-d 'a=1' -d 'b=2'", "POST", "a=1&b=2"],
			["--data-binary 'literal text'", "POST", "literal text"],
			["--data-raw '@not-a-file'", "POST", "@not-a-file"],
		];
	}

	public function testGetMovesDataIntoDecodedQueryParameters():void {
		$request = (new CurlCommandImporter())->parse(
			"curl -G 'https://example.com?original=yes' --data-urlencode 'q=a & b+'", "id",
		);
		self::assertSame("GET", $request->method);
		self::assertNull($request->body);
		self::assertSame("original", $request->queryStringParameters[0]->key);
		self::assertSame("q", $request->queryStringParameters[1]->key);
		self::assertSame("a & b+", $request->queryStringParameters[1]->value);
	}

	public function testMultipartAndEncodedFormsAreEditable():void {
		foreach(["--form-string" => BodyEntityMultipart::class, "--data-urlencode" => BodyEntityUrlEncoded::class] as $option => $class) {
			$request = (new CurlCommandImporter())->parse(
				"curl https://example.com $option 'name=@literal;value' $option 'empty='", "id",
			);
			self::assertInstanceOf($class, $request->body);
			self::assertSame("POST", $request->method);
			self::assertSame("name", $request->body->parameters[0]->key);
			self::assertSame("@literal;value", $request->body->parameters[0]->value);
			self::assertSame("", $request->body->parameters[1]->value);
			self::assertTrue($request->inferredContentType);
		}
	}

	public function testEncodedFormNamesAreNotEncodedTwice():void {
		$request = (new CurlCommandImporter())->parse(
			"curl https://example.com --data-urlencode 'field%20name=two words'", "id",
		);
		self::assertSame("field name", $request->body->parameters[0]->key);
		self::assertSame("field+name=two+words", $request->getFetchableBody());
	}

	public function testQuotedEscapesLineContinuationsAndLiteralNewlinesArePreserved():void {
		$request = (new CurlCommandImporter())->parse("curl \\\r\nhttps://example.com -d 'it'\\''s\nnew line'", "id");
		self::assertSame("it's\nnew line", $request->getFetchableBody());
	}

	public function testHeaderShortcutsAndAttachedOptionValues():void {
		$request = (new CurlCommandImporter())->parse(
			"curl -sSL --url=https://example.com -H'Accept: application/json' -A horse -e https://ref.example -b 'session=a' -u alice:secret", "id",
		);
		self::assertSame([
			"Accept" => "application/json", "User-Agent" => "horse", "Referer" => "https://ref.example",
			"Cookie" => "session=a", "Authorization" => "Basic " . base64_encode("alice:secret"),
		], $request->getFetchableHeaders());
	}

	public function testExportImportRoundTripPreservesRequestData():void {
		$request = new RequestEntity("id");
		$request->method = "PUT";
		$request->endpoint = "https://example.com/api/{{VERSION}}";
		$request->addQueryParameter("token", "{{TOKEN}}");
		$request->addHeader("Authorization", "Bearer {{KEY}}");
		$request->body = new BodyEntityRaw("body", "json");
		$request->body->content = '{"text":"it\'s a horse","secret":"{{PASSWORD}}"}';
		$request->addHeader("Content-Type", "application/json");
		$imported = (new CurlCommandImporter())->parse($request->getCurlCommand(), "new-id");
		self::assertSame($request->method, $imported->method);
		self::assertSame($request->endpoint, $imported->endpoint);
		self::assertSame($request->getFetchableHeaders(), $imported->getFetchableHeaders());
		self::assertSame($request->getFetchableBody(), $imported->getFetchableBody());
		self::assertSame($request->getRawMessage(), $imported->getRawMessage());
	}

	public function testOversizedCommandsAreRejectedBeforeParsing():void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("too large");
		(new CurlCommandImporter())->parse("curl " . str_repeat("x", 1_048_576), "id");
	}

	#[DataProvider("invalidCommands")]
	public function testInvalidUnsafeOrUnsupportedCommandsAreRejected(string $command):void {
		$this->expectException(InvalidArgumentException::class);
		(new CurlCommandImporter())->parse($command, "id");
	}

	public static function invalidCommands():array {
		return array_map(fn(string $command) => [$command], [
			"", "wget https://example.com", "curl", "curl --request", "curl --unknown https://example.com",
			"curl https://example.com https://second.example", "curl file:///etc/passwd",
			"curl ftp://example.com", "curl 'https://example.com", "curl https://example.com \\",
			"curl https://example.com; echo injected", "curl https://example.com | sh",
			"curl https://example.com > /tmp/output", "curl https://example.com & echo injected",
			'curl "https://example.com/$(id)"', 'curl "https://example.com/`id`"',
			'curl "https://example.com/${TOKEN:-$(id)}"', "curl https://example.com -d @/etc/passwd",
			"curl https://example.com --data-binary @-", "curl https://example.com -F 'file=@/etc/passwd'",
			"curl https://example.com -F 'file=</etc/passwd'", "curl https://example.com --data-urlencode 'name@/etc/passwd'",
			"curl https://example.com -d x -F a=b", "curl https://example.com -G -F a=b",
			"curl https://example.com -H 'No colon'", "curl https://example.com -H 'Bad Name: value'",
			"curl https://example.com -H 'Name: value\r\nInjected: yes'",
			'curl https://example.com -d $\'null\\000byte\'',
			"curl 'https://example.com?q=one&q=two'",
			"curl https://example.com --data-urlencode a=1 --data-urlencode a=2",
			"curl https://example.com --config /etc/passwd", "curl https://example.com --output /tmp/output",
			"curl https://example.com --next https://example.com", "curl https://example.com -b /etc/passwd",
			"curl https://example.com -u username", "curl https://example.com --data-urlencode '=no-name'",
			"curl https://example.com -X 'GET injected'", "curl https://example.com\0",
			"curl https://example.com -A 'horse\r\nInjected: yes'", "curl 'http://example.com:99999/'",
		]);
	}
}
