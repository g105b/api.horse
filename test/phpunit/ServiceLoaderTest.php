<?php
namespace App\Test;

use App\ServiceLoader;
use App\Request\Collection\CollectionEntity;
use App\Request\Collection\CollectionMode;
use App\Request\Collection\CollectionRepository;
use App\Request\Collection\PrivateCollectionRepository;
use Gt\Config\Config;
use Gt\Http\Response;
use Gt\Routing\Path\DynamicPath;
use Gt\ServiceContainer\Container;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ServiceLoaderTest extends TestCase {
	public function testEmptyReadOnlyCollectionRedirectsToSessionExplanation():void {
		$repository = $this->createMock(CollectionRepository::class);
		$repository->method("retrieveAll")->willReturn([]);
		$response = $this->createMock(Response::class);
		$response->expects(self::once())->method("redirect")
			->with("/session-required/")
			->willThrowException(new RuntimeException("redirect completed"));
		$loader = $this->loader($repository, $response);
		$this->expectExceptionMessage("redirect completed");
		$loader->loadCollectionEntity();
	}

	public function testExistingSharedCollectionRemainsAccessible():void {
		$collection = new CollectionEntity("Shared", CollectionMode::request);
		$repository = $this->createMock(CollectionRepository::class);
		$repository->method("retrieveAll")->willReturn([$collection]);
		$response = $this->createMock(Response::class);
		$response->expects(self::never())->method("redirect");
		self::assertSame($collection, $this->loader($repository, $response)->loadCollectionEntity());
	}

	public function testOwnerCanStillCreateFirstCollection():void {
		$collection = new CollectionEntity("Collection 1", CollectionMode::request);
		$repository = $this->createMock(PrivateCollectionRepository::class);
		$repository->method("retrieveAll")->willReturn([]);
		$repository->expects(self::once())->method("create")->willReturn($collection);
		$response = $this->createMock(Response::class);
		$response->expects(self::never())->method("redirect");
		self::assertSame($collection, $this->loader($repository, $response)->loadCollectionEntity());
	}

	public function testExpiredAuthenticationDiscardsAccountOwnership():void {
		$session = $this->createMock(\GT\Session\Session::class);
		$session->method("get")->willReturnMap([["accountEmail", "person@example.com"]]);
		$session->expects(self::once())->method("remove")->with(\App\ShareId::class);
		$session->expects(self::once())->method("set")->with("accountEmail", null);
		$auth = $this->createMock(\Authwave\Authenticator::class);
		$auth->method("isLoggedIn")->willReturn(false);
		$response = $this->createMock(Response::class);
		$response->expects(self::once())->method("redirect")->with("/request/")
			->willThrowException(new RuntimeException("redirect completed"));
		$container = new Container();
		$container->set($session, $auth, $response);
		$this->expectExceptionMessage("redirect completed");
		(new ServiceLoader(new Config(), $container))->loadShareId();
	}

	public function testAnonymousSessionKeepsItsShareId():void {
		$id = new \App\ShareId();
		$session = $this->createMock(\GT\Session\Session::class);
		$session->method("get")->willReturnMap([[\App\ShareId::class, $id], ["accountEmail", null]]);
		$session->expects(self::never())->method("remove");
		$auth = $this->createMock(\Authwave\Authenticator::class);
		$auth->method("isLoggedIn")->willReturn(false);
		$container = new Container();
		$container->set($session, $auth, new DynamicPath("/request/"));
		self::assertSame($id, (new ServiceLoader(new Config(), $container))->loadShareId());
	}

	private function loader(CollectionRepository $repository, Response $response):ServiceLoader {
		$container = new Container();
		$container->set($repository, $response, new DynamicPath("/request/test/"));
		return new ServiceLoader(new Config(), $container);
	}
}
