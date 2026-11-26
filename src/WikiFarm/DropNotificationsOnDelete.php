<?php

namespace MediaWiki\Extension\NotifyMe\WikiFarm;

use BlueSpice\WikiFarm\CommandDescriptionBase;

class DropNotificationsOnDelete extends CommandDescriptionBase {

	/**
	 * @return string[]
	 */
	public function getCommandArguments() {
		$maintenancePath = $this->buildMaintenancePath( 'NotifyMe' );
		return [ "$maintenancePath/deleteAll.php" ];
	}
}
