<?php
use App\ShareId;
use Gt\DomTemplate\Binder;
use Gt\Session\Session;

function go(
	ShareId $shareId,
	Binder $binder,
):void {
	$binder->bindKeyValue("shareId", $shareId);
}

function go_after(Binder $binder, Session $session):void {
	$binder->bindKeyValue("plausibleLogin", (bool)$session->get("plausibleLoginPending"));
	$session->remove("plausibleLoginPending");
}
