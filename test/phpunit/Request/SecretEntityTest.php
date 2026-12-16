<?php
namespace App\Test\Request;

use App\Request\SecretEntity;
use PHPUnit\Framework\TestCase;

class SecretEntityTest extends TestCase {
	public function testConstruct_censoredValue():void {
		$sut = new SecretEntity(
			"EXAMPLE_KEY",
			"example value",
		);
		$expectedCensor = str_repeat(SecretEntity::CENSOR_CHARACTER, SecretEntity::CENSORED_LENGTH);
		$expectedCensor .= "alue";
		self::assertSame($expectedCensor, $sut->censoredValue);
	}

	public function testConstruct_fourCharacterSecret():void {
		$sut = new SecretEntity(
			"EXAMPLE_KEY",
			"test",
		);
		$expectedCensor = str_repeat(SecretEntity::CENSOR_CHARACTER, SecretEntity::CENSORED_LENGTH);
		$expectedCensor .= "st";
		self::assertSame($expectedCensor, $sut->censoredValue);
	}

	public function testConstruct_threeCharacterSecret():void {
		$sut = new SecretEntity(
			"EXAMPLE_KEY",
			"php",
		);
		$expectedCensor = str_repeat(SecretEntity::CENSOR_CHARACTER, SecretEntity::CENSORED_LENGTH);
		$expectedCensor .= "p";
		self::assertSame($expectedCensor, $sut->censoredValue);
	}

	public function testConstruct_fullyRedacted():void {
		$sut = new SecretEntity(
			"EXAMPLE_KEY",
			"example value",
			false,
		);
		$expectedCensor = str_repeat(SecretEntity::CENSOR_CHARACTER, SecretEntity::CENSORED_LENGTH);
		self::assertSame($expectedCensor, $sut->censoredValue);
	}
}
