<?php
namespace GT\Session;

use DirectoryIterator;
use InvalidArgumentException;
use SessionUpdateTimestampHandlerInterface;

class FileHandler extends Handler implements SessionUpdateTimestampHandlerInterface {
	const EMPTY_PHP_ARRAY = "a:0:{}";
	protected string $path;
	/** @var array<string, mixed> $cache */
	protected array $cache;

	/**
	 * @link http://php.net/manual/en/sessionhandlerinterface.open.php
	 * @param string $savePath The path where to store/retrieve the session.
	 * @param string $name The session name.
	 */
	public function open(string $savePath, string $name):bool {
		$success = true;

		$savePath = str_replace(
			["/", "\\"],
			DIRECTORY_SEPARATOR,
			$savePath
		);

		$this->path = implode(DIRECTORY_SEPARATOR, [
			$savePath,
			$name,
		]);

		if(!is_dir($this->path)) {
			$success = mkdir($this->path, 0775, true);
		}

		return $success;
	}

	/** @link http://php.net/manual/en/sessionhandlerinterface.close.php */
	public function close():bool {
		return true;
	}

	/** @link http://php.net/manual/en/sessionhandlerinterface.read.php */
	public function read(string $sessionId):string {
		$filePath = $this->getFilePath($sessionId);

		if(isset($this->cache[$sessionId])) {
			return $this->cache[$sessionId];
		}

		if(!file_exists($filePath)) {
			return "";
		}

		$this->cache[$sessionId] = file_get_contents($filePath) ?: "";
		return $this->cache[$sessionId];
	}

	/** @link http://php.net/manual/en/sessionhandlerinterface.write.php */
	public function write(string $sessionId, string $sessionData):bool {
		$filePath = $this->getFilePath($sessionId);

		if($sessionData === self::EMPTY_PHP_ARRAY) {
			return true;
		}

		$bytesWritten = file_put_contents($filePath, $sessionData);
		return $bytesWritten !== false;
	}

	/** @link http://php.net/manual/en/sessionhandlerinterface.destroy.php */
	public function destroy(string $id = ""):bool {
		$filePath = $this->getFilePath($id);
		unset($this->cache[$id]);

		if(file_exists($filePath)) {
			return unlink($filePath);
		}

		return true;
	}

	public function validateId(string $id):bool {
		return $this->isValidId($id) && is_file($this->getFilePath($id));
	}

	/**
	 * Refresh expiry without replacing the stored session with PHP's native payload.
	 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
	 */
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInExtendedClassAfterLastUsed
	public function updateTimestamp(string $id, string $data):bool {
		if(!$this->validateId($id)) {
			return false;
		}
		return touch($this->getFilePath($id));
	}

	/** @link http://php.net/manual/en/sessionhandlerinterface.gc.php */
	public function gc(int $maxLifeTime):int|false {
		$now = time();
		$expired = $now - $maxLifeTime;
		$num = 0;

		foreach(new DirectoryIterator($this->path) as $fileInfo) {
			if(!$fileInfo->isFile()) {
				continue;
			}

			$lastModified = $fileInfo->getMTime();
			if($lastModified < $expired) {
				if(!unlink($fileInfo->getPathname())) {
					return false;
				}
				$num++;
			}
		}

		return $num;
	}

	protected function getFilePath(string $id):string {
		// Match PHP's file session ID alphabet; never interpret an ID as a path.
		if(!$this->isValidId($id)) {
			throw new InvalidArgumentException("Invalid session ID.");
		}

		return implode(DIRECTORY_SEPARATOR, [
			$this->path,
			$id,
		]);
	}
}
