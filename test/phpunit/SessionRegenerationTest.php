<?php
namespace GT\Session\Test;

use GT\Session\{FileHandler, RegeneratableSessionContainer, Session, SessionRegenerationException, SessionSetup};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class SessionRegenerationTest extends TestCase {
	private string $directory;
	private FileHandler $handler;
	private Session $session;
	private array $config;

	protected function setUp():void {
		$this->directory = sys_get_temp_dir() . "/phpgt-rotation-" . bin2hex(random_bytes(8));
		mkdir($this->directory);
		$this->handler = (new SessionSetup())->attachHandler(FileHandler::class);
		$this->config = ["name" => "ROTATION", "save_path" => $this->directory,
			"use_cookies" => false];
		$this->session = new Session($this->handler, $this->config);
	}

	protected function tearDown():void {
		if(session_status() === PHP_SESSION_ACTIVE) {
			session_write_close();
		}
		foreach(glob($this->directory . "/ROTATION/*") as $file) {
			unlink($file);
		}
		rmdir($this->directory . "/ROTATION");
		rmdir($this->directory);
	}

	#[DataProvider("entryPoints")]
	public function testRotationPreservesRestoredStoresAndInvalidatesOldIdentity(bool $throughStore):void {
		$this->session->getStore("auth", true)->set("user", "anonymous");
		$this->session->getStore("basket.items", true)->set("tea", 2);
		$oldId = $this->session->getId();
		session_write_close();
		session_id($oldId);
		// Restored stores must use the current Session and its storage handler.
		$this->session = new Session($this->handler, $this->config, $oldId);
		$auth = $this->session->getStore("auth");
		$basket = $this->session->getStore("basket.items");
		$fresh = $this->session->getStore("fresh", true);
		$entry = $throughStore ? $auth : $this->session;
		self::assertInstanceOf(RegeneratableSessionContainer::class, $entry);
		$entry->regenerate();
		$newId = $this->session->getId();
		self::assertNotSame($oldId, $newId);
		self::assertSame("", $this->handler->read($oldId), "Invalidation must clear cached reads too");
		$auth->set("user", "authenticated");
		$basket->set("coffee", 3);
		$fresh->set("value", "new store");
		self::assertFileDoesNotExist($this->directory . "/ROTATION/$oldId");
		session_write_close();

		$handler = (new SessionSetup())->attachHandler(FileHandler::class);
		session_id($newId);
		$restored = new Session($handler, $this->config, $newId);
		self::assertSame("authenticated", $restored->getStore("auth")->get("user"));
		self::assertSame(2, $restored->getStore("basket.items")->get("tea"));
		self::assertSame(3, $restored->getStore("basket.items")->get("coffee"));
		self::assertSame("new store", $restored->getStore("fresh")->get("value"));
		self::assertSame($newId, $restored->getId());
		$restored->getStore("auth")->regenerate();
		self::assertNotSame($newId, $restored->getId());
		self::assertFileDoesNotExist($this->directory . "/ROTATION/$newId");
	}

	public static function entryPoints():iterable {
		yield "session" => [false];
		yield "store" => [true];
	}

	public function testInactiveSessionCannotRegenerate():void {
		session_write_close();
		$this->expectException(SessionRegenerationException::class);
		$this->session->regenerate();
	}

	public function testPersistenceFailureIsReported():void {
		$handler = $this->createStub(\SessionHandlerInterface::class);
		$handler->method("read")->willReturn("");
		$handler->method("open")->willReturn(true);
		$handler->method("destroy")->willReturn(true);
		$handler->method("write")->willReturn(false);
		session_write_close();
		$session = new Session($handler, $this->config);
		$this->expectException(SessionRegenerationException::class);
		$this->expectExceptionMessage("persist");
		$session->regenerate();
	}

	public function testInvalidationFailureIsReported():void {
		$handler = $this->createStub(\SessionHandlerInterface::class);
		$handler->method("read")->willReturn("");
		$handler->method("open")->willReturn(true);
		$handler->method("destroy")->willReturn(false);
		session_write_close();
		$session = new Session($handler, $this->config);
		$this->expectException(SessionRegenerationException::class);
		$this->expectExceptionMessage("invalidate");
		$session->regenerate();
	}
}
