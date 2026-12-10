<?php
use App\ShareId;
use Authwave\Authenticator;
use Authwave\AuthUser;
use Gt\DomTemplate\Binder;

function go(
	ShareId $shareId,
	Binder $binder,
):void {
	$binder->bindKeyValue("shareId", $shareId);
}
