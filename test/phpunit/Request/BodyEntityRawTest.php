<?php
namespace App\Test\Request;

use App\Request\BodyEntityRaw;
use App\Request\BodyEntityRawCanNotHaveBodyParametersException;
use PHPUnit\Framework\TestCase;

class BodyEntityRawTest extends TestCase {
	public function testAddBodyParameter_unsupportedForRawBody():void {
		$sut = new BodyEntityRaw("body-1", "json");

		$this->expectException(BodyEntityRawCanNotHaveBodyParametersException::class);

		$sut->addBodyParameter("name", "value");
	}
}
