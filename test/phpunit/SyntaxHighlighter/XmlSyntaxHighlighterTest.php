<?php
namespace App\Test\SyntaxHighlighter;

use App\SyntaxHighlighter\XmlSyntaxHighlighter;
use GT\Dom\HTMLDocument;
use PHPUnit\Framework\TestCase;

class XmlSyntaxHighlighterTest extends TestCase {
	public function testFormat_preservesEachMarkupNodeType():void {
		$sut = new XmlSyntaxHighlighter();
		$document = new HTMLDocument('<div class="syntax-highlight"></div>');
		$element = $document->querySelector(".syntax-highlight");
		$xml = "<!DOCTYPE root><?horse test?><root><!--comment-->"
			. "<child>text</child><![CDATA[<raw>]]></root>";

		$sut->format($element, $xml);

		$wrapper = $element->querySelector(".syntax-highlighter-xml");
		self::assertNotNull($wrapper);
		self::assertTrue($wrapper->hasAttribute("data-syntax-viewport"));
		foreach([
			"<!DOCTYPE root>",
			"<?horse test?>",
			"<!--comment-->",
			"<child>text</child>",
			"<![CDATA[<raw>]]>",
		] as $expectedText) {
			self::assertStringContainsString($expectedText, $wrapper->textContent);
		}
	}
}
