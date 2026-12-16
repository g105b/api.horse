<?php
namespace App\Test\SyntaxHighlighter;

use App\SyntaxHighlighter\JsonSyntaxHighlighter;
use GT\Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class JsonSyntaxHighlighterTest extends TestCase {
	#[DataProvider("jsonProvider")]
	public function testFormat_highlightedContent(string $json, string $expectedText):void {
		$sut = new JsonSyntaxHighlighter();
		$document = new HTMLDocument('<div class="syntax-highlight"></div>');
		$element = $document->querySelector(".syntax-highlight");

		$sut->format($element, $json);

		$wrapper = $element->querySelector(".syntax-highlighter-json");
		self::assertNotNull($wrapper);
		self::assertTrue($wrapper->hasAttribute("data-syntax-viewport"));
		self::assertStringContainsString($expectedText, $wrapper->textContent);
	}

	public static function jsonProvider():array {
		return [
			"string" => ['"hello"', '"hello"'],
			"number" => ["42", "42"],
			"null" => ["null", "null"],
			"list" => ["[1, 2]", "1"],
			"object" => ['{"name": "horse"}', '"horse"'],
		];
	}
}
