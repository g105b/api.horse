<?php
namespace App\Test;

use App\AccountStorage;
use App\ShareId;
use PHPUnit\Framework\TestCase;

class AccountStorageTest extends TestCase {
	private string $root;

	protected function setUp():void {
		$this->root = sys_get_temp_dir() . "/api-horse-account-" . uniqid();
		mkdir($this->root);
	}

	protected function tearDown():void {
		$this->remove($this->root);
	}

	public function testLoginMovesRequestsSecretsAndResponsesAndKeepsShareLink():void {
		$id = new ShareId();
		mkdir("$this->root/$id/request/examples", recursive: true);
		foreach(["request.json", "response.json", "_secrets.json"] as $file) {
			file_put_contents("$this->root/$id/request/examples/$file", $file);
		}
		$storage = new AccountStorage($this->root);
		self::assertSame((string)$id, (string)$storage->authenticate("person@example.com", $id));
		foreach(["request.json", "response.json", "_secrets.json"] as $file) {
			self::assertSame($file, file_get_contents("$this->root/accounts/person%40example.com/request/examples/$file"));
			self::assertFileExists("$this->root/$id/request/examples/$file");
		}
		self::assertTrue(is_link("$this->root/$id"));
	}

	public function testReturningUserMergesRequestsIntoExistingCollection():void {
		$storage = new AccountStorage($this->root);
		$original = $storage->authenticate("person@example.com", null);
		mkdir("$this->root/$original/request/examples", recursive: true);
		file_put_contents("$this->root/$original/request/examples/saved.json", "saved");
		file_put_contents("$this->root/$original/request/examples/collection.txt", "Examples");
		$anonymous = new ShareId();
		mkdir("$this->root/$anonymous/request/examples", recursive: true);
		file_put_contents("$this->root/$anonymous/request/examples/new.json", "new");
		file_put_contents("$this->root/$anonymous/request/examples/collection.txt", "Examples");
		self::assertSame((string)$original, (string)$storage->authenticate("person@example.com", $anonymous));
		self::assertSame("saved", file_get_contents("$this->root/$original/request/examples/saved.json"));
		self::assertSame("new", file_get_contents("$this->root/$original/request/examples/new.json"));
		self::assertTrue(is_link("$this->root/$anonymous"));
		self::assertSame((string)$original, (string)$storage->authenticate("person@example.com", null));
		self::assertNotEquals((string)$original, (string)$storage->authenticate("other@example.com", null));
	}

	public function testIdenticalRequestNamesPreserveBothRequestsAndResponses():void {
		$storage = new AccountStorage($this->root);
		$owner = $storage->authenticate("person@example.com", null);
		$anonymous = new ShareId();
		foreach([$owner, $anonymous] as $id) {
			$repository = new \App\Request\PrivateRequestRepository("$this->root/$id/request/examples");
			$request = $repository->create("Same name");
			file_put_contents("$this->root/$id/request/examples/$request->id/response.txt", (string)$id);
		}
		$storage->authenticate("person@example.com", $anonymous);
		$repository = new \App\Request\RequestRepository("$this->root/$owner/request/examples");
		$requests = $repository->retrieveAll();
		self::assertCount(2, $requests);
		self::assertNotSame($requests[0]->id, $requests[1]->id);
		foreach($requests as $request) {
			self::assertFileExists("$this->root/$owner/request/examples/$request->id/response.txt");
			$originalId = $request->id;
			(new \App\Request\PrivateRequestRepository("$this->root/$owner/request/examples"))->update($request);
			self::assertSame($originalId, $request->id);
		}
	}

	public function testDifferentCollectionSecretsKeepSeparateCollections():void {
		$storage = new AccountStorage($this->root);
		$owner = $storage->authenticate("person@example.com", null);
		$anonymous = new ShareId();
		foreach([$owner, $anonymous] as $id) {
			mkdir("$this->root/$id/request/examples", recursive: true);
			file_put_contents("$this->root/$id/request/examples/collection.txt", "Examples");
			file_put_contents("$this->root/$id/request/examples/secrets.ini", "TOKEN=\"$id\"\n");
		}
		$storage->authenticate("person@example.com", $anonymous);
		self::assertStringContainsString((string)$owner, file_get_contents("$this->root/$owner/request/examples/secrets.ini"));
		self::assertStringContainsString((string)$anonymous, file_get_contents("$this->root/$owner/request/examples-imported-1/secrets.ini"));
	}

	private function remove(string $path):void {
		if(is_link($path) || !is_dir($path)) {
			unlink($path);
			return;
		}
		foreach(scandir($path) as $name) {
			if($name !== "." && $name !== "..") {
				$this->remove("$path/$name");
			}
		}
		rmdir($path);
	}
}
