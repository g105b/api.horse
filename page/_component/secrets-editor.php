<?php
use App\Request\Collection\CollectionRepository;
use App\Request\Collection\PrivateCollectionRepository;
use App\Request\SecretRepository;
use App\UnauthorisedUri;
use Gt\DomTemplate\Binder;
use Gt\Dom\Element;
use Gt\Http\Response;
use Gt\Http\Uri;
use Gt\Input\Input;

function go(
	CollectionRepository $collectionRepository,
	SecretRepository $secretRepository,
	Binder $binder,
	Element $element,
):void {
	$showSecretSuffix = $collectionRepository instanceof PrivateCollectionRepository;
	$binder->bindList($secretRepository->getAll($showSecretSuffix));
	foreach($element->querySelectorAll("ul.kvp > li") as $index => $row) {
		$id = "deleteSecret$index";
		$row->querySelector("[popover]")->id = $id;
		$row->querySelector("h2")->id = "{$id}Title";
		$row->querySelector("[popover]")->setAttribute("aria-labelledby", "{$id}Title");
		foreach($row->querySelectorAll("[popovertarget]") as $button) {
			$button->setAttribute("popovertarget", $id);
		}
	}
}

function do_delete(
	CollectionRepository $collectionRepository,
	SecretRepository $secretRepository,
	Input $input,
	Response $response,
	Uri $uri,
):void {
	if(!$collectionRepository instanceof PrivateCollectionRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
		return;
	}

	$secretRepository->remove($input->getString("key"));
	$response->redirect($uri->getPath());
}

function do_add(
	CollectionRepository $collectionRepository,
	SecretRepository $secretRepository,
	Input $input,
	Response $response,
	Uri $uri,
):void {
	if(!$collectionRepository instanceof PrivateCollectionRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}

	$secretRepository->create(
		$input->getString("key"),
		$input->getString("value"),
	);
	$response->reload();
}
