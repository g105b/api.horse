<?php
namespace App\Test\Integration\Http;

use App\Http\RateLimiter;

class TestRateLimiter extends RateLimiter {
	/** @var array<float> */
	public array $sleepList = [];

	public function __construct(
		string $dataDir,
		public float $time,
	) {
		parent::__construct($dataDir);
	}

	protected function getTime():float {
		return $this->time;
	}

	protected function sleep(float $seconds):void {
		$this->sleepList[] = $seconds;
	}
}
