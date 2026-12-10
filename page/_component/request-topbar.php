<?php
use App\Request\Collection\CollectionEntity;
use App\Request\Collection\CollectionRepository;
use App\Request\Collection\PrivateCollectionRepository;
use App\ShareId;
use App\Slug;
use Authwave\Authenticator;
use Gt\DomTemplate\Binder;
use Gt\Http\Response;
use Gt\Http\Uri;
use Gt\Input\Input;
use Gt\Routing\Path\DynamicPath;
use Gt\Session\Session;

function go(
	CollectionRepository $collectionRepository,
	CollectionEntity $collection,
	DynamicPath $dynamicPath,
	Binder $binder,
	Uri $uri,
	Authenticator $authenticator,
):void {
	$binder->bindKeyValue("loggedIn", $authenticator->isLoggedIn());
	$binder->bindKeyValue("accountIcon", $authenticator->isLoggedIn() ? "user-key" : "user");
	$binder->bindKeyValue("accountEmail", $authenticator->isLoggedIn() ? $authenticator->getAuthUser()->email : "");
	$shareId = $dynamicPath->get("share-id");
	$collectionId = $dynamicPath->get("collection-id");

	$binder->bindKeyValue("shared", !($collectionRepository instanceof PrivateCollectionRepository));

	if($collectionRepository instanceof PrivateCollectionRepository) {
		$collectionList = $collectionRepository->retrieveAll();
	}
	else {
		$current = $collectionRepository->retrieve($collectionId);
		$collectionList = $current ? [$current] : [];
	}

	$numCollections = $binder->bindList($collectionList);
	$hasNamedCollections = array_any(
		$collectionList,
		fn(CollectionEntity $item) => trim($item->name) !== ""
			&& $item->name !== CollectionRepository::DEFAULT_COLLECTION_NAME,
	);
	$binder->bindKeyValue("hasNamedCollections", $hasNamedCollections);

	if($numCollections === 1) {
		$binder->bindKeyValue("single", true);
	}

	$binder->bindData($collection);

	$shareLink = $uri->withQuery("")->withPath("/request/$shareId/$collectionId/");
	$binder->bindKeyValue("shareLink", $shareLink);
}

function do_rename(
	CollectionRepository $collectionRepository,
	CollectionEntity $collection,
	Input $input,
	Response $response,
	Uri $uri,
):void {
	$newName = $input->getString("name");
	$newId = new Slug($newName);
	$collectionRepository->rename($collection, $newName);

// TODO: Refactor this into a class
	$uriPath = $uri->getPath();
	$uriPathParts = explode("/", $uriPath);
	$uriPathParts[3] = $newId;
	$uriPath = implode("/", $uriPathParts);

	$collectionRepository->setCurrent($newId);
	$response->redirect($uriPath);
}

function do_create(
	CollectionRepository $collectionRepository,
	Input $input,
	Response $response,
	Uri $uri,
):void {
	$newName = $input->getString("name");
	$collection = $collectionRepository->create($newName);
	$collectionRepository->save($collection);

// TODO: Refactor this into a class
	$uriPath = $uri->getPath();
	$uriPathParts = explode("/", $uriPath);
	$uriPathParts[3] = $collection->id;
	$uriPath = implode("/", $uriPathParts);

	$collectionRepository->setCurrent($collection);
	$response->redirect($uriPath);
}

function do_change_collection(
	CollectionRepository $collectionRepository,
	Input $input,
	Response $response,
	Uri $uri,
):void {
	$newId = $input->getString("collection");

// TODO: Refactor this into a class
	$uriPath = $uri->getPath();
	$uriPathParts = explode("/", $uriPath);
	$uriPathParts[3] = $newId;
	$uriPathParts[4] = "_new";
	$uriPath = implode("/", $uriPathParts);

	$collectionRepository->setCurrent($newId);
	$response->redirect($uriPath);
}

function do_delete(
	CollectionRepository $collectionRepository,
	CollectionEntity $collection,
	Response $response,
	Uri $uri,
):void {
	$collectionRepository->delete($collection);

	$firstCollection = $collectionRepository->retrieveAll()[0] ?? null;
	if(!$firstCollection) {
		$firstCollection = $collectionRepository->create();
		$collectionRepository->save($firstCollection);
	}
	$collectionRepository->setCurrent($firstCollection);
	$newId = $firstCollection->id;

	$uriPath = $uri->getPath();
	$uriPathParts = explode("/", $uriPath);
	$uriPathParts[3] = $newId;
	$uriPathParts[4] = "_new";
	$uriPath = implode("/", $uriPathParts);
	$response->redirect($uriPath);
}

function do_fork(
	CollectionRepository $collectionRepository,
	CollectionEntity $collection,
	Input $input,
	Response $response,
	Session $session,
):void {
	$shareId = $session->get(ShareId::class);
	if(!$shareId) {
		$shareId = new ShareId();
		$session->set(ShareId::class, $shareId);
	}

	$targetCollectionRepository = new PrivateCollectionRepository(
		"data/$shareId",
		$collection->mode,
	);
	$forkedCollection = $targetCollectionRepository->fork(
		$collectionRepository,
		$collection,
		$input->getString("name"),
	);
	$targetCollectionRepository->setCurrent($forkedCollection);
	$response->redirect("/request/$shareId/$forkedCollection->id/_new/");
}

function do_login(Authenticator $authenticator):void {
	$authenticator->setReturnUri("/request/");
	$authenticator->login();
}

function do_logout(Authenticator $authenticator, Session $session, Response $response):void {
	$session->remove(ShareId::class);
	$session->remove("accountEmail");
	$authenticator->logout("/request/");
	$response->redirect("/request/");
}
