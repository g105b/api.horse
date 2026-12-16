<?php
namespace App\Test\Request;

use App\Request\BodyEntityMultipart;
use App\Request\BodyParameterEntity;
use PHPUnit\Framework\TestCase;

class BodyEntityMultipartTest extends TestCase {
	public function testToString_serialisesParametersWithBoundary():void {
		$sut = new BodyEntityMultipart("body-1");
		$sut->boundary = "boundary-1";
		$sut->parameters = [
			new BodyParameterEntity("param-1", "name", "Api Horse"),
			new BodyParameterEntity("param-2", "token", "abc123"),
		];

		self::assertSame(
			implode("\n", [
				"--boundary-1",
				"Content-disposition: form-data; name=\"name\"",
				"",
				"Api Horse",
				"--boundary-1",
				"Content-disposition: form-data; name=\"token\"",
				"",
				"abc123",
				"--boundary-1--",
				"",
			]),
			(string)$sut,
		);
	}
}
