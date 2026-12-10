<?php
namespace App;

use RuntimeException;

/** Keeps public share IDs separate from the account's email directory. */
class AccountStorage {
	public function __construct(private readonly string $dataDir = "data") {}

	public function authenticate(string $email, ?ShareId $anonymousId):ShareId {
		$accountDir = "$this->dataDir/accounts/" . rawurlencode($email);
		if(!is_dir($accountDir)) {
			mkdir($accountDir, recursive: true);
		}
		$idFile = "$accountDir/_share-id.txt";
		$shareId = new ShareId();
		if(is_file($idFile)) {
			$shareId->id = trim(file_get_contents($idFile));
		}
		else {
			$shareId = $anonymousId ?? $shareId;
			file_put_contents($idFile, (string)$shareId);
		}

		if($anonymousId) {
			$source = "$this->dataDir/$anonymousId";
			if(is_dir($source) && !is_link($source)) {
				$this->merge($source, $accountDir);
			}
			$this->link($source, $accountDir);
		}
		$this->link("$this->dataDir/$shareId", $accountDir);
		return $shareId;
	}

	private function link(string $path, string $target):void {
		if(!is_link($path)) {
			symlink(realpath($target), $path);
		}
	}

	private function merge(string $source, string $target):void {
		foreach(scandir($source) ?: [] as $name) {
			if($name === "." || $name === "..") {
				continue;
			}
			$from = "$source/$name";
			$destination = "$target/$name";
			if(is_dir($from) && is_dir($destination)) {
				if($this->hasConflictingSecrets($from, $destination)) {
					$this->moveConflictingCollection($from, $target);
				}
				elseif(is_file("$from/request.dat")) {
					$this->moveConflictingRequest($from, $destination);
				}
				else {
					$this->merge($from, $destination);
				}
			}
			elseif(!file_exists($destination)) {
				if(!rename($from, $destination)) {
					throw new RuntimeException("Could not move session requests into account storage.");
				}
			}
			elseif(in_array($name, ["collection.txt", "current-collection.txt", "secrets.ini"], true)) {
				unlink($from);
			}
			else {
				throw new RuntimeException("Account storage already contains $name.");
			}
		}
		rmdir($source);
	}

	private function hasConflictingSecrets(string $source, string $destination):bool {
		return is_file("$source/secrets.ini") && is_file("$destination/secrets.ini")
			&& file_get_contents("$source/secrets.ini") !== file_get_contents("$destination/secrets.ini");
	}

	private function moveConflictingCollection(string $source, string $target):void {
		$name = trim(file_get_contents("$source/collection.txt"));
		$number = 1;
		do {
			$newName = "$name (imported " . $number++ . ")";
			$id = new Slug($newName);
		} while(is_dir("$target/$id"));
		file_put_contents("$source/collection.txt", $newName);
		if(!rename($source, "$target/$id")) {
			throw new RuntimeException("Could not move collection into account storage.");
		}
	}

	private function moveConflictingRequest(string $source, string $destination):void {
		$nextIndex = 0;
		foreach(glob(dirname($destination) . "/*", GLOB_ONLYDIR) as $directory) {
			if(preg_match('/^(\d+)-/', basename($directory), $match)) {
				$nextIndex = max($nextIndex, (int)$match[1] + 1);
			}
		}
		$slug = preg_replace('/^\d+-/', "", basename($destination));
		$id = sprintf("%03d-%s", $nextIndex, $slug);
		$destination = dirname($destination) . "/$id";
		$request = unserialize(file_get_contents("$source/request.dat"));
		$request = $request->with(["id" => $id]);
		file_put_contents("$source/request.dat", serialize($request));
		if(!rename($source, $destination)) {
			throw new RuntimeException("Could not move conflicting request into account storage.");
		}
	}

}
