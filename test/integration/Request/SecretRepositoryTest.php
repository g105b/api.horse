<?php
namespace App\Test\Integration\Request;

use App\Request\SecretRepository;
use PHPUnit\Framework\TestCase;

class SecretRepositoryTest extends TestCase {
	private string $tempDir;

	protected function setUp():void {
		$this->tempDir = sys_get_temp_dir() . "/api-horse-test-" . uniqid();
		mkdir($this->tempDir, recursive: true);
	}

	protected function tearDown():void {
		$this->deleteDir($this->tempDir);
	}

	public function testRemove_deletesOnlyMatchingSecret():void {
		file_put_contents(
			"$this->tempDir/secrets.ini",
			"FIRST_SECRET=\"first-value\"\nSECOND_SECRET=\"second-value\"\n",
		);

		$sut = new SecretRepository($this->tempDir);

		$sut->remove("FIRST_SECRET");

		self::assertSame(
			["SECOND_SECRET" => "second-value"],
			parse_ini_file("$this->tempDir/secrets.ini"),
		);
	}

	private function deleteDir(string $dir):void {
		if(!is_dir($dir)) {
			return;
		}

		foreach(scandir($dir) as $entry) {
			if($entry === "." || $entry === "..") {
				continue;
			}

			$path = "$dir/$entry";
			if(is_dir($path)) {
				$this->deleteDir($path);
				continue;
			}

			unlink($path);
		}

		rmdir($dir);
	}
}
