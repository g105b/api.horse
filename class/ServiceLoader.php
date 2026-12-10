<?php
namespace App;

use App\Http\FetchHandler;
use App\Http\NetworkTargetValidator;
use App\Http\RateLimiter;
use App\Maintenance\DataGarbageCollector;
use App\Request\Collection\CollectionEntity;
use App\Request\Collection\CollectionMode;
use App\Request\Collection\CollectionRepository;
use App\Request\Collection\NoCollectionsAvailableException;
use App\Request\Collection\PrivateCollectionRepository;
use App\Request\PrivateRequestRepository;
use App\Request\RequestEntity;
use App\Request\RequestRepository;
use App\Request\SecretRepository;
use App\Response\ResponseRepository;
use Authwave\Authenticator;
use GT\Http\ServerInfo;
use GT\Http\Response;
use GT\Http\Uri;
use GT\Routing\Path\DynamicPath;
use GT\Session\Session;
use GT\WebEngine\Service\DefaultServiceLoader;

/**
 * Each public factory is an entry point required by the service container.
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 */
class ServiceLoader extends DefaultServiceLoader {
	public function loadAuthenticator():Authenticator {
		$session = $this->container->get(Session::class);
		return new Authenticator(
			clientKey: $this->config->getString("authwave.api_key"),
			currentUriPath: $this->container->get(Uri::class),
			authwaveHost: $this->config->getString("authwave.host"),
			session: $session,
			onAuthenticated: static function()use($session):void {
				$session->set("plausibleLoginPending", true);
			},
		);
	}

	public function loadShareId():ShareId {
		$this->synchroniseAccount();
		$dynamicPath = $this->container->get(DynamicPath::class);
		if($shareIdString = $dynamicPath->get("share-id")) {
			$shareId = new ShareId();
			$shareId->id = $shareIdString;
			return $shareId;
		}

		$session = $this->container->get(Session::class);
		if($shareId = $session->get(ShareId::class)) {
			return $shareId;
		}

		$shareId = new ShareId();
		$session->set(ShareId::class, $shareId);
		return $shareId;
	}

	private function synchroniseAccount():void {
		$session = $this->container->get(Session::class);
		$authenticator = $this->container->get(Authenticator::class);
		$email = $authenticator->isLoggedIn() ? $authenticator->getAuthUser()->email : null;
		if($session->get("accountEmail") === $email) {
			return;
		}
		$anonymousId = $session->get("accountEmail") ? null : $session->get(ShareId::class);
		if($email !== null) {
			$session->set(ShareId::class, (new AccountStorage())->authenticate($email, $anonymousId));
		}
		else {
			$session->remove(ShareId::class);
		}
		$session->set("accountEmail", $email);
		$this->container->get(Response::class)->redirect("/request/");
	}

	public function loadCollectionRepository():CollectionRepository {
		$shareId = $this->container->get(ShareId::class);
		$uri = $this->container->get(Uri::class);
		$dir = "data/$shareId";
		$mode = CollectionMode::fromUri($uri);

		$dynamicPath = $this->container->get(DynamicPath::class);
		if($urlShareId = $dynamicPath->get("share-id")) {
			$session = $this->container->get(Session::class);
			if($shareIdSession = $session->get(ShareId::class)) {
				if($urlShareId === (string)$shareIdSession) {
					return new PrivateCollectionRepository($dir, $mode);
				}
			}
		}

		if(!$dynamicPath->get("share-id")) {
			return new PrivateCollectionRepository($dir, $mode);
		}

		return new CollectionRepository($dir, $mode);
	}

	public function loadCollectionEntity():CollectionEntity {
		$dynamicPath = $this->container->get(DynamicPath::class);
		$collectionRepository = $this->container->get(CollectionRepository::class);

		if($id = $dynamicPath->get("collection-id")) {
			if($collection = $collectionRepository->retrieve($id)) {
				return $collection;
			}
		}
		else {
			if($collection = $collectionRepository->getCurrent()) {
				return $collection;
			}
		}

		// if user has no collections, create one
		$allCollectionList = $collectionRepository->retrieveAll();
		if(!$allCollectionList) {
			if($collectionRepository instanceof PrivateCollectionRepository) {
				return $collectionRepository->create();
			}

			// A client that drops the session cookie cannot own the share ID
			// from the previous redirect. Keep it read-only and explain how
			// to start a session instead of treating an empty link as a fault.
			$this->container->get(Response::class)->redirect("/session-required/");
			throw new NoCollectionsAvailableException("No collections available.");
		}

		return $allCollectionList[0];
	}

	public function loadRequestRepository():RequestRepository {
		$shareId = $this->container->get(ShareId::class);
		$collectionRepository = $this->container->get(CollectionRepository::class);
		$collectionEntity = $this->container->get(CollectionEntity::class);

		if($collectionRepository instanceof PrivateCollectionRepository) {
			return new PrivateRequestRepository(
				"data/$shareId/{$collectionEntity->mode->name}/$collectionEntity->id",
			);
		}

		return new RequestRepository(
			"data/$shareId/{$collectionEntity->mode->name}/$collectionEntity->id",
		);
	}

	public function loadRequestEntity():?RequestEntity {
		$dynamicPath = $this->container->get(DynamicPath::class);
		$requestRepository = $this->container->get(RequestRepository::class);

		$id = $dynamicPath->get("request-id");
		if($id === "_new") {
			return null;
		}

		return $requestRepository->retrieve($id);
	}

	public function loadResponseRepository():ResponseRepository {
		$shareId = $this->container->get(ShareId::class);
		$collectionEntity = $this->container->get(CollectionEntity::class);

		return new ResponseRepository(
			"data/$shareId/{$collectionEntity->mode->name}/$collectionEntity->id",
		);
	}

	public function loadSecretRepository():SecretRepository {
		$shareId = $this->container->get(ShareId::class);
		$collectionEntity = $this->container->get(CollectionEntity::class);

		return new SecretRepository(
			"data/$shareId/{$collectionEntity->mode->name}/$collectionEntity->id",
		);
	}

	public function loadFetchHandler():FetchHandler {
		$serverInfo = $this->container->get(ServerInfo::class);
		$serverAddress = $serverInfo->getServerAddress();
		$blockedIpAddressList = $serverAddress ? [$serverAddress] : [];
		return new FetchHandler(new NetworkTargetValidator($blockedIpAddressList));
	}

	public function loadRateLimiter():RateLimiter {
		return new RateLimiter("data/rate-limit");
	}

	public function loadDataGarbageCollector():DataGarbageCollector {
		return new DataGarbageCollector("data");
	}
}
