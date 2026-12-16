<?php
use App\ShareId;
use Gt\DomTemplate\Binder;
use Gt\Session\Session;

function go(
	ShareId $shareId,
	Binder $binder,
):void {
	$binder->bindKeyValue("shareId", $shareId);

	$commitHash = "00000000";
	if($head = file_get_contents(".git/HEAD")) {
		$commitHash = trim($head);
		if(substr($commitHash, 0, 5) === "ref: ") {
			$ref = substr($commitHash, 5);
			$commitHash = file_get_contents(".git/$ref");
		}
	}
	$binder->bindKeyValue("hash", $commitHash);
}

function go_after(Binder $binder, Session $session):void {
	$binder->bindKeyValue("plausibleLogin", (bool)$session->get("plausibleLoginPending"));
	$session->remove("plausibleLoginPending");
}
