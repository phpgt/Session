<?php
namespace GT\Session\Test;

use GT\Session\FileHandler;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FileHandlerTest extends TestCase {
	private string $directory;

	protected function setUp():void {
		$this->directory = sys_get_temp_dir() . "/phpgt-file-handler-" . bin2hex(random_bytes(8));
		mkdir($this->directory);
		mkdir($this->directory . "/sessions");
		file_put_contents($this->directory . "/outside", "untouched");
	}

	protected function tearDown():void {
		foreach(glob($this->directory . "/sessions/*") as $file) {
			unlink($file);
		}

		unlink($this->directory . "/outside");
		rmdir($this->directory . "/sessions");
		rmdir($this->directory);
	}

	#[DataProvider("invalidIds")]
	public function testRead_invalidIdShouldThrow(string $id):void {
		$sut = new FileHandler();
		$sut->open($this->directory, "sessions");

		$this->expectException(InvalidArgumentException::class);

		try {
			$sut->read($id);
		}
		finally {
			$this->assertStorageUnchanged();
		}
	}

	#[DataProvider("invalidIds")]
	public function testWrite_invalidIdShouldThrow(string $id):void {
		$sut = new FileHandler();
		$sut->open($this->directory, "sessions");

		$this->expectException(InvalidArgumentException::class);

		try {
			$sut->write($id, "replacement");
		}
		finally {
			$this->assertStorageUnchanged();
		}
	}

	#[DataProvider("invalidIds")]
	public function testWrite_invalidIdWithEmptyDataShouldThrow(string $id):void {
		$sut = new FileHandler();
		$sut->open($this->directory, "sessions");

		$this->expectException(InvalidArgumentException::class);

		try {
			$sut->write($id, FileHandler::EMPTY_PHP_ARRAY);
		}
		finally {
			$this->assertStorageUnchanged();
		}
	}

	#[DataProvider("invalidIds")]
	public function testDestroy_invalidIdShouldThrow(string $id):void {
		$sut = new FileHandler();
		$sut->open($this->directory, "sessions");

		$this->expectException(InvalidArgumentException::class);

		try {
			$sut->destroy($id);
		}
		finally {
			$this->assertStorageUnchanged();
		}
	}

	#[DataProvider("validIds")]
	public function testWrite(string $id):void {
		$sut = new FileHandler();
		$sut->open($this->directory, "sessions");

		self::assertTrue($sut->write($id, "session data"));
		self::assertSame("session data", file_get_contents($this->directory . "/sessions/$id"));
	}

	#[DataProvider("validIds")]
	public function testRead(string $id):void {
		$sut = new FileHandler();
		$sut->open($this->directory, "sessions");
		file_put_contents($this->directory . "/sessions/$id", "session data");

		self::assertSame("session data", $sut->read($id));
	}

	#[DataProvider("validIds")]
	public function testDestroy(string $id):void {
		$sut = new FileHandler();
		$sut->open($this->directory, "sessions");
		file_put_contents($this->directory . "/sessions/$id", "session data");
		$sut->read($id);

		self::assertTrue($sut->destroy($id));
		self::assertFileDoesNotExist($this->directory . "/sessions/$id");
		self::assertSame("", $sut->read($id));
	}

	#[DataProvider("invalidIds")]
	public function testValidateIdRejectsMalformedIds(string $id):void {
		$handler = new FileHandler();
		$handler->open($this->directory, "sessions");
		self::assertFalse($handler->validateId($id));
		self::assertFalse($handler->updateTimestamp($id, FileHandler::EMPTY_PHP_ARRAY));
		$this->assertStorageUnchanged();
	}

	public function testValidationChecksLiveStorageRatherThanCachedReads():void {
		$handler = new FileHandler();
		$handler->open($this->directory, "sessions");
		self::assertFalse($handler->validateId("known-id"));
		$handler->write("known-id", "stored session");
		self::assertTrue($handler->validateId("known-id"));
		self::assertSame("stored session", $handler->read("known-id"));
		unlink($this->directory . "/sessions/known-id");
		self::assertFalse($handler->validateId("known-id"));
		self::assertFalse($handler->updateTimestamp("known-id", FileHandler::EMPTY_PHP_ARRAY));
		$this->assertStorageUnchanged();
	}

	public function testTimestampRefreshPreservesStoredSession():void {
		$handler = new FileHandler();
		$handler->open($this->directory, "sessions");
		$handler->write("known-id", "stored session");
		$path = $this->directory . "/sessions/known-id";
		$oldTime = time() - 120;
		touch($path, $oldTime);
		self::assertTrue($handler->updateTimestamp("known-id", FileHandler::EMPTY_PHP_ARRAY));
		clearstatcache(true, $path);
		self::assertGreaterThan($oldTime, filemtime($path));
		self::assertSame("stored session", file_get_contents($path));
	}

	public static function invalidIds():iterable {
		$ids = [
			"traversal" => "../outside",
			"windows traversal" => "..\\outside",
			"nested path" => "nested/session",
			"absolute path" => "/outside",
			"windows absolute path" => "C:\\outside",
			"encoded traversal" => "%2e%2e%2foutside",
			"empty" => "",
			"dot" => ".",
			"parent directory" => "..",
			"null byte" => "id\0",
			"trailing newline" => "id\n",
			"space" => "id value",
			"stream wrapper" => "php://memory",
		];

		foreach($ids as $description => $id) {
			yield $description => [$id];
		}
	}

	public static function validIds():iterable {
		yield "single character" => ["a"];
		yield "all supported characters" => ["abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789,-"];
		yield "default length" => [str_repeat("a", 64)];
	}

	private function assertStorageUnchanged():void {
		self::assertFileExists($this->directory . "/outside");
		self::assertSame("untouched", file_get_contents($this->directory . "/outside"));
		self::assertSame([], glob($this->directory . "/sessions/*"));
	}
}
