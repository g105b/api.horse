<?php
namespace App\Test\Request;

use App\Request\BodyEntityUrlEncoded;
use App\Request\BodyParameterEntity;
use PHPUnit\Framework\TestCase;

class BodyEntityUrlEncodedTest extends TestCase {
	public function testToString_serialisesParameters():void {
		$sut = new BodyEntityUrlEncoded("body-1");
		$sut->parameters = [
			new BodyParameterEntity("param-1", "first name", "Api"),
			new BodyParameterEntity("param-2", "token", "abc+123"),
			new BodyParameterEntity("param-3", "", "ignored"),
		];

		self::assertSame(
			"first+name=Api&token=abc%2B123",
			(string)$sut,
		);
	}
}
