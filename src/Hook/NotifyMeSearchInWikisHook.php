<?php

namespace MediaWiki\Extension\NotifyMe\Hook;

interface NotifyMeSearchInWikisHook {

	/**
	 * @param array &$wikis
	 * @return void
	 */
	public function onNotifyMeSearchInWikis( array &$wikis ): void;
}
