<?php
namespace App\Request;

use App\Repository;

class SecretRepository extends Repository {
	private readonly string $secretIniFile;
	/** @var array<string, string> */
	private readonly array $secretAssoc;

	public function __construct(string $dataDir) {
		$this->secretIniFile = "$dataDir/secrets.ini";
		$this->secretAssoc = is_file($this->secretIniFile)
			? parse_ini_file($this->secretIniFile)
			: [];

		parent::__construct($dataDir);
	}

	public function create(string $key, string $value):void {
		$key = strtoupper($key);
		$key = str_replace(" ", "_", $key);
		$newSecretAssoc = $this->secretAssoc;
		$newSecretAssoc[$key] = $value;
		$this->write($newSecretAssoc);
	}

	public function remove(string $key):void {
		$newSecretAssoc = $this->secretAssoc;
		unset($newSecretAssoc[$key]);
		$this->write($newSecretAssoc);
	}

	/** @return array<SecretEntity> */
	public function getAll(bool $showSecretSuffix = true):array {
		$secretArray = [];

		foreach($this->secretAssoc as $key => $value) {
			array_push(
				$secretArray,
				new SecretEntity($key, $value, $showSecretSuffix)
			);
		}

		return $secretArray;
	}

	/** @param array<string, string> $secretAssocData */
	private function write(array $secretAssocData):void {
		if(!is_dir(dirname($this->secretIniFile))) {
			mkdir(dirname($this->secretIniFile), recursive: true);
		}
		$fileHandle = fopen($this->secretIniFile, "w");
		foreach($secretAssocData as $key => $value) {
			$escapedValue = str_replace('"', '\"', $value);
			fwrite($fileHandle, "$key=\"$escapedValue\"\n");
		}
		fclose($fileHandle);
	}
}
