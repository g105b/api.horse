<?php
namespace App\Test\Request;

use App\Request\QueryEncodedKVP;
use App\Request\QueryStringEntity;
use PHPUnit\Framework\TestCase;

class QueryEncodedKVPTest extends TestCase {
	public function testToString_ignoresBlankKeys():void {
		$sut = new QueryEncodedKVP([
			new QueryStringEntity("query-1", "search", "Api Horse"),
			new QueryStringEntity("query-2", "", "ignored"),
		]);

		self::assertSame("search=Api+Horse", (string)$sut);
	}
}
