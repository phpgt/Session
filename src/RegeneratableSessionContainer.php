<?php
namespace GT\Session;

/** A session container capable of rotating its backing session identity. */
interface RegeneratableSessionContainer extends SessionContainer {
	/**
	 * Replace the session ID, invalidate the old ID, and preserve all session data.
	 * A store rotates the whole session, including sibling stores.
	 * @throws SessionRegenerationException If regeneration cannot complete.
	 */
	public function regenerate():void;
}
