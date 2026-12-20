<?php
namespace GT\Session\Test;

use GT\Session\{FileHandler, Session, SessionSetup};
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class SessionStrictIdTest extends TestCase {
	private string $directory;
	private array $config;

	protected function setUp():void {
		$this->directory = sys_get_temp_dir() . "/phpgt-strict-" . bin2hex(random_bytes(8));
		mkdir($this->directory);
		$this->config = ["name" => "STRICT", "save_path" => $this->directory, "use_cookies" => false];
	}

	protected function tearDown():void {
		if(session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
		foreach(glob($this->directory . "/STRICT/*") as $path) { unlink($path); }
		rmdir($this->directory . "/STRICT");
		rmdir($this->directory);
	}

	public function testUnknownIdIsReplacedAndNeverUsedForStorage():void {
		$handler = (new SessionSetup())->attachHandler(FileHandler::class);
		$session = new Session($handler, $this->config, "attacker-chosen-id");
		$id = $session->getId();
		self::assertNotSame("attacker-chosen-id", $id);
		self::assertSame(session_id(), $id);
		$session->set("marker", "accepted ID");
		self::assertFileExists($this->directory . "/STRICT/$id");
		self::assertFileDoesNotExist($this->directory . "/STRICT/attacker-chosen-id");
		session_write_close();
		$handler = (new SessionSetup())->attachHandler(FileHandler::class);
		$restored = new Session($handler, $this->config, $id);
		self::assertSame($id, $restored->getId());
		self::assertSame("accepted ID", $restored->get("marker"));
	}

	public function testDeletedIdIsRejectedEvenAfterCachedRead():void {
		$handler = (new SessionSetup())->attachHandler(FileHandler::class);
		$session = new Session($handler, $this->config);
		$session->set("marker", "old session");
		$id = $session->getId();
		session_write_close();
		$handler->read($id);
		$handler->destroy($id);
		$replacement = new Session($handler, $this->config, $id);
		self::assertNotSame($id, $replacement->getId());
		self::assertNull($replacement->get("marker"));
		$replacement->set("marker", "replacement session");
		self::assertFileDoesNotExist($this->directory . "/STRICT/$id");
	}

	public function testExplicitlyDisabledStrictModeStillAcceptsUnknownId():void {
		$handler = (new SessionSetup())->attachHandler(FileHandler::class);
		$session = new Session($handler, $this->config + ["use_strict_mode" => false], "chosen-id");
		self::assertSame("chosen-id", $session->getId());
	}

	public function testWrappingActiveSessionDoesNotDestroyIt():void {
		$handler = (new SessionSetup())->attachHandler(FileHandler::class);
		$session = new Session($handler, $this->config);
		$session->set("marker", "preserved");
		$id = $session->getId();
		$wrapped = new Session($handler, $this->config, "ignored-while-active");
		self::assertSame(PHP_SESSION_ACTIVE, session_status());
		self::assertSame($id, $wrapped->getId());
		self::assertSame("preserved", $wrapped->get("marker"));
		self::assertFileExists($this->directory . "/STRICT/$id");
	}
}
