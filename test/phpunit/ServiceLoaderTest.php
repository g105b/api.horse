<?php
namespace App\Test;

use App\ServiceLoader;
use App\Request\Collection\CollectionEntity;
use App\Request\Collection\CollectionMode;
use App\Request\Collection\CollectionRepository;
use App\Request\Collection\PrivateCollectionRepository;
use GT\Config\Config;
use GT\Http\Response;
use GT\Routing\Path\DynamicPath;
use GT\ServiceContainer\Container;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ServiceLoaderTest extends TestCase {
	public function testLoadCollectionEntity_emptyReadOnlyCollection():void {
		$repository = $this->createStub(CollectionRepository::class);
		$repository->method("retrieveAll")->willReturn([]);
		$response = $this->createMock(Response::class);
		$response->expects(self::once())->method("redirect")
			->with("/session-required/")
			->willThrowException(new RuntimeException("redirect completed"));
		$sut = $this->collectionServiceLoader($repository, $response);

		$this->expectExceptionMessage("redirect completed");

		$sut->loadCollectionEntity();
	}

	public function testLoadCollectionEntity_existingSharedCollection():void {
		$collection = new CollectionEntity("Shared", CollectionMode::request);
		$repository = $this->createStub(CollectionRepository::class);
		$repository->method("retrieveAll")->willReturn([$collection]);
		$response = $this->createMock(Response::class);
		$response->expects(self::never())->method("redirect");
		$sut = $this->collectionServiceLoader($repository, $response);

		self::assertSame($collection, $sut->loadCollectionEntity());
	}

	public function testLoadCollectionEntity_ownerCreatesFirstCollection():void {
		$collection = new CollectionEntity("Collection 1", CollectionMode::request);
		$repository = $this->createMock(PrivateCollectionRepository::class);
		$repository->method("retrieveAll")->willReturn([]);
		$repository->expects(self::once())->method("create")->willReturn($collection);
		$response = $this->createMock(Response::class);
		$response->expects(self::never())->method("redirect");
		$sut = $this->collectionServiceLoader($repository, $response);

		self::assertSame($collection, $sut->loadCollectionEntity());
	}

	public function testLoadShareId_expiredAuthentication():void {
		$session = $this->createMock(\GT\Session\Session::class);
		$session->method("get")->willReturnMap([["accountEmail", "person@example.com"]]);
		$session->expects(self::once())->method("remove")->with(\App\ShareId::class);
		$session->expects(self::once())->method("set")->with("accountEmail", null);
		$auth = $this->createStub(\Authwave\Authenticator::class);
		$auth->method("isLoggedIn")->willReturn(false);
		$response = $this->createMock(Response::class);
		$response->expects(self::once())->method("redirect")->with("/request/")
			->willThrowException(new RuntimeException("redirect completed"));
		$container = self::createStub(Container::class);
		$container->method("get")->willReturnMap([
			[\GT\Session\Session::class, $session],
			[\Authwave\Authenticator::class, $auth],
			[Response::class, $response],
		]);
		$sut = new ServiceLoader(self::createStub(Config::class), $container);

		$this->expectExceptionMessage("redirect completed");

		$sut->loadShareId();
	}

	public function testLoadShareId_anonymousSession():void {
		$id = new \App\ShareId();
		$session = $this->createMock(\GT\Session\Session::class);
		$session->method("get")->willReturnMap([[\App\ShareId::class, $id], ["accountEmail", null]]);
		$session->expects(self::never())->method("remove");
		$auth = $this->createStub(\Authwave\Authenticator::class);
		$auth->method("isLoggedIn")->willReturn(false);
		$container = self::createStub(Container::class);
		$container->method("get")->willReturnMap([
			[\GT\Session\Session::class, $session],
			[\Authwave\Authenticator::class, $auth],
			[DynamicPath::class, new DynamicPath("/request/")],
		]);
		$sut = new ServiceLoader(self::createStub(Config::class), $container);

		self::assertSame($id, $sut->loadShareId());
	}

	private function collectionServiceLoader(
		CollectionRepository $repository,
		Response $response,
	):ServiceLoader {
		$container = self::createStub(Container::class);
		$container->method("get")->willReturnMap([
			[CollectionRepository::class, $repository],
			[Response::class, $response],
			[DynamicPath::class, new DynamicPath("/request/test/")],
		]);

		return new ServiceLoader(self::createStub(Config::class), $container);
	}
}
